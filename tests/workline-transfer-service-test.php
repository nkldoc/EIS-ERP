<?php
require __DIR__.'/../public/supplies/sp/adminupdatepr/php/WorklineTransferService.php';
function checkLine($condition,$message) { if (!$condition) throw new RuntimeException($message); }
foreach (array(array(),array('source'=>1,'target'=>1),array('source'=>-1,'target'=>2),array('source'=>'1 OR 1=1','target'=>2)) as $invalid) {
    try { worklineTransferInput($invalid); throw new RuntimeException('Invalid input accepted'); }
    catch (InvalidArgumentException $expected) {}
}
checkLine(worklineTransferInput(array('source'=>'2','target'=>'3'))===array(2,3),'Parse workline IDs');
$calls=array();
$snapshot=worklineTransferSnapshot(function($sql,$params) use (&$calls) {
    $calls[]=array($sql,$params);
    if (strpos($sql,'FROM dbo.sp_department')!==false) return array(array('id'=>2),array('id'=>3));
    if (strpos($sql,'FROM dbo.sp_emp WITH')!==false && strpos($sql,'FROM dbo.sp_tor')===false) return array(array('id'=>7,'dc_department_id'=>2,'i_enable'=>2));
    return array(array('id'=>41,'dc_department_id'=>2,'sp_emp_id'=>7,'i_enabled'=>2),array('id'=>42,'dc_department_id'=>9,'sp_emp_id'=>7),array('id'=>43,'dc_department_id'=>3,'sp_emp_id'=>7));
},2,3);
checkLine(count($snapshot['employees'])===1 && count($snapshot['prs'])===3,'Inactive employees, cancelled PRs and different-workline PRs are retained');
checkLine($calls[2][1]===array(2,2) && strpos($calls[2][0],'OR t.sp_emp_id IN')!==false,'Include PR workline and employee workline');
$fingerprint=worklineTransferFingerprint($snapshot);
$changed=$snapshot;$changed['prs'][0]['sp_emp_id']=8;
checkLine(!hash_equals($fingerprint,worklineTransferFingerprint($changed)),'Detect reassigned PR after preview');
$changed=$snapshot;$changed['employees'][0]['dc_department_id']=4;
checkLine(!hash_equals($fingerprint,worklineTransferFingerprint($changed)),'Detect employee moved after preview');
$writes=array();
$counts=worklineTransferSave(function($sql,$params) use (&$writes) {$writes[]=array($sql,$params);},$snapshot,99,5);
checkLine($counts===array('employees'=>1,'prs'=>2),'Skip PRs already in target workline');
checkLine(count($writes)===6,'One audit entry per updated employee or PR');
foreach ($writes as $index=>$write) {
    if ($index%2===0) {
        checkLine(strpos($write[0],'SET dc_department_id=?')!==false,'Only workline changes');
        checkLine(strpos($write[0],'SET sp_emp_id')===false,'Employee owner is preserved');
        checkLine($write[1][0]===3 && $write[1][1]===99,'Bound target and actor');
    } else checkLine($write[1][3]==='dc_department_id' && $write[1][5]===3,'Audit old and new workline');
}
$failed=false;
try { worklineTransferSave(function(){throw new RuntimeException('audit unavailable');},$snapshot,99,5); }
catch (RuntimeException $expected) {$failed=true;}
checkLine($failed,'Write errors propagate to transaction rollback');
checkLine(worklineTransferInput(array('mode'=>'unassigned','source'=>2,'target'=>3))===array(2,3),'Unassigned owner mode requires a source workline');
$unassignedQueries=array();
$unassigned=worklineTransferSnapshot(function($sql,$params)use(&$unassignedQueries){
    $unassignedQueries[]=$sql;
    if(strpos($sql,'FROM dbo.sp_tor')!==false)checkLine($params===array(2),'Bind selected source workline');
    if(strpos($sql,'FROM dbo.sp_department')!==false)return array(array('id'=>2),array('id'=>3));
    checkLine(strpos($sql,'WHERE t.dc_department_id=? AND ISNULL(t.sp_emp_id,0)=0')!==false,'Only ownerless PRs in the chosen workline selected');
    return array(array('id'=>55,'dc_department_id'=>2,'sp_emp_id'=>0));
},2,3,'unassigned');
checkLine(!$unassigned['employees'] && count($unassignedQueries)===2,'Unassigned mode never loads employees for transfer');
$unassignedWrites=array();
$counts=worklineTransferSave(function($sql,$params)use(&$unassignedWrites){$unassignedWrites[]=$sql;},$unassigned,99,5);
checkLine($counts===array('employees'=>0,'prs'=>1),'Only unassigned PRs move');
checkLine(strpos($unassignedWrites[0],'dbo.[sp_tor]')!==false,'Employee master stays unchanged');
echo "PASS: workline validation, full population, stale previews, owner preservation and audit writes\n";
