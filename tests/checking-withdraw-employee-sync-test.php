<?php
// Offline: execute the real repair action with SQL Server/database stubs.
$workspace = $argv[1] ?? 'supplies';
$scenario = $argv[2] ?? 'success';
function sqlsrv_query($conn, $sql, $params) {
    $db = $GLOBALS['repairDb'];
    $db->queries[] = array($sql, $params);
    if (count($db->queries) === 1) {
        if (strpos($sql, 'UPDATE m SET sp_emp_id=b.sp_emp_id') === false
            || strpos($sql, 'b.sp_tor_contract_id=m.sp_contract_id') === false
            || strpos($sql, 'e.sp_emp_id=b.sp_emp_id') === false
            || strpos($sql, 't.dc_department_id=?') === false
            || strpos($sql, 'NOT EXISTS') !== false) throw new RuntimeException('Lost source contract or scope');
        if ($params !== array(7, 8, 9, 2, 2, 10, 2, 11)) throw new RuntimeException('Incorrect bound scope');
        return $GLOBALS['scenario'] === 'denied' ? false : array('sp_mn_contract_hdr_id'=>12);
    }
    if (strpos($sql, 'UPDATE c SET sp_emp_id=m.sp_emp_id') === false
        || $params !== array(7,8,9,12)) throw new RuntimeException('Inspection not bound to updated header');
    return $GLOBALS['scenario'] === 'second-fails' ? false : array('sp_emp_id'=>77);
}
class RepairDb {
    public $conn = null, $queries = array(), $committed = false, $rolledBack = false;
    function Fetch($result) {return $result;}
    function FreeSTMT($result) {}
    function CommitTran() {$this->committed = true; return true;}
    function RollBackTran() {$this->rolledBack = true;}
}
$source = file_get_contents(__DIR__.'/../public/'.$workspace.'/sp/tor/api/mnCheckingController.php');
$start = strpos($source, 'case "UPDATE_MISSING_WITHDRAW_EMP":') + strlen('case "UPDATE_MISSING_WITHDRAW_EMP":');
$end = strpos($source, 'case "SEARCH_RELATION_CODES":', $start);
$action = str_replace('exit;', 'return;', substr($source, $start, $end-$start));
$db = $repairDb = new RepairDb();
$_SERVER['REQUEST_METHOD'] = 'POST'; $_POST = array('sp_check_period_hdr_id'=>9);
$_SESSION = array('user_id'=>7, 'i_level'=>2, 'dc_department_id'=>10, 'sp_emp_id'=>11);
$data = array('dc_user_update_cost_id'=>8);
ob_start();
(function () use ($action, $db, $data) {eval($action);})();
$result = json_decode(ob_get_clean(), true);
$success = $scenario === 'success';
if ($result['success'] !== $success || $db->committed !== $success || $db->rolledBack === $success) throw new RuntimeException('Incorrect transaction result');
if (count($db->queries) !== ($scenario === 'denied' ? 1 : 2)) throw new RuntimeException('Incorrect update sequence');
echo "PASS: $workspace $scenario contract -> delivery header -> inspection; scoped and atomic\n";
