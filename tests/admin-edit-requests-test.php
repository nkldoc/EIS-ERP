<?php
// Isolated API scenarios: php -n tests/admin-edit-requests-test.php <scenario>. No database/config loaded.
if (extension_loaded('sqlsrv')) exit('Use php -n');
$case = $argv[1] ?? 'own';
define('SQLSRV_FETCH_ASSOC', 2);
class DatabaseServer { public $conn = 'fake'; }
class EditTestRows { public $rows; function __construct($rows) { $this->rows = $rows; } }
$queries = [];
if (!extension_loaded('sqlsrv')) {
function sqlsrv_fetch_array($stmt, $mode) { return array_shift($stmt->rows); }
function sqlsrv_query($conn, $sql, $params = []) {
    global $queries, $case;
    $queries[] = [$sql, $params];
    if (strpos($sql, 'OBJECT_ID') !== false) return new EditTestRows([['table_id'=>$case === 'schema' ? null : 1]]);
    if (strpos($sql, 'COUNT(*)') !== false) return new EditTestRows([['n'=>2]]);
    if (strpos($sql, 'UPDATE') === 0) return new EditTestRows($case === 'conflict' ? [] : [['request_id'=>5]]);
    return new EditTestRows([]);
}
}
$_SESSION = ['user_id'=>7,'dc_center_user'=>in_array($case,['admin','resolve','conflict'],true) ? 1 : 0];
$_SERVER['REQUEST_METHOD'] = 'POST';
$token = hash_hmac('sha256','admin-edit-requests|7',session_id());
$_POST = ['mode'=>'LIST'];
if (in_array($case,['create','invalid','csrf'],true)) $_POST = ['mode'=>'CREATE','csrf'=>$token,'document_type'=>'VAT','document_code'=>'VAT-001','reason'=>'แก้ไขจำนวนภาษี'];
if ($case === 'invalid') $_POST['document_type'] = 'SQL';
if ($case === 'csrf') $_POST['csrf'] = 'bad';
if (in_array($case,['resolve','forbidden','conflict'],true)) $_POST = ['mode'=>'RESOLVE','csrf'=>$token,'request_id'=>5,'status'=>'completed','result_note'=>'ตรวจสอบและแก้ไขแล้ว'];
if ($case === 'anonymous') $_SESSION = [];
ob_start();
register_shutdown_function(function () use ($case) {
    global $queries;
    $result = json_decode(ob_get_clean(), true);
    $expected = ['invalid'=>400,'csrf'=>403,'forbidden'=>403,'anonymous'=>401,'schema'=>503,'conflict'=>409];
    $status = http_response_code() ?: 200;
    $assert = function ($ok, $message) { if (!$ok) { fwrite(STDERR, $message . "\n"); exit(1); } };
    $assert($status === ($expected[$case] ?? 200), 'Unexpected response status');
    $assert(is_array($result), 'Expected JSON');
    if (in_array($case,['own','admin'],true)) {
        $assert($result['pending_count'] === 2, 'Incorrect pending count');
        foreach (array_slice($queries,1) as [$sql,$params]) {
            $assert(($case === 'own') === (strpos($sql,'r.requester_id=?') !== false), 'Incorrect ownership scope');
            $assert($params === ($case === 'own' ? [7] : []), 'Incorrect scope parameters');
        }
    }
    if (in_array($case,['csrf','forbidden','anonymous'],true)) $assert(!$queries, 'Unauthorized request reached database');
    if ($case === 'invalid') $assert(count($queries) === 1, 'Invalid request wrote data');
    if ($case === 'create') {
        [$sql,$params] = $queries[1];
        $assert(strpos($sql,'VALUES (?,?,?,?)') !== false && $params[3] === 7, 'Insert must bind authenticated owner');
    }
    if (in_array($case,['resolve','conflict'],true)) {
        [$sql,$params] = $queries[1];
        $assert(strpos($sql,"AND status='pending'") !== false && strpos($sql,'OUTPUT INSERTED.request_id') !== false, 'Missing concurrent decision guard');
        $assert($params[2] === 7, 'Missing audit actor');
    }
    echo "PASS $case\n";
});
$source = file_get_contents(__DIR__.'/../public/supplies/sp/tor/api/adminEditRequests.php');
$source = preg_replace('/^require_once .*;\R/m', '', $source);
eval(substr($source,5));
