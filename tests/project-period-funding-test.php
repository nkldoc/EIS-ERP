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
echo "PASS: funding/contract ceilings, bound workspace scope, two-document fallback and invalid funding\n";
