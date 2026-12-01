<?php
// Read-only reconciliation of the two dashboard populations.
$_SERVER['SERVER_NAME'] = 'localhost';
ob_start();
require 'C:/xampp/htdocs/api-nmu/conf/config.php';
ob_end_clean();
$conn = @sqlsrv_connect(DB_SERVER, array('Database'=>'NMU_ERP', 'UID'=>DB_USER, 'PWD'=>DB_PASS, 'CharacterSet'=>'UTF-8', 'LoginTimeout'=>5));
if (!$conn) { fwrite(STDERR, "Database connection unavailable\n"); exit(1); }
require __DIR__ . '/../public/supplies/bi/api/ProcurementYearlyStatusFilter.php';
$expr = procurementYearlyStatusExpression('s');
$sql = "SELECT {$expr} AS assignment_status,COUNT(*) AS total FROM dbo.sp_tor s WHERE s.i_enabled=1 AND s.i_yyyy=2027 GROUP BY {$expr}";
$stmt = @sqlsrv_query($conn, $sql, array(), array('QueryTimeout'=>20));
if (!$stmt) { fwrite(STDERR, "Diagnostic query failed\n"); exit(1); }
$rows = array();
while ($row=sqlsrv_fetch_array($stmt,SQLSRV_FETCH_ASSOC)) $rows[]=$row;
echo json_encode($rows, JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE), "\n";
