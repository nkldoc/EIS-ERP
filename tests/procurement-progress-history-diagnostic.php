<?php
// Read-only reconciliation of the two dashboard populations.
$_SERVER['SERVER_NAME'] = 'localhost';
ob_start();
require 'C:/xampp/htdocs/api-nmu/conf/config.php';
ob_end_clean();
$conn = @sqlsrv_connect(DB_SERVER, array('Database'=>'NMU_ERP', 'UID'=>DB_USER, 'PWD'=>DB_PASS, 'CharacterSet'=>'UTF-8', 'LoginTimeout'=>5));
if (!$conn) { fwrite(STDERR, "Database connection unavailable\n"); exit(1); }
$idStmt=sqlsrv_query($conn, "SELECT tor_id FROM dbo.sp_tor WHERE c_code=?",array('PR25691000141'));
$pr=sqlsrv_fetch_array($idStmt,SQLSRV_FETCH_ASSOC);
$sql = "SELECT e.sp_tor_event_id,e.event_title,e.event_detail,
    ISNULL(e.importance_level,0) AS importance_level,
    CONVERT(VARCHAR(19),e.d_create,120) AS recorded_at,
    CONVERT(VARCHAR(19),e.event_date,120) AS event_date,
    t.c_name AS progress_type,u.c_full_name AS recorded_by
    FROM dbo.sp_tor_event e
    INNER JOIN dbo.sp_tor s ON s.tor_id=e.sp_tor_id AND s.i_enabled=1
    LEFT JOIN dbo.sp_type_event t ON t.sp_type_event_id=e.event_type
    LEFT JOIN dbo.dc_user u ON u.dc_user_id=e.dc_user_create_id
    WHERE e.sp_tor_id=? AND e.i_enabled=1
    ORDER BY e.d_create DESC,e.sp_tor_event_id DESC";
$stmt = @sqlsrv_query($conn, $sql, array($pr['tor_id']), array('QueryTimeout'=>20));
if (!$stmt) { fwrite(STDERR, "Diagnostic query failed\n"); exit(1); }
$rows = array();
while ($row=sqlsrv_fetch_array($stmt,SQLSRV_FETCH_ASSOC)) $rows[]=$row;
echo json_encode($rows, JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE), "\n";
