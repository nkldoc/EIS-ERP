<?php
$_SERVER['SERVER_NAME']='localhost';
ob_start(); require 'C:/xampp/htdocs/api-nmu/conf/config.php'; ob_end_clean();
require __DIR__.'/../public/supplies/bi/api/ProcurementReportScope.php';
$conn=@sqlsrv_connect(DB_SERVER,array('Database'=>'NMU_ERP','UID'=>DB_USER,'PWD'=>DB_PASS,'CharacterSet'=>'UTF-8','LoginTimeout'=>5));
if (!$conn) { echo "SKIP: Database unavailable\n"; exit(2); }
$source=file_get_contents(__DIR__.'/../public/supplies/sp/repKPI.php');
if (!preg_match('/\$sql=("SELECT .*?");/s',$source,$m)) throw new RuntimeException('SQL not found');
$where=procurementReportScope('s').' AND ('.procurementReportYear('s').')=?';
$sql=eval('return '.$m[1].';');
foreach(array(2569,2570) as $year) {
    $stmt=sqlsrv_query($conn,$sql,array($year),array('QueryTimeout'=>60));
    if (!$stmt) throw new RuntimeException(json_encode(sqlsrv_errors()));
    $ids=array(); while($row=sqlsrv_fetch_array($stmt,SQLSRV_FETCH_ASSOC)) $ids[]=$row['tor_id'];
    $count=sqlsrv_query($conn,'SELECT COUNT(*) AS n FROM dbo.sp_tor s WHERE '.$where,array($year));
    if (!$count) throw new RuntimeException('Count failed');
    $n=sqlsrv_fetch_array($count,SQLSRV_FETCH_ASSOC)['n'];
    if (count($ids)!==$n || count(array_unique($ids))!==count($ids)) throw new RuntimeException('PR population mismatch');
    echo "$year: HTML population = Dashboard scope ($n PR), no duplicate PR\n";
}
