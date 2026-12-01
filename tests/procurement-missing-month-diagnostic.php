<?php
// Read-only reconciliation of the two dashboard populations.
$_SERVER['SERVER_NAME'] = 'localhost';
ob_start();
require 'C:/xampp/htdocs/api-nmu/conf/config.php';
ob_end_clean();
$conn = @sqlsrv_connect(DB_SERVER, array('Database'=>'NMU_ERP', 'UID'=>DB_USER, 'PWD'=>DB_PASS, 'CharacterSet'=>'UTF-8', 'LoginTimeout'=>5));
if (!$conn) { fwrite(STDERR, "Database connection unavailable\n"); exit(1); }
$sql = "WITH pr AS(SELECT s.tor_id,s.i_yyyy,s.i_type_bg,s.c_code,CASE WHEN s.c_code LIKE 'PR%' AND TRY_CONVERT(INT,SUBSTRING(s.c_code,7,2)) BETWEEN 1 AND 12 THEN TRY_CONVERT(INT,SUBSTRING(s.c_code,7,2)) ELSE MONTH(s.d_tor_date) END doc_month FROM dbo.sp_tor s WHERE s.i_enabled=1), classified AS(SELECT *,CASE WHEN NULLIF(LTRIM(RTRIM(c_code)),'') IS NULL THEN 1 ELSE 0 END missing_pr,CASE WHEN EXISTS(SELECT 1 FROM dbo.sp_tor_contract c WHERE c.sp_tor_id=pr.tor_id AND c.i_enabled=1) THEN 1 ELSE 0 END has_contract FROM pr) SELECT i_yyyy,i_type_bg,missing_pr,has_contract,COUNT(*) total FROM classified WHERE doc_month IS NULL AND TRY_CONVERT(INT,i_yyyy)>=2023 GROUP BY i_yyyy,i_type_bg,missing_pr,has_contract ORDER BY i_yyyy";
$stmt = @sqlsrv_query($conn, $sql, array(), array('QueryTimeout'=>20));
if (!$stmt) { fwrite(STDERR, "Diagnostic query failed\n"); exit(1); }
$rows = array();
while ($row=sqlsrv_fetch_array($stmt,SQLSRV_FETCH_ASSOC)) $rows[]=$row;
echo json_encode($rows, JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE), "\n";
