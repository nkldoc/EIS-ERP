<?php
// Standalone: php -n tests/pr-contract-amount-admin-test.php; SQL Server is stubbed.
$scenario = $argv[1] ?? '';
if ($scenario === '') {
    foreach (array('load','save','nonadmin','csrf','stale','negative','precision','foreign','period','other-contract','audit-failure','bookings','booking-only','split','booking-mismatch','booking-foreign','booking-stale','booking-audit-failure') as $case) {
        passthru(escapeshellarg(PHP_BINARY) . ' -n ' . escapeshellarg(__FILE__) . ' ' . escapeshellarg($case), $status);
        if ($status !== 0) exit($status);
    }
    exit;
}
define('SQLSRV_FETCH_ASSOC', 2);
class DatabaseServer { public $conn = 'fake'; }
if (!function_exists('mb_strlen')) {
    function mb_strlen($value, $encoding) { return strlen($value); }
}
$queries = array(); $committed = false; $rolledBack = false;
$prRow = array('tor_id'=>8,'c_code'=>'PR8','f_total_amt'=>'419768.00');
$contractRow = array('sp_tor_contract_id'=>7,'c_code'=>'CON7','f_total_amt'=>'419768.00');
if ($scenario==='booking-only') { $prRow['f_total_amt']='677268.00'; $contractRow['f_total_amt']='677268.00'; }
$bookingRows = array();
if (in_array($scenario,array('bookings','booking-only','split','booking-mismatch','booking-foreign','booking-stale','booking-audit-failure'),true)) {
    $bookingRows=array(array('bg_reserve_money_id'=>20115,'po_id'=>null,'f_amt'=>'419768.00','i_year'=>2026,'dc_budget_type_id'=>49),
        array('bg_reserve_money_id'=>20116,'po_id'=>7,'f_amt'=>'419768.00','i_year'=>2026,'dc_budget_type_id'=>49));
    if ($scenario==='split') $bookingRows[]=array('bg_reserve_money_id'=>20117,'po_id'=>7,'f_amt'=>'0.00','i_year'=>2026,'dc_budget_type_id'=>50);
}
function sqlsrv_query($conn, $sql, $params = array()) {
    global $queries,$scenario,$prRow,$contractRow,$bookingRows;
    $queries[] = array($sql,$params);
    if (strpos($sql,'INSERT INTO') === 0 && $scenario === 'audit-failure') return false;
    if (strpos($sql,'INSERT INTO') === 0 && $scenario === 'booking-audit-failure' && $params[0]==='bg_reserve_money') return false;
    $rows = array();
    if (strpos($sql,'SELECT tor_id') === 0) $rows = array($prRow);
    elseif (strpos($sql,'SELECT bg_reserve_money_id')===0) {
        if (strpos($sql,'ISNULL(chk_id,0)=0')===false || strpos($sql,'i_sys=1 AND i_enable=1 AND pr_id=?')===false || $params!==array(8)) throw new RuntimeException('Unsafe booking scope');
        $rows=$bookingRows;
        if ($scenario==='booking-stale') $rows[0]['f_amt']='100.00';
    }
    elseif (strpos($sql,'SELECT sp_tor_contract_id,c_code') === 0) $rows = $scenario === 'foreign' ? array() : array($contractRow);
    elseif (strpos($sql,'SELECT CASE') === 0) $rows = array(array('exceeds'=>$scenario === 'period' ? 1 : 0));
    elseif (strpos($sql,'SELECT sp_tor_contract_id,f_total_amt') === 0) {
        $rows = array($contractRow);
        if ($scenario === 'other-contract') $rows[] = array('sp_tor_contract_id'=>99,'f_total_amt'=>'900000.00');
    }
    return (object)array('rows'=>$rows,'index'=>0);
}
function sqlsrv_fetch_array($stmt,$mode) { return $stmt->rows[$stmt->index++] ?? null; }
function sqlsrv_begin_transaction($conn) { return true; }
function sqlsrv_commit($conn) { $GLOBALS['committed']=true; return true; }
function sqlsrv_rollback($conn) { $GLOBALS['rolledBack']=true; return true; }
$_SESSION = array('user_id'=>42,'dc_center_user'=>$scenario === 'nonadmin' ? 0 : 1,'dc_cost_id'=>3);
$_SERVER['REQUEST_METHOD'] = $scenario === 'load' ? 'GET' : 'POST';
$_GET = array('sp_tor_id'=>8,'sp_tor_contract_id'=>7);
$_POST = array('mode'=>'save','sp_tor_id'=>8,'sp_tor_contract_id'=>7,
    'csrf_token'=>hash_hmac('sha256','pr-contract-amount|42|8|7',session_id()),
    'snapshot'=>hash_hmac('sha256',json_encode(array(array($prRow),array($contractRow),$bookingRows)),session_id()),
    'pr_amount'=>'677268.00','contracts'=>'{"7":"677268.00"}','reason'=>'Correction');
