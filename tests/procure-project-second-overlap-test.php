<?php
// Isolated tests: no database connection or live writes.
define('DB_NMU_EIS', 'NMU_EIS..');
$workspace = ($argv[1] ?? '') === 'supplies' ? 'supplies' : 'procure';
require __DIR__ . '/../public/' . $workspace . '/sp/tor/api/projectOverlap.php';
function expectSecondOverlap($value) { if (!$value) throw new Exception('Second overlap assertion failed'); }
class SecondOverlapDb {
    public $rows = array();
    public $calls = array();
    function QueryParam($sql, $params) { $this->calls[] = array($sql, $params); return true; }
    function Fetch($stmt) { return array_shift($this->rows); }
    function GetDataBySQL($sql, $params) { return 77; }
    function RollBackTran() { throw new Exception('Unexpected rollback'); }
}
$_SESSION = array('user_id'=>2, 'dc_cost_id'=>38);
$db = new SecondOverlapDb();
$source = file_get_contents(__DIR__ . '/../public/' . $workspace . '/sp/tor/api/mnContractProject.php');
$start = strpos($source, '$projectOverlap = null;');
$end = strpos($source, 'switch ($mode)', $start);
$saveStart = strpos($source, 'if ($stmt && $stmt2 && $stmt3 && $projectOverlap)');
$saveEnd = strpos($source, $workspace === 'procure' ? 'if ($stmt && $stmt2 && $stmt3) {' : 'if ($stmt && $stmt2 && $stmt3 && in_array', $saveStart);
foreach (array(array('ADD',2),array('EDIT',2),array('ADD',3),array('EDIT',3)) as $scenario) {
    list($mode,$bookingMode)=$scenario;
    $_REQUEST = array('sp_tor_contract_id'=>77, 'sp_tor_contract_pro_id'=>88,
        'i_booking_bg'=>$bookingMode, 'f_total_amt'=>'999999999.00', 'project_overlap_code'=>'FIRST', 'c_ovlap2'=>'SECOND');
    $db->rows = array(
        array('id'=>9, 'c_code_ref'=>'FIRST', 'available'=>null),
        array('id'=>10, 'c_code_ref'=>'SECOND', 'available'=>-100, 'i_year'=>2026)
    );
    eval(substr($source, $start, $end-$start));
    $stmt = $stmt2 = $stmt3 = true;
    $ret_id2 = 99;
    eval(substr($source, $saveStart, $saveEnd-$saveStart));
    $last = end($db->calls);
    expectSecondOverlap($last[1] === array('FIRST', 9, 'SECOND', 2026, $mode === 'EDIT' ? 88 : 99));
}
// Saved codes absent from the ledger must pass only through the scoped document lookup.
$db->rows = array(array('id'=>null, 'i_year'=>2025));
$saved = projectOverlapSelection($db, array(), 77, 88, 'SAVED');
expectSecondOverlap($saved['c_code_ref'] === 'SAVED');
$last = end($db->calls);
expectSecondOverlap($last[1] === array('SAVED', 'SAVED', 88, 77, 0, 38, 'SAVED', 'SAVED'));
expectSecondOverlap(projectOverlapSelection($db, array(), 77, 0, 'OTHER') === null);
expectSecondOverlap(projectOverlapSelection($db, array(), 77, 88, 'OTHER') === null);
echo "PASS: two carryovers persist for ADD/EDIT without balance checks; saved references retain scope\n";
