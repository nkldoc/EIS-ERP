<?php
// Offline: cancellation keeps a billing item; re-billing must reuse it and update its round.
$source=file_get_contents(__DIR__.'/../public/supplies/sp/tor/api/mnCheckBilling.php');
$start=strpos($source,'    case "UPDATE_PRE_BILLING":');
$end=strpos($source,"\n        break;",$start)+strlen("\n        break;");
$body=substr($source,$start,$end-$start);
class RebillDb {
    public $exists,$headerRound,$queries=array();
    function GetDataBySQL($sql,$params) {
        if (strpos($sql,'SELECT COUNT(*)')!==false) {
            if (strpos($sql,'UPDLOCK, HOLDLOCK')===false) throw new RuntimeException('Missing item lock');
            return $this->exists;
        }
        return array('sp_bg_billing_dtl_id'=>$this->headerRound,'dc_creditor_id'=>5,'dc_cost_id'=>3);
    }
    function QueryParam($sql,$params) {
        if (strpos($sql,'INSERT INTO dbo.sp_check_billing_items')!==false && $this->exists) throw new RuntimeException('Duplicate key 6802');
        $this->queries[]=array($sql,$params); return true;
    }
}
class RebillDate {function bc_to_ad($value) {return $value;}}
$date=new RebillDate();
foreach (array(array(1,null),array(1,12),array(0,null),array(0,12)) as $scenario) {
    $db=new RebillDb();list($db->exists,$db->headerRound)=$scenario;
    $data=array('id'=>6802,'sp_bg_billing_dtl_id'=>44,'sp_bg_billing_dtl_idTxt'=>'New round',
        'c_doc_ref'=>'ORVM6909069','c_comment'=>'','dc_user_update_id'=>7,'dc_user_update_cost_id'=>3,
        'd_update'=>'2026-12-11 14:00:00','d_doc_arrive_dt'=>'2026-09-30','d_billing_date'=>'2026-10-01');
    $arrParam=array();
    eval('switch("UPDATE_PRE_BILLING") {'.$body.'}');
    if (count($db->queries)!==2) throw new RuntimeException('Item and checking header must both be updated');
    list($sql,$params)=$db->queries[0];
    if ($db->exists && (strpos($sql,'UPDATE dbo.sp_check_billing_items')===false || $params[0]!==44 || strpos($sql,'sp_bg_billing_dtl_id = ?')===false)) throw new RuntimeException('Retained item must use new round');
    if (!$db->exists && strpos($sql,'INSERT INTO dbo.sp_check_billing_items')===false) throw new RuntimeException('Missing item must be inserted');
    if ($db->queries[1][1][0]!==44) throw new RuntimeException('Header round must match item');
}
echo "PASS: cancelled/retained items re-bill without duplicate key; item and header rounds stay aligned\n";
