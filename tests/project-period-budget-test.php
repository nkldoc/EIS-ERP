<?php
// Offline; no database connection.
define('DB_NMU_EIS','NMU_EIS..');
$workspace=($argv[1] ?? '')==='procure'?'procure':'supplies';
require __DIR__.'/../public/'.$workspace.'/sp/tor/api/projectPeriodBudget.php';
class PeriodBudgetDb {
    public $calls=array(); public $used='1009000.00'; public $exists=true; public $funding='1208400.00'; public $paid='0.00';
    function QueryParam($sql,$params) {$this->calls[]=array($sql,$params);return $sql;}
    function FreeSTMT($stmt) {}
    function Fetch($sql) {
        if (strpos($sql,'AS funding_amt')!==false) return array('contract_amt'=>'1208400.00','funding_amt'=>$this->funding);
        if (strpos($sql,'AS f_total_amt FROM dbo.sp_tor_contract')!==false) return array('f_total_amt'=>'1208400.00');
        if (strpos($sql,'SELECT p.sp_tor_hdr_period_id')===0) return $this->exists?array('sp_tor_hdr_period_id'=>34,'annual_paid'=>$this->paid):false;
        return array('used'=>$this->used);
    }
}
function periodCheck($v) {if (!$v) throw new Exception('Period budget test failed');}
$db=new PeriodBudgetDb();
$request=array('sp_tor_contract_id'=>44,'f_total_amt'=>'199,400.00');
periodCheck(projectPeriodBudgetError($db,$request)===null);
$request['f_total_amt']='199,400.01';
periodCheck(projectPeriodBudgetError($db,$request)!==null);
$request['sp_tor_hdr_period_id']=34;$request['copy_contract_dtl']='save';$request['f_total_amt']='343000.00';
$db->used='865400.00';
periodCheck(projectPeriodBudgetError($db,$request)===null);
periodCheck(end($db->calls)[1]===array(44,34));
$request['copy_contract_dtl']='copy_period';$db->used='1009000.00';
periodCheck(projectPeriodBudgetError($db,$request)!==null);
periodCheck(end($db->calls)[1]===array(44,0));
$request['copy_contract_dtl']='save';$db->exists=false;
periodCheck(projectPeriodBudgetError($db,$request)!==null);
$db->exists=true;$db->used='576300.00';$request['sp_tor_hdr_period_id']=36;$request['f_total_amt']='632100.00';
periodCheck(projectPeriodBudgetError($db,$request)===null);
$request['f_total_amt']='632100.01';periodCheck(projectPeriodBudgetError($db,$request)!==null);
foreach (array('-1','abc','1.001') as $invalid) {$request['f_total_amt']=$invalid;periodCheck(projectPeriodBudgetError($db,$request)!==null);}
foreach ($db->calls as $call) periodCheck(strpos($call[0],'UPDLOCK,HOLDLOCK')!==false);
periodCheck(strpos($db->calls[0][0], 'CONVERT(varchar(40),CAST(f_total_amt AS decimal(28,2)))') !== false);
$sumQueries=array_filter($db->calls,function($call){return strpos($call[0],' AS used FROM')!==false;});
foreach($sumQueries as $call) periodCheck(strpos($call[0],'SUM({')!==false || strpos($call[0],'SUM(CASE WHEN CAST(p.f_total_amt')!==false);
echo "PASS: exact limit, excess cent, edit exclusion, copy counted, invalid scope/amount and transaction locks\n";
$request=array('sp_tor_contract_id'=>44,'f_total_amt'=>'100.00');
$db->used='100.00';$db->funding='200.00';
periodCheck(projectPeriodBudgetError($db,$request)===null);
$request['f_total_amt']='100.01';
periodCheck(projectPeriodBudgetError($db,$request)!==null);
$db->funding='0.00';$request['f_total_amt']='0.01';
periodCheck(projectPeriodBudgetError($db,$request)!==null);
$db->funding='9999999.00';$db->used='1208400.00';
periodCheck(projectPeriodBudgetError($db,$request)!==null); // Contract ceiling remains in force.
$request=array('sp_tor_contract_id'=>44,'sp_tor_hdr_period_id'=>34,'copy_contract_dtl'=>'save','f_total_amt'=>'100.00');
$db->funding='200.00';$db->used='100.00';
periodCheck(projectPeriodBudgetError($db,$request)===null);
echo "PASS: actual funding ceiling, zero funding, contract cap and edit exclusion\n";
$db->funding='200.00';$db->used='250.00';
$request=array('sp_tor_contract_id'=>44,'f_total_amt'=>'0.00');
periodCheck(projectPeriodBudgetError($db,$request)!==null);
$request['f_total_amt']='-50.00';
periodCheck(projectPeriodBudgetError($db,$request)!==null);
echo "PASS: existing excess cannot be offset by entering a negative amount\n";
$db->used='100.00';$db->paid='50.00';$db->funding='200.00';
$request=array('sp_tor_contract_id'=>44,'sp_tor_hdr_period_id'=>34,'copy_contract_dtl'=>'save','f_total_amt'=>'150.00');
periodCheck(projectPeriodBudgetError($db,$request)===null);
$request['f_total_amt']='150.01';
periodCheck(projectPeriodBudgetError($db,$request)!==null);
$db->paid='0.00';
echo "PASS: editing counts only the portion not already paid from annual funds\n";
if ($workspace==='procure') {
    $request['sp_tor_hdr_period_id']=34;$request['copy_contract_dtl']='save';
    $request['f_total_amt']='9999999.00';$request['i_project_advance_pay']='1';
    periodCheck(projectPeriodBudgetError($db,$request)===null);
    $request['f_total_amt']='-1';periodCheck(projectPeriodBudgetError($db,$request)!==null);
    $request['f_total_amt']='9999999.00';$db->exists=false;
    periodCheck(projectPeriodBudgetError($db,$request)!==null);
    $db->exists=true;$request['i_project_advance_pay']='0';
    periodCheck(projectPeriodBudgetError($db,$request)!==null);
    $request['i_project_advance_pay']='yes';periodCheck(projectPeriodBudgetError($db,$request)!==null);
    echo "PASS: explicit advance bypass, invalid amounts/periods rejected, normal budget enforced\n";
}
