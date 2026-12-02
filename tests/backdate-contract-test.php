<?php
// Run without SQL Server: php -n tests/backdate-contract-test.php
class EndpointFinished extends Exception {}
class Rows {
    public $rows;
    function __construct($rows = array()) { $this->rows = $rows; }
}
class BackdateDB {
    public $expectedYear = 2570;
    public $approvalDay = '2026-10-12';
    public $employeeCode = '074';
    public $approved = true;
    public $approvalConsumed = false;
    public $conn;
    public $sameDay = true;
    public $hasPrevious = true;
    public $existingCode = '';
    public $failUpdate = false;
    public $suffix = 0;
    public $committed = false;
    public $rolledBack = false;
    public $insert;
    public $update;
    function __construct() { $this->conn = $this; }
    function BeginTran() {}
    function CommitTran() { $this->committed = true; return true; }
    function RollBackTran() { $this->rolledBack = true; }
    function Fetch($stmt) { return array_shift($stmt->rows); }
    function QueryParam($sql, $params) {
        if (strpos($sql, 's.i_product_type') !== false) return new Rows(array(array('i_purchase' => 1, 'i_product_type' => 1)));
        if (strpos($sql, 'sp_contract_year') !== false) return new Rows(array(array('i_year_be' => 2570)));
        if (strpos($sql, 'FROM dbo.sp_emp') !== false) {
            checkBackdate($params === array($_REQUEST['mode'] === 'SAVE_BACKDATE' ? 21300 : 999), 'Employee comes from persisted TOR when saving');
            return new Rows(array(array('emp_code' => $this->employeeCode))); }
        if (strpos($sql, 'FROM dbo.sp_doc d') !== false) return new Rows(array(array('c_code' => 'พวช.ซ.', 'i_digit' => 4, 'next_value' => 9123)));
        if (strpos($sql, 'TOP 1') !== false) {
            checkBackdate($params[1] === $this->expectedYear, 'Reference lookup uses issue fiscal year');
            $found = strpos($sql, 'd_create >=') !== false ? $this->sameDay : $this->hasPrevious;
            return new Rows($found ? array(array('i_value' => 39122, 'c_gen' => 'พวช.ซ.0779122/' . $this->expectedYear)) : array());
        }
        return new Rows($this->suffix ? array(array('c_gen' => 'พวช.ซ.0749122.' . $this->suffix . '/' . $this->expectedYear)) : array());
    }
}
function sqlsrv_query($db, $sql, $params = array()) {
    if (strpos($sql, 'SELECT TOP 1 request_id') !== false) return new Rows($db->approved && $params === array(88,77,$db->approvalDay,10) ? array(array('request_id'=>5)) : array());
    if (strpos($sql, 'UPDATE dbo.sp_contract_backdate_request') !== false) { $db->approvalConsumed = true; return new Rows(); }
    if (strpos($sql, 'sp_getapplock') !== false) return new Rows(array(array('lock_result' => 0)));
    if (strpos($sql, 'SELECT c.c_code') !== false) return new Rows(array(array(
        'c_code' => $db->existingCode, 'i_purchase' => 1, 'i_type_contract' => 1, 'i_yyyy' => 2026, 'sp_emp_id' => 21300)));
    if (strpos($sql, 'SELECT c_gen') !== false) return new Rows();
    if (strpos($sql, 'INSERT') !== false) { $db->insert = $params; return new Rows(); }
    if (strpos($sql, 'UPDATE') !== false) { $db->update = $params; return $db->failUpdate ? false : new Rows(); }
    throw new Exception('Unexpected query');
}
function sqlsrv_rows_affected($stmt) { return 1; }
define('SQLSRV_FETCH_ASSOC', 2);
function sqlsrv_fetch_array($stmt, $mode) { return array_shift($stmt->rows); }
require_once __DIR__ . '/../public/supplies/sp/tor/api/ContractBackdateApproval.php';
require_once __DIR__ . '/../public/supplies/sp/tor/api/ContractProductTypeGuard.php';
function checkBackdate($condition, $message) {
    if (!$condition) throw new Exception($message);
}
function runBackdate($db, $mode = 'SAVE_BACKDATE', $day = '2026-10-12') {
    $_SESSION = array('user_id' => 10, 'dc_cost_id' => 20);
    // Document type comes from the contract; year must come from the issue date.
    $_REQUEST = array('mode' => $mode, 'dc_doc_id' => 2, 'c_yyyy' => 2570,
        'id' => 77, 'sp_tor_contract_id' => 88, 'contract_date' => $day, 'sp_emp_id' => 999);
    $source = file_get_contents(__DIR__ . '/../public/supplies/sp/tor/api/mnContractCode.php');
    $start = strpos($source, '$mode =');
    $end = strpos($source, '$table =');
    $source = substr($source, $start, $end - $start);
    $source = str_replace("require_once __DIR__ . '/ContractBackdateApproval.php';", '', $source);
    $source = str_replace("require_once __DIR__ . '/ContractProductTypeGuard.php';", '', $source);
    $source = str_replace('exit;', 'throw new EndpointFinished();', $source);
    ob_start();
    try { eval($source); } catch (EndpointFinished $e) {}
    return json_decode(ob_get_clean(), true);
}
$db = new BackdateDB();
$result = runBackdate($db);
checkBackdate($result['success'] && $result['code'] === 'พวช.ซ.0749122.1/2570', 'First suffix');
checkBackdate($db->committed && !$db->rolledBack, 'Successful transaction');
checkBackdate($db->approvalConsumed, 'Approval consumed in numbering transaction');
checkBackdate(array_slice($db->insert, 0, 8) === array(4, 77, 2570, 39122, 10, 20, '2026-10-12', $result['code']), 'Document fields and parent running number');
checkBackdate($db->insert[8] === "วันที่ออกเลข: 12-10-2569\r\nเลขสัญญา: พวช.ซ.0749122.1/2570\r\nประเภท: ย้อนหลัง (สัญญาซื้อ)", 'Stored numbering detail');
checkBackdate($db->update[0] === $result['code'] && $db->update[4] === 88, 'Contract linked to generated number');
$db = new BackdateDB(); $db->sameDay = false; $db->suffix = 2;
$result = runBackdate($db);
checkBackdate($result['success'] && $result['code'] === 'พวช.ซ.0749122.3/2570', 'Fallback and next suffix');
$db = new BackdateDB(); $db->failUpdate = true;
$result = runBackdate($db);
checkBackdate(!$result['success'] && $db->rolledBack && !$db->committed, 'Rollback on contract update failure');
$db = new BackdateDB(); $db->existingCode = 'existing';
$result = runBackdate($db);
checkBackdate(!$result['success'] && $db->rolledBack && !$db->insert, 'Reject already numbered contract');
$db = new BackdateDB(); $db->sameDay = false; $db->hasPrevious = false;
$result = runBackdate($db);
checkBackdate(!$result['success'] && $db->rolledBack, 'Reject missing parent number');
$db = new BackdateDB();
$result = runBackdate($db, 'PREVIEW_BACKDATE');
checkBackdate($result['success'] && !$db->insert && !$db->committed, 'Preview does not write');
$db = new BackdateDB();
$result = runBackdate($db, 'SAVE_BACKDATE', '2026-02-30');
checkBackdate(!$result['success'] && $db->rolledBack && !$db->insert, 'Invalid date does not write');
$today = (new DateTime('now', new DateTimeZone('Asia/Bangkok')))->format('Y-m-d');
$db = new BackdateDB();
$result = runBackdate($db, 'PREVIEW_BACKDATE', $today);
checkBackdate($result['success'] && $result['normal'] && !$db->insert
    && $result['code'] === 'พวช.ซ.0749123/2570' && $result['issue_date'] === $today
    && $result['numbering_type'] === 'ปกติ', 'Today previews next normal number with active year and department');
