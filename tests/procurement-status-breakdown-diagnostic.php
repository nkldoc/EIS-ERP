<?php
// Read-only reconciliation of the two dashboard populations.
$_SERVER['SERVER_NAME'] = 'localhost';
ob_start();
require 'C:/xampp/htdocs/api-nmu/conf/config.php';
ob_end_clean();
$conn = @sqlsrv_connect(DB_SERVER, array('Database'=>'NMU_ERP', 'UID'=>DB_USER, 'PWD'=>DB_PASS, 'CharacterSet'=>'UTF-8', 'LoginTimeout'=>5));
if (!$conn) { fwrite(STDERR, "Database connection unavailable\n"); exit(1); }
$sql = "WITH status_rows AS(SELECT CASE
                WHEN s.i_type_bg = 10 AND NULLIF(LTRIM(RTRIM(s.c_code)), '') IS NULL
                    AND ISNULL(flow.period_total, 0) = 0 THEN N'ขอออกเลขสัญญาก่อน (ยังไม่มี PR)'
                WHEN ev.event_title IS NOT NULL THEN ev.event_title
                WHEN s.i_enabled = 2 THEN N'ยกเลิก'
                WHEN con.sp_tor_contract_id IS NOT NULL AND ISNULL(flow.period_total, 0) = 0 THEN N'จัดทำสัญญา (ยังไม่จัดทำงวด)'
                WHEN con.sp_tor_contract_id IS NOT NULL THEN N'บริหารสัญญา'
                WHEN s.tor_status_id IN (1,11,12,14,15,16,17,18,19,20,22,23,28,29,30,31) THEN N'อยู่ระหว่างดำเนินการ'
                ELSE N'รอดำเนินการ'
            END AS report_status FROM dbo.sp_tor s OUTER APPLY(SELECT TOP 1 c.sp_tor_contract_id FROM dbo.sp_tor_contract c WHERE c.sp_tor_id=s.tor_id AND c.i_enabled=1 ORDER BY c.sp_tor_contract_id DESC)con OUTER APPLY(SELECT TOP 1 e.event_title FROM dbo.sp_tor_event e WHERE e.sp_tor_id=s.tor_id AND e.i_enabled=1 ORDER BY e.d_create DESC,e.sp_tor_event_id DESC)ev OUTER APPLY(SELECT COUNT(*) period_total FROM dbo.sp_tor_contract c JOIN dbo.sp_tor_hdr_period p ON p.sp_tor_contract_id=c.sp_tor_contract_id WHERE c.sp_tor_id=s.tor_id AND c.i_enabled=1)flow WHERE s.i_enabled=1 AND s.i_yyyy=2027 AND flow.period_total=0)SELECT report_status,COUNT(*) total FROM status_rows GROUP BY report_status";
$stmt = @sqlsrv_query($conn, $sql, array(), array('QueryTimeout'=>20));
if (!$stmt) { fwrite(STDERR, "Diagnostic query failed\n"); exit(1); }
$rows = array();
while ($row=sqlsrv_fetch_array($stmt,SQLSRV_FETCH_ASSOC)) $rows[]=$row;
echo json_encode($rows, JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE), "\n";
