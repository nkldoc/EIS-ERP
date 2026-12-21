<?php
require_once __DIR__ . '/../../../conf/config.php';
require_once __DIR__ . '/../../../lib/database/DatabaseServer.php';
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
function editRequestReply($code, $data) {
    http_response_code($code);
    echo json_encode($data, JSON_UNESCAPED_UNICODE);
    exit;
}
$userId = (int)($_SESSION['user_id'] ?? 0);
if (!$userId) editRequestReply(401, ['success'=>false, 'msg'=>'กรุณาเข้าสู่ระบบใหม่']);
$admin = (int)($_SESSION['dc_center_user'] ?? 0) === 1;
$token = hash_hmac('sha256', 'admin-edit-requests|' . $userId, session_id());
$mode = $_POST['mode'] ?? $_GET['mode'] ?? 'LIST';
if (!in_array($mode, ['LIST','COUNT','CREATE','RESOLVE'], true)) editRequestReply(400, ['success'=>false,'msg'=>'คำสั่งไม่ถูกต้อง']);
if (in_array($mode, ['CREATE','RESOLVE'], true)) {
    if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !hash_equals($token, (string)($_POST['csrf'] ?? ''))) {
        editRequestReply(403, ['success'=>false,'msg'=>'กรุณาเปิดหน้าคำขอใหม่']);
    }
    if ($mode === 'RESOLVE' && !$admin) editRequestReply(403, ['success'=>false,'msg'=>'เฉพาะแอดมินเท่านั้น']);
}
$db = new DatabaseServer();
$query = function ($sql, $params = []) use ($db) {
    $stmt = sqlsrv_query($db->conn, $sql, $params);
    if (!$stmt) throw new RuntimeException('request database error');
    return $stmt;
};
try {
    $exists = $query("SELECT OBJECT_ID('dbo.sp_admin_edit_request', 'U') AS table_id");
    $schema = sqlsrv_fetch_array($exists, SQLSRV_FETCH_ASSOC);
    if (empty($schema['table_id'])) editRequestReply(503, ['success'=>false,'msg'=>'ระบบคำขอแก้ไขยังไม่พร้อมใช้งาน กรุณาติดตั้ง migration ก่อน']);
    if ($mode === 'CREATE') {
        $type = (string)($_POST['document_type'] ?? '');
        $code = trim((string)($_POST['document_code'] ?? ''));
        $reason = trim((string)($_POST['reason'] ?? ''));
        if (!in_array($type, ['PR','PO','IR','AP','D','VAT','OTHER'], true) || $code === '' || $reason === '' ||
            preg_match('/^.{1,150}$/us', $code) !== 1 || preg_match('/^.{1,2000}$/us', $reason) !== 1) {
            editRequestReply(400, ['success'=>false,'msg'=>'กรุณาระบุประเภท เลขเอกสารไม่เกิน 150 ตัวอักษร และเหตุผลไม่เกิน 2,000 ตัวอักษร']);
        }
        $query('INSERT INTO dbo.sp_admin_edit_request (document_type,document_code,reason,requester_id) VALUES (?,?,?,?)', [$type,$code,$reason,$userId]);
        editRequestReply(200, ['success'=>true,'msg'=>'ส่งคำขอให้แอดมินแล้ว']);
    }
    if ($mode === 'RESOLVE') {
        $status = (string)($_POST['status'] ?? '');
        $note = trim((string)($_POST['result_note'] ?? ''));
        $id = (int)($_POST['request_id'] ?? 0);
        if ($id <= 0 || !in_array($status, ['completed','rejected'], true) || preg_match('/^.{1,2000}$/us', $note) !== 1) {
            editRequestReply(400, ['success'=>false,'msg'=>'กรุณาระบุผลดำเนินการไม่เกิน 2,000 ตัวอักษร']);
        }
        // A single conditional write preserves the first decision and its audit fields.
        $stmt = $query("UPDATE dbo.sp_admin_edit_request SET status=?,result_note=?,resolved_by=?,resolved_at=SYSDATETIME() OUTPUT INSERTED.request_id WHERE request_id=? AND status='pending'", [$status,$note,$userId,$id]);
        if (!sqlsrv_fetch_array($stmt, SQLSRV_FETCH_ASSOC)) editRequestReply(409, ['success'=>false,'msg'=>'คำขอนี้ถูกดำเนินการแล้ว กรุณารีเฟรช']);
        editRequestReply(200, ['success'=>true,'msg'=>'บันทึกผลดำเนินการแล้ว']);
    }
    $scope = $admin ? '' : ' AND r.requester_id=?';
    $params = $admin ? [] : [$userId];
    $stmt = $query("SELECT COUNT(*) AS n FROM dbo.sp_admin_edit_request r WHERE r.status='pending'" . $scope, $params);
    $count = (int)sqlsrv_fetch_array($stmt, SQLSRV_FETCH_ASSOC)['n'];
    $data = [];
    if ($mode === 'LIST') {
        $stmt = $query("SELECT TOP 300 r.request_id,r.document_type,r.document_code,r.reason,r.status,r.result_note,
            r.requester_id,r.resolved_by,CONVERT(varchar(19),r.created_at,120) AS created_at,
            CONVERT(varchar(19),r.resolved_at,120) AS resolved_at,u.c_full_name AS requester_name
            FROM dbo.sp_admin_edit_request r LEFT JOIN dbo.dc_user u ON u.dc_user_id=r.requester_id
            WHERE 1=1" . $scope . " ORDER BY CASE WHEN r.status='pending' THEN 0 ELSE 1 END,r.request_id DESC", $params);
        while ($row = sqlsrv_fetch_array($stmt, SQLSRV_FETCH_ASSOC)) $data[] = $row;
    }
    editRequestReply(200, ['success'=>true,'csrf'=>$token,'is_admin'=>$admin,'pending_count'=>$count,'data'=>$data]);
} catch (Throwable $e) {
    error_log('adminEditRequests: ' . $e->getMessage());
    editRequestReply(500, ['success'=>false,'msg'=>'ไม่สามารถอ่านหรือบันทึกคำขอได้ กรุณาลองใหม่']);
}
