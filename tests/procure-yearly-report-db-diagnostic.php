<?php
// Read-only reconciliation of the two dashboard populations.
$_SERVER['SERVER_NAME'] = 'localhost';
ob_start();
require 'C:/xampp/htdocs/api-nmu/conf/config.php';
ob_end_clean();
$conn = @sqlsrv_connect(DB_SERVER, array('Database'=>'EIS_PROCURE', 'UID'=>DB_USER, 'PWD'=>DB_PASS, 'CharacterSet'=>'UTF-8', 'LoginTimeout'=>5));
if (!$conn) { fwrite(STDERR, "Database connection unavailable\n"); exit(1); }
// Read-only verification against EIS_PROCURE using the actual report SQL.
$source=file_get_contents(__DIR__.'/../public/procure/bi/api/Rep_DetailByTypeV7.php');
$start=strpos($source,'    $sqlMain = "',strpos($source,'function List_Detail()'));
$end=strpos($source,'    $stmt =',$start);
eval(substr($source,$start,$end-$start));
$checks=array();
foreach(array(array(2026,10),array(2026,11),array(2027,1)) as $period){
 $stmt=sqlsrv_query($conn,$sqlMain,$period,array('QueryTimeout'=>15));
 if(!$stmt){echo "Detail SQL failed\n";exit(1);}
 $count=0;while(sqlsrv_fetch_array($stmt,SQLSRV_FETCH_ASSOC))$count++;
 $expected=sqlsrv_query($conn,'SELECT COUNT(*) total FROM dbo.sp_tor WHERE i_enabled=1 AND i_type_bg=1 AND YEAR(d_create)=? AND MONTH(d_create)=?',$period);
 $row=sqlsrv_fetch_array($expected,SQLSRV_FETCH_ASSOC);
 if($count!==intval($row['total']))throw new RuntimeException('Detail count mismatch');
 $checks[]=array('year'=>$period[0],'month'=>$period[1],'count'=>$count);
}
echo json_encode($checks,JSON_PRETTY_PRINT),"\n";
