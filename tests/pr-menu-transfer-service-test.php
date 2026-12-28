<?php
// Run: php -n tests/pr-menu-transfer-service-test.php (no database).
require __DIR__.'/../public/supplies/sp/adminupdatepr/php/PRMenuTransferService.php';
function menuCheck($condition,$message){if(!$condition)throw new RuntimeException($message);}
function menuReject($fn){try{$fn();}catch(InvalidArgumentException $e){return;}throw new RuntimeException('Invalid input accepted');}
foreach(array(-1,'1 OR 1=1','1.2',null) as $id)menuReject(function()use($id){prMenuTransferId($id);});
list($where,$params)=prMenuTransferWhere(array('department'=>'0','employee'=>'0','status'=>'0','q'=>'PR%_[test'));
menuCheck($params===array(0,0,0,'%PR[%][_][[]test%','%PR[%][_][[]test%'),'Zero/unassigned filters and literal wildcard search');
menuCheck(strpos($where,'i_pr_year')===false,'Search must cover every year');
menuCheck(strpos(prMenuTransferSelect(true),'UPDLOCK,HOLDLOCK')!==false,'Save must lock selected PRs');
$row=array('id'=>41,'c_code'=>'PR41','c_name'=>'Test','i_pr_year'=>2027,'i_enabled'=>1,'i_is_notor'=>0,'dc_department_id'=>1,'sp_emp_id'=>0,'tor_status_id'=>24,'updated_at'=>'2026-12-09 10:28:46.777');
$preview=prMenuTransferPreview(array($row));
foreach(array('tor_status_id','dc_department_id','sp_emp_id','updated_at','i_enabled','c_code') as $field){
    $changed=$row;$changed[$field]='changed';
    menuReject(function()use($changed,$preview){prMenuTransferValidateRows(array($changed),array(41),$preview);});
}
menuReject(function()use($preview){prMenuTransferValidateRows(array(),array(41),$preview);});
$input=array('selection'=>'custom','ids'=>'[41,41]','token'=>$preview['token']);
menuCheck(prMenuTransferSelection($input,$preview)===array(41),'Deduplicate custom PR selection');
$input['selection']='all';$input['ids']='[999]';
menuCheck(prMenuTransferSelection($input,$preview)===array(41),'ALL must use server snapshot rather than submitted IDs');
menuReject(function(){prMenuTransferPreview(array_fill(0,2001,array('id'=>1)));});
$calls=array();$row['tor_status_id']=26;
$result=prMenuTransferSave(function($sql,$params)use(&$calls){$calls[]=array($sql,$params);},array($row),26,true,1,38,'Reset workline','batch');
menuCheck($result['changed']===1 && count($calls)===3,'Clear workline even when target status is unchanged');
menuCheck($calls[1][1][3]==='tor_status_id' && $calls[2][1][3]==='dc_department_id' && $calls[2][1][5]===null,'Audit status and cleared workline');
menuCheck(strpos($calls[0][0],'sp_emp_id=')===false,'Never change ownership');
echo "PASS: menu transfer validation, all-year literal search, stale state, ALL scope, same-status workline reset and audit\n";
