<?php
require_once '../../../conf/config.php';
require_once '../../../lib/database/DatabaseServer.php';
header('Content-Type: application/json; charset=utf-8');
try {
    if (empty($_SESSION['user_id'])) {
        http_response_code(401);
        throw new RuntimeException('กรุณาเข้าสู่ระบบใหม่');
    }
    $id = filter_var($_GET['sp_check_period_hdr_id'] ?? null, FILTER_VALIDATE_INT);
    if (!$id || $id < 1) throw new InvalidArgumentException('กรุณาเลือกใบตรวจรับ');
    $db = new DatabaseServer();
    $source = $db->GetDataBySQL(
        "SELECT c.c_code, p.i_period, t.i_type_bg FROM dbo.sp_check_period_hdr h
         INNER JOIN dbo.sp_tor_contract c ON c.sp_tor_contract_id=h.sp_tor_contract_id
         LEFT JOIN dbo.sp_tor t ON t.tor_id=c.sp_tor_id
         INNER JOIN dbo.sp_tor_hdr_period p ON p.sp_tor_hdr_period_id=h.sp_tor_hdr_period_id
         WHERE h.sp_check_period_hdr_id=? AND h.i_enabled=1", array($id));
    if (!$source) throw new InvalidArgumentException('ไม่พบรายการตรวจรับ');
    $continuing = in_array(intval($source['i_type_bg'] ?? 0), array(2, 3), true);
    $code = trim((string)$source['c_code']);
    $base = $continuing ? trim(explode('/', $code)[0]) : $code;
    $contractWhere = $continuing
        ? "ISNULL(t.i_type_bg,0) IN (2,3) AND LTRIM(RTRIM(LEFT(c.c_code, CHARINDEX('/', c.c_code + '/') - 1)))=?"
        : "LTRIM(RTRIM(c.c_code))=?";
    $period = intval($source['i_period']);
    if ($base === '' || $period < 1) throw new InvalidArgumentException('ไม่พบเลขสัญญาหรือเลขงวด');
    $stmt = $db->QueryParam(
        "SELECT c.c_code AS contract_code, p.i_period, p.i_yyyy,
                h.sp_check_period_hdr_id, h.c_arrive_code, h.c_checking_code, h.c_code AS ap_code
         FROM dbo.sp_tor_contract c
         LEFT JOIN dbo.sp_tor t ON t.tor_id=c.sp_tor_id
         INNER JOIN dbo.sp_tor_hdr_period p ON p.sp_tor_contract_id=c.sp_tor_contract_id AND p.i_enabled=1
         LEFT JOIN dbo.sp_check_period_hdr h ON h.sp_tor_hdr_period_id=p.sp_tor_hdr_period_id AND h.i_enabled=1
         WHERE c.i_enabled=1
           AND ($contractWhere)
           AND p.i_period=?
         ORDER BY p.i_yyyy, c.c_code, h.sp_check_period_hdr_id",
        array($base, $period));
    if (!$stmt) throw new RuntimeException('ไม่สามารถค้นหางวดในสัญญาได้');
    $rows = array();
    while ($row = $db->Fetch($stmt)) $rows[] = $row;
    echo json_encode(array('success'=>true, 'contract_base'=>$base, 'i_period'=>$period, 'data'=>$rows), JSON_UNESCAPED_UNICODE);
} catch (Throwable $error) {
    if (http_response_code() === 200) http_response_code(400);
    echo json_encode(array('success'=>false, 'msg'=>$error->getMessage()), JSON_UNESCAPED_UNICODE);
}
