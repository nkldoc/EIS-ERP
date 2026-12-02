<?php
// No database required: exercise the read-only handler with a query stub.
// Run: php -n tests/issued-contract-search-test.php
$source = file_get_contents(__DIR__ . '/../public/supplies/sp/tor/api/mnTorCheckList.php');
$start = strpos($source, "if (\$mode === 'LIST_ISSUED_CONTRACTS')");
$end = strpos($source, '$table =', $start);
$handler = str_replace('exit;', 'return;', substr($source, $start, $end - $start));
function sqlsrv_query($conn, $sql, $params) {
    $GLOBALS['capturedQuery'] = [$sql, $params];
    return $GLOBALS['queryWorks'];
}
class HistoryDatabaseStub {
    public $conn = null;
    public function Fetch($stmt) { return false; }
}
function checkHistory($condition, $message) {
    if (!$condition) { throw new RuntimeException($message); }
}
function runHistory($day, $cost, $audit = false, $works = true) {
    global $handler, $capturedQuery, $queryWorks;
    $capturedQuery = null;
    $queryWorks = $works;
    $_REQUEST = ['issue_date' => $day];
    $mode = 'LIST_ISSUED_CONTRACTS';
    $dc_cost_id = $cost;
    $isAuditViewAll = $audit;
    $db = new HistoryDatabaseStub();
    http_response_code(200);
    ob_start();
    eval($handler);
    $result = json_decode(ob_get_clean(), true);
    return [$result, $capturedQuery, http_response_code()];
}
[$result, $query] = runHistory('2026-12-31', 17);
checkHistory($result['success'] && $result['total'] === 0, 'Empty result must succeed');
checkHistory($query[1] === ['2026-12-31', '2027-01-01', 17], 'Date boundary and scope binding');
checkHistory(strpos($query[0], 'AND t.dc_cost2_id = ?') !== false, 'Restrict unit visibility');
checkHistory(strpos($query[0], 'COALESCE(g.d_gen_date, g.d_create)') !== false, 'Include normal and backdated numbering');
foreach ([0, 3, 38] as $cost) {
    [, $query] = runHistory('2026-12-02', $cost);
    checkHistory(count($query[1]) === 2, 'Central units can view all');
}
[, $query] = runHistory('2026-12-02', 17, true);
checkHistory(count($query[1]) === 2, 'Audit allow-list can view all');
foreach (['', '2026-02-30', '2026-12-02 OR 1=1'] as $invalid) {
    [$result, $query, $status] = runHistory($invalid, 17);
    checkHistory(!$result['success'] && $query === null && $status === 400, 'Reject invalid dates before querying');
}
[$result, , $status] = runHistory('2026-12-02', 17, false, false);
checkHistory(!$result['success'] && $status === 500, 'Query failure must not appear as no results');
echo "Issued contract search checks passed\n";
