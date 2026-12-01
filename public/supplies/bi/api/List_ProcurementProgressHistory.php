<?php
include('../../conf/config.php');
include('../../lib/database/DatabaseServer.php');
header('Content-Type: application/json; charset=utf-8');
if (empty($_SESSION['user_id'])) {
    http_response_code(401);
    echo json_encode(array('success'=>false,'msg'=>'Session หมดอายุ'));
    exit;
}
$prId = filter_var($_GET['pr_id'] ?? 0, FILTER_VALIDATE_INT);
if (!$prId || $prId < 1) {
    http_response_code(400);
    echo json_encode(array('success'=>false,'msg'=>'เลขอ้างอิง PR ไม่ถูกต้อง'));
    exit;
}
$db = new DatabaseServer();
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
$stmt = $db->QueryParam($sql,array($prId));
if (!$stmt) {
    http_response_code(500);
    echo json_encode(array('success'=>false,'msg'=>'โหลดประวัติการติดตามไม่สำเร็จ'));
    exit;
}
$rows = array();
while ($row=$db->Fetch($stmt)) $rows[]=$row;
echo json_encode(array('success'=>true,'data'=>$rows),JSON_UNESCAPED_UNICODE);
