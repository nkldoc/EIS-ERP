<?php
// Offline: execute both confirmation branches with SQL capture only.
class ContractOverlapDb {
    public $sql,$params;
    function QueryParam($sql,$params) {
        $this->sql=$sql;$this->params=$params;
        $executable=preg_replace('/--[^\r\n]*/','',$sql);
        if(substr_count($executable,'?')!==count($params)) throw new RuntimeException('Incorrect parameter count');
        return true;
    }
}
$workspace=($argv[1] ?? 'procure')==='supplies'?'supplies':'procure';
$source=file_get_contents(__DIR__.'/../public/'.$workspace.'/sp/tor/api/mnTorController.php');
$_SESSION=array('user_id'=>7,'dc_cost_id'=>8);$table='dbo.sp_tor';$keyName='tor_id';
foreach(array('UPDATE_OVERLAP','EDIT_UPDATE_OVERLAP') as $mode) {
 foreach(array(0,1,2) as $slot) {
    $db=new ContractOverlapDb();$arrParam=array();
    $data=array('id'=>2094,'sp_tor_contract_id'=>50,'i_year'=>2026,'i_is_overlap'=>$mode==='UPDATE_OVERLAP'?1:2,
        'i_type_bg'=>4,'confirm_overlap'=>2,'i_overlap'=>3);
    $_REQUEST=$slot?array('c_overlap_select'=>'DOC','i_yyyy_overlap_select'=>2026,'overlap_slot'=>$slot):array();
    $start=strpos($source,'    case "'.$mode.'":');$end=strpos($source,'    case ',$start+10);
    eval('switch ($mode) {'.substr($source,$start,$end-$start).'}');
    if($mode==='UPDATE_OVERLAP') {
        if($db->params[0]!==2026 || end($db->params)!==2094) throw new RuntimeException('Lost selected year or PR');
    } else {
        if($db->params[6]!==2094 || end($db->params)!==50) throw new RuntimeException('Incorrect PR/contract targets');
        $set=preg_split('/UPDATE (?:dbo\.)?sp_tor_contract/',$db->sql);
        if(count($set)!==2 || strpos($set[0],'c_overlap')!==false) throw new RuntimeException('Overlap document saved to PR instead of contract');
        if($slot && strpos($set[1],$slot===2?'c_overlap2 = ?':'c_overlap = ?')===false) throw new RuntimeException('Incorrect overlap slot');
    }
 }
}
echo "PASS: both confirmation modes bind correctly; selected year retained; overlap slots update contract only\n";
