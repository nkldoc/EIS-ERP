<?php
// Run: php -n tests/pr-menu-transfer-endpoint-test.php. Isolated driver; no DB connection.
if (!isset($argv[1])) {
    $cases=array('options','search','search_limit','history','custom','all','clear','st0003','noop','stale','outside','token','expired','target','csrf','permission','login','get','audit_failure','commit_failure');
    foreach ($cases as $case) {
        $pipes=array();
        $process=proc_open(escapeshellarg(PHP_BINARY).' -n '.escapeshellarg(__FILE__).' '.escapeshellarg($case),array(1=>array('pipe','w'),2=>array('pipe','w')),$pipes);
        $out=stream_get_contents($pipes[1]);$err=stream_get_contents($pipes[2]);fclose($pipes[1]);fclose($pipes[2]);$code=proc_close($process);
        $parts=explode("\nSTATE:",$out);$reply=json_decode($parts[0],true);$state=json_decode($parts[1] ?? '',true);
        if ($code!==0 || !$reply || !$state) throw new RuntimeException($case.': '.$out.$err);
        $success=in_array($case,array('options','search','history','custom','all','clear','st0003','noop'),true);
        if ($reply['success']!==$success) throw new RuntimeException($case.': unexpected reply '.$out);
        if (in_array($case,array('options','search','search_limit','history','outside','token','expired','csrf','permission','login','get'),true) && ($state['begins']!==0 || $state['writes']!==0)) throw new RuntimeException($case.': read/guard reached transaction');
        if ($case==='custom' && ($state['writes']!==1 || count($state['audits'])!==1 || $state['ids']!==array(41))) throw new RuntimeException('Custom selection changed other PRs');
        if ($case==='all' && ($state['writes']!==2 || count($state['audits'])!==2 || $state['ids']!==array(41,42))) throw new RuntimeException('ALL did not use complete server preview');
        if ($case==='clear' && ($state['writes']!==1 || count($state['audits'])!==2 || $state['audits'][1][5]!==null)) throw new RuntimeException('Workline clear was not audited');
        if ($case==='st0003' && ($state['writes']!==1 || count($state['audits'])!==2 || $state['audits'][1][5]!==null || $state['audits'][0][5]!==124)) throw new RuntimeException('ST0003 must force NULL workline even when client opts out');
        if ($case==='noop' && ($state['writes']!==0 || $reply['unchanged']!==1 || $reply['changed']!==0)) throw new RuntimeException('No-op should not write');
        if (in_array($case,array('audit_failure','commit_failure','stale','target'),true) && ($state['rollbacks']!==1 || $state['commits']!==0)) throw new RuntimeException($case.': changes not rolled back');
        if ($case==='stale' && $state['writes']!==0) throw new RuntimeException('Stale PR was updated');
        if ($case==='search' && (count($reply['data'])!==2 || empty($reply['token']))) throw new RuntimeException('Search did not return preview token');
        if ($case==='history' && ($reply['total']!==1 || $reply['data'][0]['new_value']!==26)) throw new RuntimeException('History failed');
    }
    echo "PASS: menu transfer search/options/history, custom/ALL, no-op, stale/expiry/permission/CSRF guards, atomic audit rollback\n";
    exit;
}
require __DIR__.'/../public/supplies/sp/adminupdatepr/php/PRMenuTransferService.php';
require __DIR__.'/../app/WorkspaceSecurity.php';
$case=$argv[1];$state=array('begins'=>0,'commits'=>0,'rollbacks'=>0,'writes'=>0,'audits'=>array(),'ids'=>array());
class DatabaseServer {public $conn='fake';}
define('SQLSRV_FETCH_ASSOC',2);
function sqlsrv_begin_transaction($c){global $state;$state['begins']++;return true;}
function sqlsrv_commit($c){global $state,$case;if($case==='commit_failure')return false;$state['commits']++;return true;}
function sqlsrv_rollback($c){global $state;$state['rollbacks']++;return true;}
function sqlsrv_free_stmt($s){}
function sqlsrv_fetch_array($s,$m){return array_shift($s->rows);}
function sqlsrv_errors(){return array('simulated failure');}
$fixture=array(
    array('id'=>41,'c_code'=>'PR41','c_name'=>'Test 41','i_pr_year'=>2027,'i_enabled'=>1,'i_is_notor'=>0,'dc_department_id'=>1,'sp_emp_id'=>0,'tor_status_id'=>$case==='noop'?26:24,'updated_at'=>'2026-12-09 10:28:46.777'),
    array('id'=>42,'c_code'=>'PR42','c_name'=>'Test 42','i_pr_year'=>2027,'i_enabled'=>1,'i_is_notor'=>0,'dc_department_id'=>4,'sp_emp_id'=>7,'tor_status_id'=>13,'updated_at'=>'2026-12-09 10:28:46.780')
);
function sqlsrv_query($conn,$sql,$params=array()){
    global $case,$state,$fixture;
    $data=array();
    if(strpos($sql,'UPDATE dbo.sp_tor')===0){
        if(strpos($sql,'sp_emp_id=')!==false)throw new RuntimeException('Employee ownership must stay intact');
        if(in_array($case,array('clear','st0003'),true)!==(strpos($sql,'dc_department_id=NULL')!==false))throw new RuntimeException('Unexpected workline change');
        if($params[0]!==($case==='st0003'?124:26))throw new RuntimeException('Wrong target menu');
        $state['writes']++;$state['ids'][]=$params[3];
    } elseif(strpos($sql,'INSERT INTO NMU_ERPLOG')===0){
        if($case==='audit_failure')return false;
        $state['audits'][]=$params;
    } elseif(strpos($sql,'FROM dbo.dc_user u JOIN dbo.dc_menu')!==false){
        $data=$case==='permission'?array():array(array('dc_user_id'=>1));
    } elseif(strpos($sql,'FROM NMU_ERPLOG..sys_log_change l')!==false){
        if(strpos($sql,'COUNT(*)')!==false)$data=array(array('total'=>1));
        else {if(array_slice($params,-2)!==array(0,50))throw new RuntimeException('Unbound history pagination');$data=array(array('row_id'=>41,'new_value'=>26));}
    } elseif(strpos($sql,'FROM dbo.sp_tor t')!==false){
        if(strpos($sql,'UPDLOCK')!==false){
            foreach($fixture as $row)if(in_array($row['id'],$params,true))$data[]=$row;
            if($case==='stale')$data[0]['tor_status_id']=13;
        } else {
            if(strpos($sql,'ISNULL(t.dc_department_id,0)=?')===false || $params!==array(4,0,24,'%PR[%][_]%','%PR[%][_]%'))throw new RuntimeException('Search filters must be bound and LIKE literals escaped');
            $data=$case==='search_limit'?array_fill(0,2001,$fixture[0]):$fixture;
        }
    } elseif(strpos($sql,'FROM dbo.sp_status_hdr WITH')!==false)$data=$case==='target'?array():array(array('id'=>$case==='st0003'?124:26,'code'=>$case==='st0003'?'ST0003':'ST0002'));
    elseif(strpos($sql,'FROM dbo.sp_status_hdr')!==false)$data=array(array('id'=>26,'label'=>'ST0002','code'=>'ST0002'));
    elseif(strpos($sql,'FROM dbo.sp_department')!==false)$data=array(array('id'=>4,'label'=>'Purchasing 3'));
    elseif(strpos($sql,'FROM dbo.sp_emp')!==false)$data=array(array('id'=>7,'dc_department_id'=>4,'label'=>'Employee 7'));
    else throw new RuntimeException('Unexpected SQL');
    return (object)array('rows'=>$data);
}
$_SESSION=array('user_id'=>1,'dc_cost_id'=>38,'workspace_csrf'=>'valid-csrf');
$_SESSION['pr_menu_transfer_preview']=prMenuTransferPreview($fixture);
$_SERVER['REQUEST_METHOD']=$case==='get'?'GET':'POST';
$_POST=array('action'=>'save','token'=>$_SESSION['pr_menu_transfer_preview']['token'],'selection'=>'custom','ids'=>'[41]','target'=>26,'clear_department'=>'0','reason'=>'Correct menu','csrf_token'=>'valid-csrf');
if($case==='all')$_POST['selection']='all';
if($case==='clear')$_POST['clear_department']='1';
if($case==='st0003')$_POST['target']=124; // resolve behavior by menu code, not a hardcoded status ID
if($case==='outside')$_POST['ids']='[999]';
if($case==='token')$_POST['token']='wrong';
if($case==='expired')$_SESSION['pr_menu_transfer_preview']['created_at']=time()-901;
if($case==='csrf')$_POST['csrf_token']='wrong';
if($case==='login')unset($_SESSION['user_id']);
if(in_array($case,array('options','search','search_limit','history'),true))$_POST=array('action'=>$case==='search_limit'?'search':$case,'department'=>4,'employee'=>0,'status'=>24,'q'=>'PR%_');
register_shutdown_function(function()use(&$state){echo "\nSTATE:".json_encode($state);});
$source=file_get_contents(__DIR__.'/../public/supplies/sp/adminupdatepr/php/PRMenuTransfer.php');
$source=preg_replace('/^require(?:_once)? .*;\R/m','',$source);
eval(substr($source,5));
