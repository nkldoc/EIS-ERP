<?php
// php -n tests/pr-lifecycle-test.php [cancel|enable|csrf|denied|finance|stale|reservestale|reservefail|reserveauditfail|auditfail|missing|load]
if (extension_loaded('sqlsrv')) exit('Run with php -n');
require __DIR__.'/../public/supplies/sp/adminupdatepr/php/PRLifecycleService.php';
$case = $argv[1] ?? 'cancel';
$updates = array(); $logs = array(); $commit = false; $rollback = false;
class DatabaseServer { public $conn = 'fake'; }
define('SQLSRV_FETCH_ASSOC',2);
function sqlsrv_begin_transaction($c) { return true; }
function sqlsrv_commit($c) { $GLOBALS['commit'] = true; return true; }
function sqlsrv_rollback($c) { $GLOBALS['rollback'] = true; $GLOBALS['updates']=array(); $GLOBALS['logs']=array(); return true; }
function sqlsrv_free_stmt($s) {}
function sqlsrv_errors() { return array(); }
function mb_strlen($s,$encoding) { return strlen($s); }
function sqlsrv_fetch_array($s,$type) { return array_shift($s->rows); }
function sqlsrv_query($c,$sql,$params=array()) {
    global $case,$updates,$logs;
    $data = array();
    if (strpos($sql,'SELECT u.dc_user_id')===0) $data = $case==='denied' ? array() : array(array('dc_user_id'=>1));
    elseif (strpos($sql,'SELECT [')===0) {
        if (strpos($sql,'NMU_EIS.dbo.')!==false) {
            if (strpos($sql,'i_sys=1 AND i_enable=1')===false || strpos($sql,'UPDLOCK,HOLDLOCK')===false || $params!==array(10)) throw new RuntimeException('Reservation scope/lock missing');
            $data = array(array('id'=>101,'i_enabled'=>1,'f_amt'=>$case==='reservestale'?101:100,'i_reserve'=>1));
        } else $data = array(array('id'=>10,'i_enabled'=>$case==='enable'?2:1));
        if (strpos($sql,'dbo.[sp_tor]')!==false && $case==='missing') $data=array();
    } elseif (strpos($sql,'SELECT h.sp_check_period_hdr_id')===0) $data=$case==='finance'?array(array('sp_check_period_hdr_id'=>10)):array();
    elseif (strpos($sql,'UPDATE')===0) {
        if ($case==='reservefail' && strpos($sql,'bg_reserve_overlap')!==false) return false;
        $updates[]=array($sql,$params);
    }
    elseif (strpos($sql,'INSERT')===0) {
        if ($case==='auditfail' || ($case==='reserveauditfail' && $params[0]==='bg_reserve_overlap')) return false;
        $logs[]=array($sql,$params);
    }
    else throw new RuntimeException('Unexpected query');
    return (object)array('rows'=>$data);
}
function prLifecycleReply($result) {
    global $case,$updates,$logs,$commit,$rollback;
    $ok=in_array($case,array('cancel','enable','load'),true);
    if ($result['success'] !== $ok) { echo json_encode($result); exit(1); }
    if ($case==='load') {
        if (!$rollback || $commit || count($result['counts'])!==7 || empty($result['csrf_token'])) exit(2);
        foreach (array(5,6) as $index) {
            $summary=$result['counts'][$index];
            if (empty($summary['reservation']) || $summary['count']!==1 || $summary['amount']!=100 || $summary['ids']!==array(101)) exit(8);
        }
    } elseif ($ok) {
        $expected=7;
        if (!$commit || count($updates)!==$expected || count($logs)!==$expected) exit(3);
        foreach ($updates as $index=>$update) if ($update[1][0]!==($case==='enable' && $index<5?1:2)) exit(4);
        foreach ($logs as $log) if ($log[1][6]!==1 || $log[1][7]!=='PR lifecycle: test') exit(5);
        foreach (array(5,6) as $index) {
            if (strpos($updates[$index][0],'NMU_EIS.dbo.')===false || $logs[$index][1][3]!=='i_enable') exit(9);
        }
    } elseif ($commit || $updates || $logs) exit(6);
    if (in_array($case,array('finance','stale','reservestale','reservefail','reserveauditfail','auditfail','missing'),true) && !$rollback) exit(7);
    echo "PASS: $case\n"; exit;
}
$_SESSION=array('user_id'=>1,'dc_cost_id'=>38,'dc_center_user'=>1,'pr_lifecycle_csrf'=>'token');
$_SERVER['REQUEST_METHOD']='POST';
$_REQUEST=array('action'=>$case==='load'?'load':'save','id'=>10);
$mockRows=function($sql,$params) { $s=sqlsrv_query('fake',$sql,$params); return $s->rows; };
$previewCase=$case;
if (in_array($case,array('missing','reservestale'),true)) $case='cancel';
$fingerprint=prLifecycleFingerprint(prLifecycleTargets($mockRows,10));
$case=$previewCase;
$_POST=array('state'=>$case==='enable'?1:2,'reason'=>'test','csrf_token'=>$case==='csrf'?'wrong':'token',
    'fingerprint'=>$case==='stale'?'wrong':$fingerprint);
// The missing case must reach the endpoint rather than fail during preview setup.
$source=file_get_contents(__DIR__.'/../public/supplies/sp/adminupdatepr/php/PRLifecycle.php');
$source=preg_replace('/^require .*;\R/m','',$source);
$source=preg_replace('/^function prLifecycleReply\(\$data\).*\R/m','',$source);
eval(substr($source,5));
