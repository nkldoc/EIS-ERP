<?php
// php -n tests/procure-pr-overlap-reserve-test.php -- no database writes.
const DB_NMU_EIS='NMU_EIS.dbo.';
const I_SYS=3;
error_reporting(E_ALL & ~E_DEPRECATED);
const DB_SERVER='test-no-connection';
const SQLSRV_FETCH_ASSOC=2;
$transactionEvents=array();
function sqlsrv_begin_transaction($conn) { global $transactionEvents; $transactionEvents[]='begin'; return true; }
function sqlsrv_commit($conn) { global $transactionEvents; $transactionEvents[]='commit'; return true; }
function sqlsrv_rollback($conn) { global $transactionEvents; $transactionEvents[]='rollback'; return true; }
require __DIR__.'/../public/procure/lib/database/DatabaseServer.php';
require __DIR__.'/../public/procure/sp/tor/api/prOverlapReservation.php';
class PrReserveFake extends DatabaseServer {
    function __construct() {}
    function __destruct() {}
    function FreeSTMT($stmt) {}
    public $pr=array('tor_id'=>6,'i_type_bg'=>4,'i_overlap'=>1,'c_overlap'=>'DOC','i_yyyy_overlap'=>2024,
        'dc_cost2_id'=>97,'f_total_amt'=>27820,'i_pr_type1'=>1,'dc_expense_budget_type_id'=>4,'po_expense_id'=>127,'bg_reserve_overlap_id'=>null);
    public $doc=array('id'=>10,'c_code_ref'=>'DOC','i_year'=>2024,'dc_cost_id'=>97,'f_remain'=>30000);
    public $existing=null,$insertParams=null,$updates=array(),$fetched=false,$failLink=false;
    function GetDataBySQL($sql,$params) {
        if(strpos($sql,'vw_bg_budget_overlap')!==false)return $this->doc;
        if(strpos($sql,'FROM dbo.sp_tor')!==false) {if(strpos($sql,'UPDLOCK,HOLDLOCK')===false)throw new RuntimeException('No PR lock');return $this->pr;}
        if(strpos($sql,'SELECT TOP 1 bg_reserve_overlap_id')!==false)return $this->existing;
        if(strpos($sql,'INSERT INTO')!==false){$this->insertParams=$params;return 1083;}
        throw new RuntimeException('Unexpected query');
    }
    function QueryParam($sql,$params) {
        $this->updates[]=array($sql,$params);
        if(strpos($sql,'UPDATE dbo.sp_tor')===0)return !$this->failLink;
        return true;
    }
    function Fetch($stmt,$fetchType=SQLSRV_FETCH_ASSOC) {if($this->fetched)return false;$this->fetched=true;return $this->doc;}
}
function assertPrReserve($ok){if(!$ok)throw new RuntimeException('Assertion failed');}
function rejectedPrReserve($db,$session){try{prOverlapReserve($db,$session,6);}catch(DomainException $e){assertPrReserve($db->insertParams===null);return;}throw new RuntimeException('Invalid reservation accepted');}
$session=array('user_id'=>20,'dc_cost_id'=>97);
$sharedDb=new PrReserveFake();
$sharedDb->pr['c_overlap']='65-30102-03-1-0013';
$sharedDb->doc['c_code_ref']='65-30102-03-1-0013';
$sharedDb->doc['dc_cost_id']=81;
assertPrReserve(prOverlapReserve($sharedDb,$session,6)===1083);
assertPrReserve($sharedDb->insertParams[5]===81);
assertPrReserve(end($sharedDb->updates)[1]===array(20,97,6));
$db=new PrReserveFake();assertPrReserve(prOverlapReserve($db,$session,6)===1083);
assertPrReserve($db->insertParams===array('DOC',27820.0,6,2024,1,97,4,127,3));
assertPrReserve(end($db->updates)[1]===array(20,97,6));
foreach(array(0,-1,27819.99) as $balance){$db=new PrReserveFake();$db->doc['f_remain']=$balance;rejectedPrReserve($db,$session);}
$db=new PrReserveFake();$db->doc['f_remain']=27820;assertPrReserve(prOverlapReserve($db,$session,6)===1083);
$db=new PrReserveFake();$db->existing=1083;rejectedPrReserve($db,$session);
$db=new PrReserveFake();$db->doc=null;rejectedPrReserve($db,$session);
$db=new PrReserveFake();$db->pr['f_total_amt']=0;rejectedPrReserve($db,$session);
$db=new PrReserveFake();$db->pr['c_overlap']='OTHER';rejectedPrReserve($db,$session);
$db=new PrReserveFake();rejectedPrReserve($db,array('user_id'=>20,'dc_cost_id'=>38));
$db=new PrReserveFake();assertPrReserve(prOverlapReserve($db,array('user_id'=>20,'dc_cost_id'=>38,'dc_center_user'=>1),6)===1083);
$db=new PrReserveFake();$db->failLink=true;
try{prOverlapReserve($db,$session,6);throw new LogicException('Expected link failure');}catch(RuntimeException $e){assertPrReserve($e->getMessage()==='Cannot link overlap reservation');}
echo "PASS: saved PR values, PR stage/system, reservation link, department/admin, duplicate, missing document, exact/insufficient balances and failed link\n";

// Exercise the real DatabaseServer transaction methods with stubbed SQL Server calls.
$transactionEvents=array();
assertPrReserve(prOverlapReserveTransaction(new PrReserveFake(),$session,6)===1083);
assertPrReserve($transactionEvents===array('begin','commit'));
$transactionEvents=array();$db=new PrReserveFake();$db->existing=1083;
try{prOverlapReserveTransaction($db,$session,6);throw new LogicException('Expected duplicate rejection');}catch(DomainException $e){}
assertPrReserve($transactionEvents===array('begin','rollback'));
$transactionEvents=array();$db=new PrReserveFake();$db->failLink=true;
try{prOverlapReserveTransaction($db,$session,6);throw new LogicException('Expected update failure');}catch(RuntimeException $e){assertPrReserve($e->getMessage()==='Cannot link overlap reservation');}
assertPrReserve($transactionEvents===array('begin','rollback'));
echo "PASS: real void BeginTran permits reservation; success commits; duplicate and link failures roll back once\n";

foreach(array('Cannot lock overlap reservations'=>'PR_OVERLAP_LOCK','Cannot create overlap reservation'=>'PR_OVERLAP_INSERT','Cannot link overlap reservation'=>'PR_OVERLAP_LINK','Cannot commit reservation'=>'PR_OVERLAP_COMMIT') as $message=>$code) {
 $error=prOverlapReserveError(new RuntimeException($message));assertPrReserve($error['error_code']===$code);assertPrReserve(strpos($error['msg'],$code)!==false);
}
assertPrReserve(prOverlapReserveError(new DomainException('Insufficient balance'))['msg']==='Insufficient balance');
echo "PASS: stage-specific error codes and API version marker\n";

$db=new PrReserveFake();$transactionEvents=array();
$doc=prOverlapSaveSelectionTransaction($db,$session,6,10);
assertPrReserve($doc['c_code_ref']==='DOC' && $db->insertParams===null);
assertPrReserve($transactionEvents===array('begin','commit'));
$db=new PrReserveFake();$db->doc['f_remain']=0;$transactionEvents=array();
try{prOverlapSaveSelectionTransaction($db,$session,6,10);throw new LogicException('Expected zero balance rejection');}catch(DomainException $e){}
assertPrReserve($transactionEvents===array('begin','rollback'));
echo "PASS: separate selection save commits without reserving; zero balance rolls back\n";