if ($scenario === 'csrf') $_POST['csrf_token']='wrong';
if ($scenario === 'stale') $_POST['snapshot']='wrong';
if ($scenario === 'negative') $_POST['pr_amount']='-1';
if ($scenario === 'precision') $_POST['contracts']='{"7":"500000.001"}';
if ($scenario === 'load') $_POST=array();
if ($bookingRows) $_POST['bookings']=json_encode(array(20115=>'677268.00',20116=>'677268.00'));
if ($scenario==='split') $_POST['bookings']=json_encode(array(20115=>'677268.00',20116=>'500000.00',20117=>'177268.00'));
if ($scenario==='booking-mismatch') $_POST['bookings']=json_encode(array(20115=>'1.00',20116=>'677268.00'));
if ($scenario==='booking-foreign') $_POST['bookings']=json_encode(array(20115=>'677268.00',20121=>'677268.00'));
$expected = array('load'=>200,'save'=>200,'nonadmin'=>403,'csrf'=>403,'stale'=>409,'negative'=>400,
    'precision'=>400,'foreign'=>409,'period'=>400,'other-contract'=>400,'audit-failure'=>500,
    'bookings'=>200,'booking-only'=>200,'split'=>200,'booking-mismatch'=>400,'booking-foreign'=>400,'booking-stale'=>409,'booking-audit-failure'=>500);
ob_start();
register_shutdown_function(function () use ($scenario,$expected) {
    global $queries,$committed,$rolledBack;
    $result=json_decode(ob_get_clean(),true);
    $ok=is_array($result) && http_response_code()===$expected[$scenario] && $result['success']===($expected[$scenario]===200);
    if ($scenario==='save') {
        $updates=array_values(array_filter($queries,function($q){return strpos($q[0],'UPDATE dbo.')===0;}));
        $logs=array_values(array_filter($queries,function($q){return strpos($q[0],'INSERT INTO')===0;}));
        $ok=$ok && $committed && !$rolledBack && count($updates)===2 && count($logs)===2
            && $updates[0][1]===array('677268.00',42,3,8) && $updates[1][1]===array('677268.00',42,3,7)
            && $logs[0][1][4]==='419768.00' && $logs[0][1][5]==='677268.00';
    } elseif ($scenario==='load') $ok=$ok && !$committed && $result['pr']['tor_id']===8 && count($result['contracts'])===1;
    elseif (in_array($scenario,array('bookings','booking-only','split'),true)) {
        $bookingWrites=array_values(array_filter($queries,function($q){return strpos($q[0],'UPDATE NMU_EIS..bg_reserve_money')===0;}));
        $ok=$ok && $committed && !$rolledBack && count($bookingWrites)===($scenario==='split'?3:2);
        foreach($bookingWrites as $write) $ok=$ok && strpos($write[0],'ISNULL(chk_id,0)=0')!==false && in_array($write[1][1],array(20115,20116,20117),true);
        $ok=$ok && $bookingWrites[0][1]===array('677268.00',20115,8) && $bookingWrites[1][1][0]===($scenario==='split'?'500000.00':'677268.00');
        if ($scenario==='booking-only') $ok=$ok && count(array_filter($queries,function($q){return strpos($q[0],'UPDATE dbo.')===0;}))===0;
    }
    else {
        $writes=array_filter($queries,function($q){return strpos($q[0],'UPDATE dbo.')===0;});
        $ok=$ok && !$committed && (in_array($scenario,array('audit-failure','booking-audit-failure'),true) ? $rolledBack : count($writes)===0);
    }
    if (!$ok) { fwrite(STDERR,'FAIL: '.$scenario.' response '.json_encode($result).' status '.http_response_code().PHP_EOL); exit(1); }
    echo 'PASS: '.$scenario.PHP_EOL;
});
$source=file_get_contents(__DIR__.'/../public/supplies/sp/tor/api/prContractAmountAdmin.php');
$source=preg_replace('/^<\?php\s*|^require_once[^\n]*\n/m','',$source);
eval($source);
