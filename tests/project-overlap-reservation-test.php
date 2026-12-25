<?php
// Offline reservation tests; never opens a SQL Server connection.
define('DB_NMU_EIS','NMU_EIS..');
$workspace = ($argv[1] ?? '') === 'supplies' ? 'supplies' : 'procure';
require __DIR__.'/../public/'.$workspace.'/sp/tor/api/projectOverlap.php';
require __DIR__.'/../app/ProjectOverlapReservation.php';
function reserveExpect($condition) {if (!$condition) throw new Exception('Reservation assertion failed');}
class ReservationTestDb {
    public $ledger = array();
    public $calls = array();
    public $limit = '100.00';
    public $available = '20.00';
    public $failLink = false;
    public $mode = 2;
    public $annual = '0.00';
    public $firstCode = 'ONE';
    public $secondCode = 'TWO';
    function statement($rows) {return (object)array('rows'=>$rows);}
    function GetDataBySQL($sql,$params) {
        $this->calls[] = array($sql,$params);
        if (strpos($sql,'SELECT c.sp_tor_contract_id')===0) return array(
            'sp_tor_contract_id'=>88,'sp_tor_id'=>22,'parent_id'=>77,'i_booking_bg'=>$this->mode,
            'c_overlap'=>$this->firstCode,'c_overlap2'=>$this->secondCode,'i_yyyy_overlap'=>2026,'i_yyyy_overlap2'=>2026,
            'i_pr_type1'=>1,'f_total_amt'=>$this->limit,'dc_cost_id'=>38,'dc_cost2_id'=>94,
            'po_expense_id'=>133,'dc_expense_budget_type_id'=>2);
        if (strpos($sql,'SELECT TOP 1 i_year')===0) return array('i_year'=>2026,'dc_cost_id'=>94);
        if (strpos($sql,'bg_reserve_money WITH')!==false) return $this->annual;
        if (strpos($sql,'INSERT INTO')!==false) {
            $id=count($this->ledger)+1;
            $this->ledger[]=array('bg_reserve_overlap_id'=>$id,'c_code_overlap'=>$params[0],
                'f_amt'=>$params[1],'i_reserve'=>2,'chk_id'=>0,'i_finish'=>0);
            return $id;
        }
        throw new Exception('Unexpected lookup');
    }
    function QueryParam($sql,$params) {
        $this->calls[] = array($sql,$params);
        if (strpos($sql,'SELECT bg_reserve_overlap_id')===0) return $this->statement($this->ledger);
        if (strpos($sql,'SELECT o.bg_budget_dtl_overlap_id')===0) return $this->statement(array(
            array('id'=>9,'i_year'=>2026,'c_code_ref'=>'ONE','available'=>$this->available),
            array('id'=>10,'i_year'=>2026,'c_code_ref'=>'TWO','available'=>$this->available),
            array('id'=>11,'i_year'=>2026,'c_code_ref'=>'NEW','available'=>$this->available)));
        if (strpos($sql,'UPDATE NMU_EIS..bg_reserve_overlap')===0) {
            foreach ($this->ledger as &$row) if ($row['bg_reserve_overlap_id']===$params[1]) $row['f_amt']=$params[0];
        }
        if ($this->failLink && strpos($sql,'UPDATE dbo.sp_tor_contract')===0) throw new RuntimeException('Link failed');
        if (strpos($sql,'UPDATE dbo.sp_tor_contract')===0) {
            if (strpos($sql,',c_overlap=?')!==false) $this->firstCode=$params[3];
            if (strpos($sql,',c_overlap2=?')!==false) $this->secondCode=$params[2];
        }
        return $this->statement(array());
    }
    function Fetch($stmt) {return array_shift($stmt->rows);}
    function FreeSTMT($stmt) {}
}
$_SESSION=array('user_id'=>2,'dc_cost_id'=>38);
$system=$workspace==='procure'?3:1;
$db=new ReservationTestDb();
$request=array('id'=>88,'slot'=>1,'code'=>'ONE','amount'=>'60.00');
$result=projectReservationSave($db,$_SESSION,$system,$request);
reserveExpect(!empty($result['needs_confirmation']) && count($db->ledger)===0);
$request['confirmed']='1';
reserveExpect(projectReservationSave($db,$_SESSION,$system,$request)['success']);
reserveExpect(count($db->ledger)===1);
$request['amount']='55.00';
projectReservationSave($db,$_SESSION,$system,$request);
reserveExpect(count($db->ledger)===1 && $db->ledger[0]['f_amt']==='55.00');
$request=array('id'=>88,'slot'=>2,'code'=>'TWO','amount'=>'60.00');
$result=projectReservationSave($db,$_SESSION,$system,$request);
reserveExpect(!empty($result['needs_confirmation']) && count($db->ledger)===1);
$request['confirmed']='1';
projectReservationSave($db,$_SESSION,$system,$request);
reserveExpect(count($db->ledger)===2 && $db->ledger[1]['c_code_overlap']==='TWO');
foreach ($db->calls as $call) {
    if (strpos($call[0],'INSERT INTO')!==false) reserveExpect($call[1][2]===22 && $call[1][3]===88 && end($call[1])===$system);
}
foreach (array(array('slot'=>3),array('amount'=>'-1'),array('code'=>'UNSAVED')) as $invalid) {
    try {projectReservationSave($db,$_SESSION,$system,array_merge($request,$invalid)); throw new Exception('Should reject invalid input');}
    catch (DomainException $expected) {}
}
try {projectReservationSave($db,array('user_id'=>2,'dc_cost_id'=>99),$system,$request); throw new Exception('Should reject wrong department');}
catch (DomainException $expected) {}
$db->ledger[1]['chk_id']=40;
try {projectReservationSave($db,$_SESSION,$system,$request); throw new Exception('Should reject consumed reservation');}
catch (DomainException $expected) {}
echo "PASS: both slots, correct system/PR/PO, warnings before writes, confirmed overrun, idempotent update and scope/consumption guards\n";
$db=new ReservationTestDb();$db->mode=3;$db->annual='95.00';$db->available='1000.00';
$request=array('id'=>88,'slot'=>1,'code'=>'ONE','amount'=>'10.00');
$result=projectReservationSave($db,$_SESSION,$system,$request);
reserveExpect(!empty($result['needs_confirmation']) && count($db->ledger)===0);
$request['confirmed']='1';
reserveExpect(projectReservationSave($db,$_SESSION,$system,$request)['success']);
echo "PASS: mixed mode includes annual bookings in the combined allocation warning\n";
if ($workspace === 'supplies') {
    $db=new ReservationTestDb();$db->firstCode='';$db->secondCode='';
    $request=array('id'=>88,'slot'=>1,'code'=>'ONE','amount'=>'60.00');
    $result=projectReservationSave($db,$_SESSION,$system,$request,true);
    reserveExpect(!empty($result['needs_confirmation']) && $db->firstCode==='' && count($db->ledger)===0);
    $request['confirmed']='1';
    projectReservationSave($db,$_SESSION,$system,$request,true);
    reserveExpect($db->firstCode==='ONE' && count($db->ledger)===1);
    $last=end($db->calls);
    reserveExpect($last[1]===array(2,38,1,'ONE',2026,9,88));
    $request=array('id'=>88,'slot'=>2,'code'=>'TWO','amount'=>'40.00','confirmed'=>'1');
    projectReservationSave($db,$_SESSION,$system,$request,true);
    reserveExpect($db->secondCode==='TWO' && count($db->ledger)===2);
    $last=end($db->calls);
    reserveExpect($last[1]===array(2,38,'TWO',2026,88));
    projectReservationSave($db,$_SESSION,$system,$request,true);
    reserveExpect(count($db->ledger)===2);
    foreach (array(array('slot'=>1,'code'=>'NEW'),array('slot'=>2,'code'=>'ONE'),array('slot'=>2,'code'=>'OUTSIDE')) as $bad) {
        try {projectReservationSave($db,$_SESSION,$system,array_merge($request,$bad),true);throw new Exception('Should reject unsafe selection');}
        catch (DomainException $expected) {}
    }
    reserveExpect($db->firstCode==='ONE' && $db->secondCode==='TWO' && count($db->ledger)===2);
    echo "PASS: supplies saves each selected code/year and reservation together, keeps warnings read-only and protects existing bookings\n";
}
