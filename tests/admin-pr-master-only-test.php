<?php
// Offline: execute the actual ADD/EDIT branch; related IDs must cause no writes.
$source=file_get_contents(__DIR__.'/../public/procure/sp/adminupdatepr/php/mn_spWorkingAdvancedEdit.php');
$start=strpos($source,'    case "ADD":');$end=strpos($source,'    case "DELETE":',$start);
$branch=substr($source,$start,$end-$start);
class MasterOnlyDb {
    public $queries=array();
    function QueryParam($sql,$params) {$this->queries[]=array($sql,$params);return true;}
}
foreach(array('ADD','EDIT') as $mode) {
    $db=new MasterOnlyDb();$data=array();$arrValue=array();$addField=null;$addValue=null;$msg='';
    $info=array(1=>7,2=>8,3=>'2026-12-17 12:00:00');
    $_REQUEST=array('id'=>2094,'sp_emp_id'=>10,'dc_department_id'=>20,'c_name'=>'Edited PR',
        'sp_tor_dtl_id'=>30,'sp_tor_contract_id'=>40,'sp_mn_contract_hdr_id'=>50,'sp_emp_mn_id'=>60,
        'd_doc_date'=>'17-12-2569','d_start_date'=>'18-12-2569','d_due_date'=>'19-12-2569');
    eval('switch ($mode) {'.$branch.'}');
    if(count($db->queries)!==1 || !preg_match('/^UPDATE sp_tor SET /',$db->queries[0][0])) throw new RuntimeException('Related document was updated');
    if($db->queries[0][1]!==array(10,20,'Edited PR',7,8,'2026-12-17 12:00:00',2094)) throw new RuntimeException('Header values or audit changed');
    if(empty($re['success']) || $re['id']!==2094) throw new RuntimeException('Incorrect save result');
}
echo "PASS: PR Master ADD/EDIT update sp_tor only with audit stamps despite related IDs\n";
