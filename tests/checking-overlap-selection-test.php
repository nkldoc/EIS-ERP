<?php
// Standalone: php -n tests/checking-overlap-selection-test.php (no database).
require __DIR__.'/../public/supplies/sp/tor/api/checkingOverlapSelection.php';
class OverlapSelectionDb {
    public $column=1;
    public $row=array('use_contract_overlap2'=>null,'c_overlap'=>'FIRST','i_yyyy_overlap'=>2024,
        'first_code'=>'FIRST','first_year'=>2024,'c_overlap2'=>'SECOND','i_yyyy_overlap2'=>2568,'bg_reserve_overlap_id'=>null);
    public $reservation=null;
    function GetDataBySQL($sql,$params) {
        if (strpos($sql,'COL_LENGTH')!==false) return $this->column;
        if (strpos($sql,'bg_reserve_overlap WITH')!==false) return $this->reservation;
        if ($params!==array(12)||strpos($sql,'UPDLOCK,HOLDLOCK')===false) throw new RuntimeException('Missing inspection scope/lock');
        return $this->row;
    }
}
function overlapAssert($condition,$label) { if (!$condition) throw new RuntimeException($label); }
function overlapReject($fn,$label) { try {$fn();} catch (DomainException $e) {return;} catch (InvalidArgumentException $e) {return;} throw new RuntimeException($label); }
$db=new OverlapSelectionDb();
overlapAssert(checkingOverlap2SaveSql($db,array(),12)===array('',array()),'Legacy clients preserve stored selection');
list($sql,$params)=checkingOverlap2SaveSql($db,array('use_contract_overlap2'=>1),12);
overlapAssert(strpos($sql,'use_contract_overlap2=?')!==false && $params===array(1,'SECOND',2025,12),'Second document and AD year saved together');
$db->row['use_contract_overlap2']=1;$db->row['c_overlap']='SECOND';
list($sql,$params)=checkingOverlap2SaveSql($db,array('use_contract_overlap2'=>0),12);
overlapAssert($params===array(0,'FIRST',2024,12),'Unchecking restores first document/year');
$db->row['use_contract_overlap2']=null;
overlapAssert(checkingUsesSecondOverlap($db->row,array('c_overlap'=>'FIRST','c_overlap2'=>'SECOND')),'Infer old second-document inspections');
$db->row['use_contract_overlap2']=0;
overlapAssert(!checkingUsesSecondOverlap($db->row,array('c_overlap'=>'FIRST','c_overlap2'=>'SECOND')),'Explicit zero takes precedence');
$db->column=0;
overlapReject(function()use($db){checkingOverlap2SaveSql($db,array('use_contract_overlap2'=>1),12);},'Missing migration must be reported');
$db->column=1;$db->row['c_overlap2']='';
overlapReject(function()use($db){checkingOverlap2SaveSql($db,array('use_contract_overlap2'=>1),12);},'Missing second document rejected');
$db->row['c_overlap2']='SECOND';$db->row['bg_reserve_overlap_id']=20;
$db->reservation=array('c_code_overlap'=>'FIRST','i_year'=>2024);
overlapReject(function()use($db){checkingOverlap2SaveSql($db,array('use_contract_overlap2'=>1),12);},'Conflicting reservation rejected');
$db->reservation=array('c_code_overlap'=>'SECOND','i_year'=>2025);
overlapAssert(checkingOverlap2SaveSql($db,array('use_contract_overlap2'=>1),12)[1]===array(1,'SECOND',2025,12),'Existing matching reservation allowed');
overlapAssert(checkingNormalizeOverlap2(true)==='1','Boolean true accepted');
overlapAssert(checkingNormalizeOverlap2('on')==='1','HTML checkbox on accepted');
overlapAssert(checkingNormalizeOverlap2('false')==='0','Boolean text false accepted');
overlapAssert(checkingNormalizeOverlap2('')==='0','Empty unchecked value accepted');
overlapReject(function(){checkingNormalizeOverlap2(array(1));},'Array rejected');
overlapReject(function()use($db){checkingOverlap2SaveSql($db,array('use_contract_overlap2'=>'wrong'),12);},'Invalid checkbox rejected');
echo "PASS: save/reset selection, contract code/year, legacy inference, missing migration, invalid document, reservation consistency\n";
