<?php
define('DB_NMU_EIS','NMU_EIS..');
require __DIR__.'/../public/procure/sp/tor/api/projectOverlap.php';
require __DIR__.'/../app/ProjectPeriodFunding.php';
class FundingTestDb {
    public $row=array('contract_amt'=>'100.00','funding_amt'=>'75.00');
    public $query;
    public $params;
    function QueryParam($sql,$params) {$this->query=$sql;$this->params=$params;return true;}
    function Fetch($stmt) {return $this->row;}
    function FreeSTMT($stmt) {}
}
function fundingExpect($value) {if (!$value) throw new Exception('Funding assertion failed');}
$db=new FundingTestDb();
foreach (array(1,3) as $system) {
    fundingExpect(projectPeriodFundingLimit($db,88,$system,true)===7500);
    fundingExpect($db->params===array($system,$system,88));
    // Annual-funded child contracts use their agreed amount even before booking.
    fundingExpect(strpos($db->query,'WHEN c.i_booking_bg=1 THEN c.f_total_amt')!==false);
    foreach (array('ov.reservation_count>0','THEN ov.amount ELSE docs.amount','c.c_overlap2','r.i_reserve=2',
        'r.pr_id=c.sp_tor_id','r.i_enable=1','bg_reserve_money','bg_reserve_overlap','WITH (UPDLOCK,HOLDLOCK)') as $guard) {
        fundingExpect(strpos($db->query,$guard)!==false);
    }
}
$db->row['funding_amt']='125.00';
fundingExpect(projectPeriodFundingLimit($db,88,3)===10000);
$db->row['funding_amt']='0.00';
fundingExpect(projectPeriodFundingLimit($db,88,3)===0);
$db->row['funding_amt']=null;
fundingExpect(projectPeriodFundingLimit($db,88,3)===null);
fundingExpect(strpos($db->query,'WHEN c.i_booking_bg=3 THEN annual.amount +')!==false);
echo "PASS: funding/contract ceilings, bound workspace scope, two-document fallback and invalid funding\n";
foreach (array(1,3) as $system) {
    $paidSql=projectPeriodAnnualPaidApply('p',$system);
    foreach (array('r.i_reserve=3','r.i_enable=1','r.i_sys='.$system,
        'r.i_finish=1 OR paidWork.i_status_last>=11','paidCheck.sp_tor_hdr_period_id=p.sp_tor_hdr_period_id',
        'paidContract.sp_tor_id=r.pr_id','paidContract.i_booking_bg=2') as $guard) {
        fundingExpect(strpos($paidSql,$guard)!==false);
    }
}
$source=projectPeriodFundingSource(array('period_annual_reserved'=>'4179050.00','period_annual_paid'=>'4179050.00',
    'f_total_amt'=>'4719050.00','contract_booking_bg'=>2,'period_overlap_codes'=>'DOC-1, DOC-2'));
fundingExpect(strpos($source,'เบิกแล้ว 4,179,050.00')!==false);
fundingExpect(strpos($source,'DOC-1, DOC-2')!==false);
fundingExpect(projectPeriodFundingSource(array('i_project_advance_pay'=>true))==='เงินทดรองจ่าย');
$unpaid=projectPeriodFundingSource(array('period_annual_reserved'=>'100.00','period_annual_paid'=>'0.00','f_total_amt'=>'100.00'));
fundingExpect(strpos($unpaid,'เบิกแล้ว')===false);
echo "PASS: completed annual payment scope and per-period annual/overlap/advance source labels\n";