$db = new BackdateDB();
runBackdate($db, 'SAVE_BACKDATE', $today);
checkBackdate($_REQUEST['mode'] === 'GENCODECST' && !$db->insert, 'Today routes to existing numbering even after unlock');
$db = new BackdateDB(); $db->approved = false;
$result = runBackdate($db);
checkBackdate(!$result['success'] && $db->rolledBack && !$db->insert && !$db->approvalConsumed, 'No approved request cannot issue a number');
$db = new BackdateDB();
$result = runBackdate($db, 'SAVE_BACKDATE', '2026-10-11');
checkBackdate(!$result['success'] && $db->rolledBack && !$db->insert, 'Different date cannot reuse approval');
$db = new BackdateDB(); $db->approved = false;
$result = runBackdate($db, 'GENCODECST', '2026-10-12');
checkBackdate(!$result['success'] && $db->rolledBack && !$db->insert, 'Normal mode with backdate still requires approval');


$db = new BackdateDB(); $db->employeeCode = '';
$result = runBackdate($db);
checkBackdate(!$result['success'] && $db->rolledBack && !$db->insert, 'Missing employee code cannot issue number');

foreach (array('2026-09-30' => 2569, '2026-10-01' => 2570, '2026-10-09' => 2570,
    '2026-01-01' => 2569, '2025-12-31' => 2569) as $issueDay => $fiscalYear) {
    foreach (array('PREVIEW_BACKDATE', 'SAVE_BACKDATE') as $testMode) {
        $db = new BackdateDB();
        $db->expectedYear = $fiscalYear;
        $db->approvalDay = $issueDay;
        $result = runBackdate($db, $testMode, $issueDay);
        checkBackdate($result['success'] && substr($result['code'], -5) === '/' . $fiscalYear,
            'Issue fiscal year for ' . $testMode . ' ' . $issueDay);
        if ($testMode === 'SAVE_BACKDATE') {
            checkBackdate($db->insert[2] === $fiscalYear && $db->committed,
                'Stored year matches issue fiscal year');
        }
    }
}
echo "Backdate contract: all scenarios passed\n";
