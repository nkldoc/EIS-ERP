<?php
// Runs the real endpoint with an isolated SQL driver; never connects to a DB.
if (!isset($argv[1])) {
    foreach (array('preview','save','stale','token','audit_failure','permission','get','mode_tamper','unassigned','history') as $case) {
        $pipes=array();
        $command=escapeshellarg(PHP_BINARY).' -n '.escapeshellarg(__FILE__).' '.escapeshellarg($case);
        $process=proc_open($command,array(1=>array('pipe','w'),2=>array('pipe','w')),$pipes,null,null,array('bypass_shell'=>true));
        $output=stream_get_contents($pipes[1]);$errors=stream_get_contents($pipes[2]);
        fclose($pipes[1]);fclose($pipes[2]);$code=proc_close($process);
        $parts=explode("\nSTATE:",$output);$reply=json_decode($parts[0],true);$state=json_decode($parts[1] ?? '',true);
        if ($code!==0 || !$reply || !$state) throw new RuntimeException($case.': '.$output.$errors);
        $success=in_array($case,array('preview','save','unassigned','history'),true);
        if ($reply['success']!==$success) throw new RuntimeException($case.': unexpected response');
        if ($case==='history' && ($state['begins']!==0 || $state['writes']!==0 || $reply['total']!==1 || $reply['data'][0]['row_id']!==41)) throw new RuntimeException('History must be paginated and read-only');
        if ($case==='save' && ($state['commits']!==1 || $state['audits']!==2)) throw new RuntimeException('Save must audit employee and PR atomically');
        if ($case==='audit_failure' && ($state['rollbacks']!==1 || $state['commits']!==0)) throw new RuntimeException('Audit failure must rollback all changes');
        if (in_array($case,array('token','permission','get'),true) && $state['begins']!==0) throw new RuntimeException('Invalid request reached a transaction');
        if ($case==='stale' && ($state['rollbacks']!==1 || $state['writes']!==0)) throw new RuntimeException('Stale preview must not write');
        if ($case==='preview' && $state['writes']!==0) throw new RuntimeException('Preview must be read-only');
        if ($case==='mode_tamper' && $state['begins']!==0) throw new RuntimeException('Mode tampering reached transaction');
        if ($case==='unassigned' && ($state['writes']!==1 || $state['audits']!==1)) throw new RuntimeException('Unassigned mode must only update one PR, without employees');
    }
    echo "PASS: endpoint permissions, POST/token guards, stale snapshot, atomic audits and rollback\n";
    exit;
}
require __DIR__.'/../public/supplies/sp/adminupdatepr/php/WorklineTransferService.php';
$case=$argv[1];$state=array('begins'=>0,'commits'=>0,'rollbacks'=>0,'writes'=>0,'audits'=>0);
class DatabaseServer { public $conn='fake'; }
define('SQLSRV_FETCH_ASSOC',2);
function sqlsrv_begin_transaction($conn){global $state;$state['begins']++;return true;}
function sqlsrv_commit($conn){global $state;$state['commits']++;return true;}
function sqlsrv_rollback($conn){global $state;$state['rollbacks']++;return true;}
function sqlsrv_free_stmt($stmt){}
function sqlsrv_errors(){return array('simulated failure');}
function sqlsrv_fetch_array($stmt,$mode){return array_shift($stmt->rows);}
function sqlsrv_query($conn,$sql,$params=array()){
    global $case,$state;
    if (strpos($sql,'UPDATE ')===0){$state['writes']++;$rows=array();}
    elseif (strpos($sql,'FROM NMU_ERPLOG..sys_log_change l')!==false) {
        if (strpos($sql,"l.table_name='sp_tor'")===false || strpos($sql,"l.field_name='dc_department_id'")===false) throw new RuntimeException('History must only read PR workline changes');
        if (strpos($sql,'COUNT(*)')!==false) $rows=array(array('total'=>1));
        else {
            if ($params!==array(0,50)) throw new RuntimeException('History pagination is not bound');
            foreach (array('t.i_pr_year AS pr_year','l.old_value AS source_workline_id','l.new_value AS target_workline_id','cur.c_name AS current_workline_name','owner.c_name AS current_owner_name','l.remarks,CASE','varchar(23)') as $fragment) {
                if (strpos($sql,$fragment)===false) throw new RuntimeException('Missing history detail: '.$fragment);
            }
            $rows=array(array('row_id'=>41,'transfer_mode'=>'unassigned'));
        }
    }
    elseif (strpos($sql,'INSERT ')===0){if($case==='audit_failure')return false;$state['audits']++;$rows=array();}
    elseif (strpos($sql,'FROM dbo.dc_user')!==false)$rows=$case==='permission'?array():array(array('dc_user_id'=>99));
    elseif (strpos($sql,'FROM dbo.sp_department')!==false)$rows=array(array('id'=>2),array('id'=>3));
    elseif (strpos($sql,'FROM dbo.sp_tor')!==false)$rows=array(array('id'=>41,'dc_department_id'=>2,'sp_emp_id'=>$case==='unassigned'?0:7));
    else $rows=array(array('id'=>7,'dc_department_id'=>2));
    return (object)array('rows'=>$rows);
}
$_SESSION=array('user_id'=>99,'dc_cost_id'=>5);
$_SERVER['REQUEST_METHOD']=$case==='get'?'GET':'POST';
$_POST=array('action'=>$case==='preview'?'preview':'save','source'=>2,'target'=>3,'token'=>'valid');
if ($case==='history') $_POST=array('action'=>'history');
$mode=$case==='unassigned'?'unassigned':'all';$sourceId=2;
$_POST['mode']=$case==='mode_tamper'?'unassigned':$mode;$_POST['source']=$sourceId;
$snapshot=worklineTransferSnapshot(function($sql,$params){$s=sqlsrv_query('fake',$sql,$params);return $s->rows;},$sourceId,3,$mode);
$_SESSION['workline_transfer_preview']=array('source'=>$sourceId,'target'=>3,'mode'=>$mode,'created_at'=>time(),'token'=>$case==='token'?'wrong':'valid','fingerprint'=>$case==='stale'?'stale':worklineTransferFingerprint($snapshot));
register_shutdown_function(function()use(&$state){echo "\nSTATE:".json_encode($state);});
$source=file_get_contents(__DIR__.'/../public/supplies/sp/adminupdatepr/php/WorklineTransfer.php');
$source=preg_replace('/^require .*;\R/m','',$source);
eval(substr($source,5));
