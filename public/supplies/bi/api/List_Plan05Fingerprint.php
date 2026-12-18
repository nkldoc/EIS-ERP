<?php
// ลายนิ้วมือ (checksum) ของข้อมูลที่ทำให้สถานะแผน 05 เปลี่ยน: PR ที่ผูกแผน 05 + การจองเงินของ PR นั้น
// ใช้กับตัวซิงก์ชีตแผน 05 (scripts/plan05-sheet-sync/sync_plan05_status.php --watch-api)
// ถามทุก ~5 วินาที คิวรีเบา คืนแค่ตัวเลข 2 ค่า ไม่มีชื่อรายการ/ยอดเงิน/ข้อมูลบุคคล
// ตัวซิงก์จะดึง List_Budget_Procurement_ByAsset (คิวรีหนัก) และเขียนชีตเฉพาะตอนลายนิ้วมือเปลี่ยน
include("../../conf/config.php");
include("../../lib/database/DatabaseServer.php");

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

$db = new DatabaseServer();
// plan_prefix=06- สำหรับตัวซิงก์ชีตแผน 06 (ไม่ส่ง = 05- เหมือนเดิม)
$pfx = (($_REQUEST['plan_prefix'] ?? '') === '06-') ? '06-' : '05-';
$stmt = $db->QueryParam(
    "SELECT COUNT(*) AS n,
            CHECKSUM_AGG(CHECKSUM(t.tor_id, t.i_enabled, t.plan_code, m.bg_reserve_money_id, m.i_enable, m.i_reserve, m.i_last, m.i_year, m.f_amt)) AS h
       FROM NMU_ERP.dbo.sp_tor t
       LEFT JOIN NMU_EIS.dbo.bg_reserve_money m ON m.pr_id = t.tor_id AND m.i_sys = 1
      WHERE t.plan_code LIKE ?
         OR EXISTS (SELECT 1 FROM NMU_ERP.dbo.sp_tor_plan p WHERE p.tor_id = t.tor_id AND p.plan_code LIKE ?)",
    array('%' . $pfx . '%', $pfx . '%')
);
$row = $stmt ? $db->Fetch($stmt) : null;
if (!$row) {
    http_response_code(500);
    echo json_encode(array('success' => false));
    exit;
}
echo json_encode(array('success' => true, 'fp' => intval($row['n']) . ':' . intval($row['h'])));
