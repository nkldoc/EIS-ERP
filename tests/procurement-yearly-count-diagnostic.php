<?php
// Read-only reconciliation of the two dashboard populations.
$_SERVER['SERVER_NAME'] = 'localhost';
ob_start();
require 'C:/xampp/htdocs/api-nmu/conf/config.php';
ob_end_clean();
$conn = @sqlsrv_connect(DB_SERVER, array('Database'=>'NMU_ERP', 'UID'=>DB_USER, 'PWD'=>DB_PASS, 'CharacterSet'=>'UTF-8', 'LoginTimeout'=>5));
if (!$conn) { fwrite(STDERR, "Database connection unavailable\n"); exit(1); }
$sql = ";WITH parsed AS (
 SELECT tor_id, i_yyyy, i_type_bg, c_code,
 TRY_CONVERT(INT,SUBSTRING(c_code,3,4)) AS doc_year,
 TRY_CONVERT(INT,SUBSTRING(c_code,7,2)) AS doc_month
 FROM dbo.sp_tor WHERE i_enabled=1
), scoped AS (
 SELECT *, CASE WHEN i_yyyy=2027 THEN 1 ELSE 0 END AS in_overview,
 CASE WHEN c_code LIKE 'PR%' AND i_type_bg=1 AND doc_month BETWEEN 1 AND 12
 AND (CASE WHEN doc_month>=10 THEN doc_year+1 ELSE doc_year END)=2570
 THEN 1 ELSE 0 END AS in_yearly FROM parsed
)
SELECT in_overview,in_yearly,i_type_bg,i_yyyy,
 CASE WHEN doc_month BETWEEN 1 AND 12 THEN CASE WHEN doc_month>=10 THEN doc_year+1 ELSE doc_year END END AS document_fiscal_year,
 COUNT(*) AS records
FROM scoped WHERE in_overview=1 OR in_yearly=1
GROUP BY in_overview,in_yearly,i_type_bg,i_yyyy,
 CASE WHEN doc_month BETWEEN 1 AND 12 THEN CASE WHEN doc_month>=10 THEN doc_year+1 ELSE doc_year END END
ORDER BY in_overview DESC,in_yearly DESC,i_type_bg,i_yyyy";
$stmt = @sqlsrv_query($conn, $sql, array(), array('QueryTimeout'=>20));
if (!$stmt) { fwrite(STDERR, "Diagnostic query failed\n"); exit(1); }
$rows = array();
while ($row=sqlsrv_fetch_array($stmt,SQLSRV_FETCH_ASSOC)) $rows[]=$row;
echo json_encode($rows, JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE), "\n";
