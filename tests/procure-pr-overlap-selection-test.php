<?php
// Standalone, no SQL Server connection: php -n tests/procure-pr-overlap-selection-test.php
const DB_NMU_EIS = 'NMU_EIS.dbo.';
require __DIR__.'/../public/procure/sp/tor/api/prOverlapSelection.php';
function verifyPrOverlap($ok) { if (!$ok) throw new RuntimeException('Assertion failed'); }
function rejectPrOverlap($row, $owner, $admin=false) {
    try { prOverlapValidate($row,$owner,$admin); } catch (DomainException $e) { return; }
    throw new RuntimeException('Invalid selection accepted');
}
list($sql,$params)=prOverlapQuery(array('user_id'=>20,'dc_cost_id'=>38),15);
verifyPrOverlap($params===array(38,15));
verifyPrOverlap(strpos($sql,'a.dc_cost_id = ?')!==false);
verifyPrOverlap(strpos($sql,'r.i_reserve=2')!==false && strpos($sql,'po_return')!==false);
foreach(array(array('user_id'=>'1'),array('user_id'=>20,'dc_center_user'=>'1')) as $admin) {
    list($sql,$params)=prOverlapQuery($admin,15);
    verifyPrOverlap($params===array(15));
    verifyPrOverlap(strpos($sql,'a.dc_cost_id = ?')===false);
}
list($sql,$params)=prOverlapQuery(array('user_id'=>20,'i_level'=>1,'dc_cost_id'=>38));verifyPrOverlap($params===array(38));
list($sql,$params)=prOverlapQuery(array());verifyPrOverlap($params===array(0));
$row=array('dc_cost_id'=>38,'f_remain'=>100.25);
verifyPrOverlap(prOverlapValidate($row,38)===$row);
rejectPrOverlap($row,40);rejectPrOverlap(null,38);
verifyPrOverlap(prOverlapValidate($row,40,true)===$row);
foreach(array(0,-1) as $balance) { $row['f_remain']=$balance;rejectPrOverlap($row,38);rejectPrOverlap($row,40,true); }
unset($row['f_remain']);rejectPrOverlap($row,38);
$legacySession=array('user_id'=>61629,'dc_center_user'=>61587,'dc_cost_id'=>135);
list($sql,$params)=prOverlapQuery($legacySession,15);
verifyPrOverlap($params===array(135,80,15));
verifyPrOverlap(strpos($sql,'a.dc_cost_id IN (?, ?)')!==false);
$legacyRow=array('dc_cost_id'=>80,'f_remain'=>100);
verifyPrOverlap(prOverlapValidate($legacyRow,135,false,$legacySession)===$legacyRow);
foreach(array(array('user_id'=>20,'dc_cost_id'=>135),array('user_id'=>61629,'dc_center_user'=>61587,'dc_cost_id'=>38),array('user_id'=>61587,'dc_center_user'=>61388,'dc_cost_id'=>47)) as $other) {
    list($sql,$params)=prOverlapQuery($other);
    verifyPrOverlap($params===array($other['dc_cost_id']));
    try { prOverlapValidate($legacyRow,135,false,$other); throw new RuntimeException('Unauthorized legacy cost'); }
    catch (DomainException $e) {}
}
try { prOverlapValidate($legacyRow,38,false,$legacySession); throw new RuntimeException('Wrong owner accepted'); }
catch (DomainException $e) {}
$legacyRow['f_remain']=0;
try { prOverlapValidate($legacyRow,135,false,$legacySession); throw new RuntimeException('Empty balance accepted'); }
catch (DomainException $e) {}
echo "PASS: unit scope, admin visibility, document ownership, positive/zero/negative balances and missing selection\n";

// Own-reservation availability is opt-in for LIST; booking keeps the real balance.
if (!defined('I_SYS')) define('I_SYS', 3);
list($sql,$params)=prOverlapQuery(array('user_id'=>20,'dc_cost_id'=>108),0,2094);
verifyPrOverlap($params===array(2094,3,0,108,108));
verifyPrOverlap(strpos($sql,'AND NOT (ISNULL(p.pr_id,0)=? AND ISNULL(p.i_sys,0)=? AND EXISTS')!==false);
verifyPrOverlap(strpos($sql,'ownPr.dc_cost2_id=?')!==false);
verifyPrOverlap(strpos($sql,'nextStep.i_reserve IN (2,3)')!==false);
verifyPrOverlap(strpos($sql,'p.i_year=a.i_year')!==false);
list($sql,$params)=prOverlapQuery(array('user_id'=>1),15,2094);
verifyPrOverlap($params===array(2094,3,1,0,15));
list($sql,$params)=prOverlapQuery(array('user_id'=>20,'dc_cost_id'=>108));
verifyPrOverlap($params===array(108));
verifyPrOverlap(strpos($sql,'ownPr')===false);
echo "PASS: selector credits only its scoped PR-stage reservation; reserve calls retain actual balance\n";

$constructionSession=array('user_id'=>60499,'dc_cost_id'=>97);
$constructionRow=array('id'=>10168,'dc_cost_id'=>81,'c_code_ref'=>'65-30102-03-1-0013','f_remain'=>30600000);
list($sql,$params)=prOverlapQuery($constructionSession,10168);
verifyPrOverlap($params===array(97,81,'65-30102-03-1-0013',10168));
verifyPrOverlap(strpos($sql,'AND (a.dc_cost_id = ? OR (a.dc_cost_id = ? AND a.c_code_ref = ?))')!==false);
verifyPrOverlap(strpos($sql,'a.d_end_date >= CONVERT(date, GETDATE())')!==false);
verifyPrOverlap(prOverlapValidate($constructionRow,97,false,$constructionSession)===$constructionRow);
verifyPrOverlap(prOverlapValidate($constructionRow,97,false,array('user_id'=>20,'dc_cost_id'=>97))===$constructionRow);
foreach(array(
    array(array_replace($constructionRow,array('c_code_ref'=>'OTHER')),97,$constructionSession),
    array(array_replace($constructionRow,array('dc_cost_id'=>80)),97,$constructionSession),
    array(array_replace($constructionRow,array('f_remain'=>0)),97,$constructionSession),
    array($constructionRow,38,$constructionSession),
    array($constructionRow,97,array('user_id'=>60499,'dc_cost_id'=>38))
) as $case) {
    try {prOverlapValidate($case[0],$case[1],false,$case[2]);throw new RuntimeException('Unscoped construction document accepted');}
    catch(DomainException $e) {}
}
list($sql,$params)=prOverlapQuery(array('user_id'=>60499,'dc_cost_id'=>38),10168);
verifyPrOverlap($params===array(38,10168));
echo "PASS: construction unit sees only the authorized former-unit document; source owner, PR owner, balance and other units remain enforced\n";
