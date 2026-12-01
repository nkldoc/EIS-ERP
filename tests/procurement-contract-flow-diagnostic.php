<?php
// Read-only reconciliation of the two dashboard populations.
$_SERVER['SERVER_NAME'] = 'localhost';
ob_start();
require 'C:/xampp/htdocs/api-nmu/conf/config.php';
ob_end_clean();
$conn = @sqlsrv_connect(DB_SERVER, array('Database'=>'NMU_ERP', 'UID'=>DB_USER, 'PWD'=>DB_PASS, 'CharacterSet'=>'UTF-8', 'LoginTimeout'=>5));
if (!$conn) { fwrite(STDERR, "Database connection unavailable\n"); exit(1); }
$sql = "SELECT s.tor_id,s.c_code AS pr_code,s.i_type_bg,bg.c_name AS pr_type,s.parent_id AS parent_pr_id,s.c_name,c.sp_tor_contract_id,c.c_code AS contract_code,c.parent_id AS parent_contract_id,c.i_enabled,c.i_contract_status,
 (SELECT COUNT(*) FROM dbo.sp_tor_hdr_period p WHERE p.sp_tor_contract_id=c.sp_tor_contract_id) periods,
 (SELECT COUNT(*) FROM dbo.sp_tor_contract child JOIN dbo.sp_tor_hdr_period p ON p.sp_tor_contract_id=child.sp_tor_contract_id WHERE child.parent_id=c.sp_tor_contract_id AND child.i_enabled=1) child_periods
 FROM dbo.sp_tor s LEFT JOIN dbo.sp_type_bg bg ON bg.sp_type_bg_id=s.i_type_bg LEFT JOIN dbo.sp_tor_contract c ON c.sp_tor_id=s.tor_id
 WHERE s.tor_id IN(5807,5625,5440,5439,5436,5422,5421,5420,5419,5418) ORDER BY s.tor_id DESC";
$stmt = @sqlsrv_query($conn, $sql, array(), array('QueryTimeout'=>20));
if (!$stmt) { fwrite(STDERR, "Diagnostic query failed\n"); exit(1); }
$rows = array();
while ($row=sqlsrv_fetch_array($stmt,SQLSRV_FETCH_ASSOC)) $rows[]=$row;
echo json_encode($rows, JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE), "\n";
