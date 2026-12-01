<?php
// Read-only reconciliation of the two dashboard populations.
$_SERVER['SERVER_NAME'] = 'localhost';
ob_start();
require 'C:/xampp/htdocs/api-nmu/conf/config.php';
ob_end_clean();
$conn = @sqlsrv_connect(DB_SERVER, array('Database'=>'NMU_ERP', 'UID'=>DB_USER, 'PWD'=>DB_PASS, 'CharacterSet'=>'UTF-8', 'LoginTimeout'=>5));
if (!$conn) { fwrite(STDERR, "Database connection unavailable\n"); exit(1); }
$sql = "SELECT s.tor_id,s.c_code,s.c_name,s.i_product_type,s.i_purchase,s.i_type_contract,s.i_type_bg,w.c_name AS work_type_name,CASE WHEN s.i_purchase = 3 THEN N'เช่า'
                 WHEN s.i_product_type = 2 THEN N'ครุภัณฑ์'
                 WHEN s.i_product_type IN (1,3) THEN N'วัสดุ'
                 WHEN s.i_purchase = 2 THEN N'จ้างไม่ได้ของ'
                 ELSE N'ไม่ระบุ' END AS report_procurement_type,c.c_code AS contract_code,c.sp_tor_contract_id FROM dbo.sp_tor s LEFT JOIN dbo.sp_tor_i_work_type w ON w.i_work_type_id=s.i_product_type LEFT JOIN dbo.sp_tor_contract c ON c.sp_tor_id=s.tor_id AND c.i_enabled=1 WHERE s.c_code='PR25691000291'";
$stmt = @sqlsrv_query($conn, $sql, array(), array('QueryTimeout'=>20));
if (!$stmt) { fwrite(STDERR, "Diagnostic query failed\n"); exit(1); }
$rows = array();
while ($row=sqlsrv_fetch_array($stmt,SQLSRV_FETCH_ASSOC)) $rows[]=$row;
echo json_encode($rows, JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE), "\n";
