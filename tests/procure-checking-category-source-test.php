<?php
// Offline: execute the asset selector branch with a central-only holding record.
define('DB_CENTER','NMU_DATACENTER.dbo.');define('STATUS_ENABLE',1);
class CheckingCategoryDb {
    public $sql,$params,$used=false;
    function QueryParam($sql,$params) {$this->sql=$sql;$this->params=$params;return true;}
    function Fetch($stmt) {
        if($this->used || strpos($this->sql,DB_CENTER.'am_mode_acc')===false)return false;
        $this->used=true;return array('am_mode_id'=>35,'c_code'=>'9999','c_name'=>'Holding');
    }
}
$source=file_get_contents(__DIR__.'/../public/procure/sp/api/All_AmModeAcc.php');
$start=strpos($source,'if ($_REQUEST["type"] == "am_mode_acc") {');
$end=strpos($source,'} else if', $start);$branch=substr($source,$start,$end-$start).'}';
foreach(array(0,1) as $checking) {
    $_REQUEST=array('type'=>'am_mode_acc','include_checking_default'=>$checking);
    $db=new CheckingCategoryDb();$root='data';$data=array();
    eval($branch);
    if($db->params!==array(1)) throw new RuntimeException('Lost enabled binding');
    if($checking) {
        if(count($data)!==1 || $data[0]['id']!==35 || $data[0]['c_code']!=='9999') throw new RuntimeException('Holding category unavailable');
        if(strpos($db->sql,"OR c_code = '9999'")===false) throw new RuntimeException('Default should resolve by code');
    } elseif(strpos($db->sql,'FROM dbo.am_mode_acc')===false || $data) throw new RuntimeException('Non-checking category source changed');
}
echo "PASS: procure checking selector loads central holding 9999; ordinary selectors keep their existing source\n";
