<?php
// Read-only execution of the actual API in its full and deferred response modes.
ob_start();
$_SERVER['SERVER_NAME']='localhost';
ob_start();require 'C:/xampp/htdocs/api-nmu/conf/config.php';ob_end_clean();
$connection=sqlsrv_connect(DB_SERVER,array('Database'=>'NMU_ERP','UID'=>DB_USER,'PWD'=>DB_PASS,'CharacterSet'=>'UTF-8','LoginTimeout'=>5));
if (!$connection) throw new RuntimeException('Database unavailable');
class DatabaseServer {
    public $conn;
    function __construct(){global $connection;$this->conn=$connection;}
    function QueryParam($sql,$params){$stmt=sqlsrv_query($this->conn,$sql,$params,array('QueryTimeout'=>90));if(!$stmt)throw new RuntimeException(json_encode(sqlsrv_errors()));return $stmt;}
    function Fetch($stmt){return sqlsrv_fetch_array($stmt,SQLSRV_FETCH_ASSOC);}
}
$api=realpath(__DIR__.'/../public/supplies/bi/api/List_ProcurementProgress.php');
$source=file_get_contents($api);
$source=preg_replace('/^include\(.*\);\R/m','',$source);
$source=str_replace('__DIR__',var_export(dirname($api),true),$source);
$responses=array();
foreach(array('full','overview','contract') as $mode){
    $_SESSION=array('user_id'=>1);$_REQUEST=array('view'=>$mode,'year_from'=>2570,'year_to'=>2570);
    $start=microtime(true);ob_start();eval(substr($source,5));$json=ob_get_clean();
    $response=json_decode($json,true);
    if (!$response || empty($response['success'])) throw new RuntimeException('Invalid '.$mode.' response');
    $responses[$mode]=$response['data'];
    echo json_encode(array('view'=>$mode,'seconds'=>round(microtime(true)-$start,3),'bytes'=>strlen($json),'pr'=>count($response['data']))),"\n";
}
$full=array();foreach($responses['full'] as $row)$full[$row['tor_id']]=$row;
foreach($responses['overview'] as $row){
    $id=$row['tor_id'];
    foreach($row as $key=>$value)if($key!=='period_contracts' && $value!=$full[$id][$key])throw new RuntimeException('Overview changed '.$key.' for '.$id);
    if(isset($row['financial_contracts']) || $row['period_contracts'])throw new RuntimeException('Overview eagerly loaded contracts');
}
foreach($responses['contract'] as $row)foreach(array('period_contracts','financial_contracts') as $key){
    if($row[$key]!=$full[$row['tor_id']][$key])throw new RuntimeException('Deferred '.$key.' differs');
}
if(count($full)!==count($responses['overview']) || count($full)!==count($responses['contract']))throw new RuntimeException('Populations differ');
echo "PASS: full and deferred API modes preserve all base, contract and financial values\n";
ob_end_flush();
