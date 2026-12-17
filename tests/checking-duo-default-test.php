<?php
// Offline: php -n tests/checking-duo-default-test.php
// Optional read-only SQL fixtures: php tests/checking-duo-default-test.php --db
$expressions=array();
foreach(array('supplies','procure') as $workspace) {
 $source=file_get_contents(__DIR__.'/../public/'.$workspace.'/sp/tor/api/mnCheckingController.php');
 $start=strpos($source,',CASE WHEN c.i_parent=1',strpos($source,'case "LIST_PERIOD_SUB_HDR":'));
 $end=strpos($source,'END AS i_doc_duo_default',$start)+strlen('END AS i_doc_duo_default');
 $expressions[]=substr($source,$start+1,$end-$start-1);
 $start=strpos($source,'"i_doc_duo" =>',strpos($source,'case "LIST_PERIOD_SUB_HDR":'));
 $end=strpos($source,': intval($row[\'i_doc_duo\']),',$start)+strlen(': intval($row[\'i_doc_duo\']),');
 $value=substr($source,$start,$end-$start);
 foreach(array(array('',0,1,1),array('',0,0,0),array('',1,0,1),array('AP123',0,1,0),array('AP123',1,0,1)) as $case) {
  $row=array('c_checking_code'=>$case[0],'i_doc_duo'=>$case[1],'i_doc_duo_default'=>$case[2]);
  $result=eval('return array('.$value.');');
  if($result['i_doc_duo']!==$case[3])throw new RuntimeException('Incorrect default or saved choice');
 }
}
if($expressions[0]!==$expressions[1])throw new RuntimeException('Workspace rules differ');
echo "PASS: same default in both workspaces; issued documents preserve saved checkbox choices\n";
if(($argv[1] ?? '')!=='--db')exit;
if(!function_exists('sqlsrv_connect') || !is_file('C:/xampp/htdocs/api-nmu/conf/config.php'))exit("SKIP: SQL Server configuration unavailable\n");
error_reporting(E_ERROR);$_SERVER['SERVER_NAME']='localhost';ob_start();require 'C:/xampp/htdocs/api-nmu/conf/config.php';ob_end_clean();
$conn=@sqlsrv_connect(DB_SERVER,array('Database'=>'EIS_PROCURE','UID'=>DB_USER,'PWD'=>DB_PASS,'CharacterSet'=>'UTF-8','LoginTimeout'=>5));
if(!$conn)exit("SKIP: database unavailable\n");
$expression=str_replace(array('dbo.sp_tor_contract','dbo.sp_tor_hdr_period'),array('contracts','periods'),$expressions[0]);
$sql="WITH contracts AS (SELECT * FROM (VALUES
 (10,1,100,1),(11,1,100,1),(12,1,200,1),(13,0,300,1),
 (14,1,400,1),(15,1,400,2),(16,1,500,1),(17,1,500,1),
 (18,1,600,1),(19,1,600,1),(20,1,700,1),(21,1,700,1)
 ) x(sp_tor_contract_id,i_parent,parent_id,i_enabled)),
 periods AS (SELECT * FROM (VALUES
 (10,29,29,1),(11,30,30,1),(12,29,29,1),(13,29,29,1),
 (14,29,29,1),(15,30,30,1),(16,29,29,1),(17,29,29,1),
 (18,29,29,1),(19,30,29,1),(20,29,29,1),(21,30,30,2)
 ) x(sp_tor_contract_id,i_period,i_period_contract,i_enabled))
 SELECT c.sp_tor_contract_id, $expression FROM contracts c
 INNER JOIN periods f ON f.sp_tor_contract_id=c.sp_tor_contract_id
 WHERE c.i_enabled=1 AND f.i_enabled=1 ORDER BY c.sp_tor_contract_id";
$stmt=sqlsrv_query($conn,$sql);if(!$stmt)throw new RuntimeException('SQL fixture failed');
$expected=array(10=>1,11=>1,12=>0,13=>0,14=>0,16=>0,17=>0,18=>1,19=>1,20=>0);$count=0;
while($row=sqlsrv_fetch_array($stmt,SQLSRV_FETCH_ASSOC)) {
 if((int)$row['i_doc_duo_default']!==$expected[(int)$row['sp_tor_contract_id']])throw new RuntimeException('Incorrect parent/period grouping');$count++;
}
if($count!==count($expected))throw new RuntimeException('Missing fixtures');
echo "PASS: real SQL read-only fixtures: shared parents, different/identical period numbers, normal contracts and disabled rows\n";
