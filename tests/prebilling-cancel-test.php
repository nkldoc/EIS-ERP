<?php
// Standalone: php -n tests/prebilling-cancel-test.php (no database connection).
$source = file_get_contents(__DIR__ . '/../public/supplies/sp/tor/api/mnCheckBilling.php');
$start = strpos($source, '    case "CANCEL_PRE_BILLING":');
$end = strpos($source, '    case "UPDATE_PRE_BILLING":', $start);
$body = substr($source, $start, $end - $start);
$body = str_replace('exit;', 'throw new RuntimeException("blocked");', $body);
class CancelBillingFakeDb {
    public $conn;
    public $queries = array();
    public $rows;
    public $rolledBack = false;
    function __construct($rows) { $this->rows = $rows; $this->conn = $this; }
    function QueryParam($sql, $params) { $this->queries[] = array($sql, $params); return true; }
    function Fetch($stmt) { return array_shift($this->rows); }
    function RollBackTran() { $this->rolledBack = true; }
}
function sqlsrv_query($conn, $sql, $params) {
    if (!empty($GLOBALS['cancelFailUpdate']) && strpos($sql, 'UPDATE dbo.sp_check_billing_items') === 0) return false;
    if (strpos($sql, 'UPDATE dbo.sp_check_billing_items') === 0
        && strpos($sql, 'sp_bg_billing_dtl_id = NULL') !== false) {
        throw new RuntimeException('Billing item round is NOT NULL in SQL Server');
    }
    return $conn->QueryParam($sql, $params);
}
function sqlsrv_errors() { return array(array('message' => 'Simulated SQL failure')); }
$valid = array('i_status_checking' => 1, 'i_status_billing' => 4, 'po_working_hdr_id' => null);
$scenarios = array(
    array($valid, false, false, true),
    array(array_merge($valid, array('i_status_billing' => null)), false, false, true),
    array(array_merge($valid, array('po_working_hdr_id' => 12)), false, false, false),
    array($valid, array('sp_check_period_hdr_id' => 7), false, false),
    array($valid, false, array('sp_check_period_hdr_id' => 7), false),
    array(array_merge($valid, array('i_status_billing' => 5)), false, false, false),
    array(false, false, false, false),
    array(array_merge($valid, array('i_status_checking' => 0)), false, false, false)
);
foreach ($scenarios as $index => $scenario) {
    $_SESSION = array('user_id' => 42, 'dc_cost_id' => 3);
    $_POST = array('sp_check_period_hdr_id' => 7);
    $db = new CancelBillingFakeDb(array_slice($scenario, 0, 3));
    ob_start();
    try { eval('switch ("CANCEL_PRE_BILLING") {' . $body . '}'); }
    catch (RuntimeException $e) {}
    ob_end_clean();
    $updates = array_values(array_filter($db->queries, function ($query) { return strpos($query[0], 'UPDATE dbo.') === 0; }));
    if ($scenario[3]) {
        if (count($updates) !== 2 || $db->rolledBack
            || strpos($updates[0][0], 'i_status_billing = NULL') === false
            || strpos($updates[1][0], 'c_code = NULL') === false
            || $updates[0][1][0] !== 42 || $updates[0][1][3] !== 7) {
            throw new RuntimeException('Reset/audit failed: ' . $index);
        }
    } elseif (count($updates) || !$db->rolledBack) {
        throw new RuntimeException('Downstream guard failed: ' . $index);
    }
}
$GLOBALS['cancelFailUpdate'] = true;
$db = new CancelBillingFakeDb(array($valid, false, false));
ob_start();
try { eval('switch ("CANCEL_PRE_BILLING") {' . $body . '}'); }
catch (RuntimeException $e) {}
$response = json_decode(ob_get_clean(), true);
if (!$db->rolledBack || ($response['reval'] ?? 0) !== 1) {
    throw new RuntimeException('SQL failure must rollback and return JSON');
}
echo "PASS: 8 billing scenarios plus SQL failure rollback/JSON response\n";
