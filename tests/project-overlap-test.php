<?php
// Isolated SQL contract and save-path tests; no database connection.
define('DB_NMU_EIS', 'NMU_EIS..');
$workspace=($argv[2] ?? '')==='procure'?'procure':'supplies';
require __DIR__ . '/../public/'.$workspace.'/sp/tor/api/projectOverlap.php';
function checkProjectOverlap($value) { if (!$value) throw new Exception('Project overlap assertion failed'); }
checkProjectOverlap(projectOverlapCents('1,208,400.00')===120840000);
checkProjectOverlap(projectOverlapCents('1208400.0000')===120840000);
checkProjectOverlap(projectOverlapCents('199400.0100')===19940001);
checkProjectOverlap(projectOverlapCents('invalid')===null);
checkProjectOverlap(projectOverlapCents('-1.00')===-100);
class ProjectOverlapDb {
    public $calls = array();
    public $rows = array();
    public $rolledBack = false;
    public function QueryParam($sql,$params) {$this->calls[]=array($sql,$params);return true;}
    public function Fetch($stmt) {return array_shift($this->rows);}
    public function GetDataBySQL($sql,$params) {return 77;}
    public function RollBackTran() {$this->rolledBack=true;}
}
$db = new ProjectOverlapDb();
$_SESSION=array();
checkProjectOverlap(projectOverlapRows($db,77)===false && count($db->calls)===0);
$_SESSION=array('user_id'=>2,'dc_cost_id'=>38);
projectOverlapRows($db,77);
checkProjectOverlap($db->calls[0][1]===array(0,77,0,38));
$_SESSION['dc_center_user']=1;
projectOverlapRows($db,77);
checkProjectOverlap($db->calls[1][1]===array(0,77,1,38));
projectOverlapRows($db,77,88);
checkProjectOverlap($db->calls[2][1]===array(88,77,1,38));
$creditSql=$db->calls[2][0];
foreach (array('currentChild.parent_id=c.sp_tor_contract_id','currentChild.sp_tor_id=b.pr_id','b.i_sys='.($workspace==='procure'?3:1).' AND b.i_reserve=2','b.c_code_overlap=o.c_code_ref') as $guard) checkProjectOverlap(strpos($creditSql,$guard)!==false);
$source=file_get_contents(__DIR__.'/../public/'.$workspace.'/sp/tor/api/mnContractProject.php');
$start=strpos($source,'$projectOverlap = null;');
$end=strpos($source,'switch ($mode)', $start);
$mode='EDIT';
$_REQUEST=array('sp_tor_contract_pro_id'=>88,'i_booking_bg'=>2,'f_total_amt'=>'1,208,400.00','project_overlap_code'=>'69-102-03-1-1837');
$db->rows=array(array('id'=>9,'c_code_ref'=>'69-102-03-1-1837','available'=>'1208400.0000'));
if (($argv[1] ?? '') === 'invalid' || (($argv[1] ?? '') === 'insufficient' && $workspace !== 'procure')) {
    if (($argv[1] ?? '') === 'invalid') $_REQUEST['project_overlap_code']='OTHER-DEPARTMENT';
    else $_REQUEST['f_total_amt']='1,208,400.01';
    ob_start();
    register_shutdown_function(function() use ($db) {
        $result=json_decode(ob_get_clean(),true);
        checkProjectOverlap($result['success']===false && $db->rolledBack);
        foreach ($db->calls as $call) checkProjectOverlap(strpos($call[0],'UPDATE')===false);
        echo "PASS: invalid selection rolls back before writes\n";
    });
}
if ($workspace === 'procure' && ($argv[1] ?? '') === 'insufficient') $_REQUEST['f_total_amt']='999999999.00';
eval(substr($source,$start,$end-$start));
checkProjectOverlap($projectOverlap['id']===9);
$start=strpos($source,'if ($stmt && $stmt2 && $stmt3 && $projectOverlap)');
$end=strpos($source,"if (\$stmt && \$stmt2 && \$stmt3".($workspace==='procure'?') {':' && in_array'),$start+1);
$stmt=$stmt2=$stmt3=true;
eval(substr($source,$start,$end-$start));
$last=end($db->calls);
checkProjectOverlap($last[1]===($workspace==='procure' ? array('69-102-03-1-1837',9,null,null,88) : array('69-102-03-1-1837',9,88)));
$mode='ADD';$ret_id2=99;
eval(substr($source,$start,$end-$start));
$last=end($db->calls);
checkProjectOverlap($last[1]===($workspace==='procure' ? array('69-102-03-1-1837',9,null,null,99) : array('69-102-03-1-1837',9,99)));
echo "PASS: session/department scope, bound selection validation and ADD/EDIT persistence\n";
