<?php
// ============================================================
// API: Rep_DetailByTypeV7.php — EIS_procure edition
// คืนรายการ PR (sp_tor) ตามปีงบ + เดือนงบที่รับมา
// params: year, yearEn, monthbg, month, Performance_Summary
// fn=List_Detail → JSON
// ============================================================

require_once __DIR__ . '/../../conf/config.php';
if (empty($_SESSION['user_id'])) {
    http_response_code(401);
    echo json_encode(array('success'=>false,'message'=>'Session expired'));
    exit;
}

include("../../lib/database/DatabaseServer.php");
include("../../lib/date/i_date.class.php");

$db   = new DatabaseServer();
$date = new i_date();

header('Content-Type: application/json; charset=utf-8');

// ===== รับ params =====
$fn      = $_GET['fn']      ?? '';
$monthbg = intval($_GET['monthbg'] ?? 0);  // fiscal month 1-12

// year ที่ส่งมาคือ ปีปฏิทิน ค.ศ. (JS คำนวณแล้ว) แต่กัน edge case พ.ศ. ไว้ด้วย
$fiscalYear = intval($_GET['yearEn'] ?? 0);
if ($fiscalYear > 2400) $fiscalYear -= 543;
$year_raw = intval($_GET['year'] ?? 0);
$year_ce = $year_raw > 2400 ? $year_raw-543 : $year_raw;
if (!$fiscalYear) $fiscalYear = $year_ce + ($monthbg<=3 ? 1 : 0);
if ($monthbg<1 || $monthbg>12 || $fiscalYear<1900 || $fiscalYear>2200) {
    http_response_code(400);
    echo json_encode(array('success'=>false,'message'=>'Invalid fiscal period'));
    exit;
}
$month_doc = $monthbg<=3 ? $monthbg+9 : $monthbg-3;
$year_doc = $fiscalYear - ($monthbg<=3 ? 1 : 0);

// ===== fn router =====
if ($fn === 'debug') {
    echo json_encode([
        'year_raw'  => $year_raw,
        'year_ce'   => $year_ce,
        'year_doc'  => $year_doc,
        'month_doc' => $month_doc,
        'monthbg'   => $monthbg,
    ], JSON_UNESCAPED_UNICODE);
} elseif ($fn === 'debug_sql') {
    // แสดง SQL จริงที่จะ run — ลบทิ้งหลัง test
    $sql = "SELECT COUNT(*) AS cnt FROM dbo.sp_tor
            WHERE i_enabled=1 AND i_type_bg=1
            AND YEAR(d_create)=" . intval($year_doc) . "
            AND MONTH(d_create)=" . intval($month_doc);
    $stmt = $db->QueryParam($sql, []);
    $cnt  = 0;
    if ($stmt) { $row = $db->Fetch($stmt); $cnt = $row['cnt'] ?? 0; }
    echo json_encode([
        'year_doc'  => $year_doc,
        'month_doc' => $month_doc,
        'count'     => $cnt,
        'sql'       => $sql,
    ], JSON_UNESCAPED_UNICODE);
} elseif ($fn === 'List_Detail') {
    List_Detail();
} else {
    echo json_encode(['success' => false, 'message' => 'invalid fn'], JSON_UNESCAPED_UNICODE);
}

// ============================================================
function List_Detail()
{
    global $db, $year_doc, $month_doc;

    // ---- map สถานะ tor_status_id → ข้อความ ----
    // (ปรับ mapping ตาม master table จริงในระบบ)
    $sqlMain = "SELECT t.tor_id,
        ISNULL(NULLIF(t.c_code,''),ISNULL(t.d_doc_ref,'-')) AS doc_no,
        ISNULL(NULLIF(LTRIM(RTRIM(t.c_name)),''),'-') AS project_name,
        ISNULL(emp.c_name,'-') AS officer,
        CONVERT(VARCHAR(10),t.d_create,105) AS d_create_display,
        CONVERT(VARCHAR(10),t.d_egp_date,105) AS d_egp_date_display,
        CONVERT(VARCHAR(10),con.d_doc_date,105) AS d_contract_display,
        ISNULL(method.c_name,'-') AS method,
        CASE t.i_type_contract
                WHEN 1 THEN 'สัญญา'
                WHEN 2 THEN 'ใบสั่ง'
                WHEN 3 THEN 'ข้อตกลง'
                ELSE        '-'
            END AS contract_type,
        CASE WHEN t.d_tor_date IS NOT NULL AND con.d_doc_date IS NOT NULL THEN DATEDIFF(DAY,t.d_tor_date,con.d_doc_date) END AS n_days,
        ISNULL(t.f_total_amt,0) AS amount,ISNULL(status.c_name,'-') AS status
        FROM dbo.sp_tor t
        LEFT JOIN dbo.sp_emp emp ON emp.sp_emp_id=t.sp_emp_id
        LEFT JOIN dbo.sp_type_status method ON method.sp_type_status_id=t.tor_type_id
        LEFT JOIN dbo.sp_status_hdr status ON status.sp_status_hdr_id=t.tor_status_id
        OUTER APPLY(SELECT TOP 1 c.d_doc_date FROM dbo.sp_tor_contract c WHERE c.sp_tor_id=t.tor_id AND c.i_enabled=1 ORDER BY c.sp_tor_contract_id DESC) con
        WHERE t.i_enabled=1 AND t.i_type_bg=1 AND YEAR(t.d_create)=? AND MONTH(t.d_create)=?
        ORDER BY t.d_create DESC,t.tor_id DESC";

    $stmt = $db->QueryParam($sqlMain, array($year_doc,$month_doc));

    if (!$stmt) { http_response_code(500); echo json_encode(array('success'=>false,'message'=>'Cannot load PR details')); return; }
    $data = [];
    $i    = 0;

    if ($stmt) {
        while ($row = $db->Fetch($stmt)) {
            $data[] = [
                'no'               => ++$i,
                'doc_no'           => $row['doc_no']           !== null ? $row['doc_no']           : '-',
                'project_name'     => $row['project_name']     !== null ? $row['project_name']     : '-',
                'officer'          => $row['officer']          !== null ? $row['officer']          : '-',
                'd_create_display' => $row['d_create_display'] !== null ? $row['d_create_display'] : '-',
                'd_egp'            => $row['d_egp_date_display']!== null? $row['d_egp_date_display']: '-',
                'd_contract'       => $row['d_contract_display']!== null? $row['d_contract_display']: '-',
                'method'           => $row['method']           !== null ? $row['method']           : '-',
                'contract_type'    => $row['contract_type']    !== null ? $row['contract_type']    : '-',
                'days'             => ($row['n_days'] !== null && $row['n_days'] !== '') ? intval($row['n_days']) : '-',
                'amount'           => floatval($row['amount']  ?? 0),
                'status'           => $row['status']           !== null ? $row['status']           : '-',
            ];
        }
    }

    echo json_encode([
        'success'    => true,
        'data'       => $data,
        'totalCount' => $i,
    ], JSON_UNESCAPED_UNICODE);
}