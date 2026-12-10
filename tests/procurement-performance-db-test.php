<?php
// SELECT-only comparison against the previous production SQL, including every field.
$_SERVER['SERVER_NAME']='localhost';
ob_start();require 'C:/xampp/htdocs/api-nmu/conf/config.php';ob_end_clean();
require __DIR__.'/../public/supplies/bi/api/ProcurementReportScope.php';
$conn=sqlsrv_connect(DB_SERVER,array('Database'=>'NMU_ERP','UID'=>DB_USER,'PWD'=>DB_PASS,'CharacterSet'=>'UTF-8','LoginTimeout'=>5));
if (!$conn) throw new RuntimeException('DB unavailable');
$year=isset($argv[1])?(int)$argv[1]:2570;
$where=' WHERE '.procurementReportScope('s').' AND ('.procurementReportYear('s').')=?';
$periodKey=procurementReportPeriodKey('p');
$before=str_replace(array('{$where}','{$periodKey}'),array($where,$periodKey),file_get_contents(__DIR__.'/fixtures/procurement-progress-before-optimization.sql'));
$source=file_get_contents(__DIR__.'/../public/supplies/bi/api/List_ProcurementProgress.php');
if (!preg_match('/\$sql = (".*?");/s',$source,$m)) throw new RuntimeException('SQL not found');
$after=eval('return '.$m[1].';');
$results=array();$times=array();
foreach (array('before'=>$before,'after'=>$after) as $name=>$sql) {
    $started=microtime(true);$stmt=sqlsrv_query($conn,$sql,array($year),array('QueryTimeout'=>120));
    if (!$stmt) throw new RuntimeException(json_encode(sqlsrv_errors()));
    $rows=array();while($row=sqlsrv_fetch_array($stmt,SQLSRV_FETCH_ASSOC)){$rows[(int)$row['tor_id']]=$row;}
    ksort($rows);$results[$name]=$rows;$times[$name]=round(microtime(true)-$started,3);
    echo json_encode(array('stage'=>$name,'seconds'=>$times[$name],'pr'=>count($rows))),"\n";
}
if (array_keys($results['before'])!==array_keys($results['after'])) throw new RuntimeException('PR population differs');
foreach ($results['before'] as $id=>$row) foreach ($row as $field=>$value) {
    $new=$results['after'][$id][$field];
    if ($value!=$new || ($value===null)!==($new===null)) throw new RuntimeException('PR '.$id.' field '.$field.' differs: '.json_encode(array($value,$new)));
}
echo 'PASS: all PR IDs and all fields match; speedup '.round($times['before']/max(.001,$times['after']),1)."x\n";
