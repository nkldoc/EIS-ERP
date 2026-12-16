<?php
// แหล่งเงินที่ควรใช้กับงวดของสัญญา (อ่านอย่างเดียว) ใช้กับปุ่ม "ดึงแหล่งเงินตาม PR/ใบกัน" ในฟอร์มงวด (contractNew.js)
// ลำดับ: มีใบกัน -> ใช้แหล่งเงินของใบกัน (c_overlap) / ไม่มีใบกัน -> ใช้แหล่งเงินที่ 1 ของหัว PR
// allowed = แหล่งเงินที่ผู้ใช้เลือกได้: มีใบกัน -> ของใบกัน 1-2 / ไม่มี -> หัว PR แหล่ง 1-3 (ไม่นับค่า 0) ; admin (dc_center_user=1) เลือกได้ทุกแหล่ง
include("../../../conf/config.php");
include("../../../lib/database/DatabaseServer.php");
require_once __DIR__ . '/periodFundRules.php';

header('Content-Type: application/json; charset=utf-8');
if (empty($_SESSION['user_id'])) {
    http_response_code(401);
    echo json_encode(array('success' => false, 'message' => 'Session expired'));
    exit;
}

$db = new DatabaseServer();
$contractId = intval($_REQUEST['sp_tor_contract_id'] ?? 0);
$info = periodFundInfo($db, $contractId);
if ($info === null) {
    echo json_encode(array('success' => false, 'msg' => 'ไม่พบสัญญา'));
    exit;
}
echo json_encode(array(
    'success' => true,
    'suggested_id' => $info['suggested_id'],
    'source' => $info['source'],
    'overlap_code' => $info['overlap_code'],
    'allowed' => $info['allowed'],
    'can_override' => (intval($_SESSION['dc_center_user'] ?? 0) == 1),
), JSON_UNESCAPED_UNICODE);
