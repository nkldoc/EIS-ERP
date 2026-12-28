<?php
require_once dirname(__DIR__, 5) . '/app/SqlSafe.php'; // C6 sqlInt/sqlStr/sqlNum/sqlIdent

include("../../../conf/config.php");
include("../../../lib/database/DatabaseServer.php");
include("../../../lib/database/apiUtil.php");
include("../../../lib/date/i_date.class.php");
include(__DIR__ . "/medsupVatDraft.php");
include_once(__DIR__ . "/medSupErpReserve.php");

// รายการเปลี่ยนตามผู้ใช้ที่ล็อกอิน (ดู medsupOwnFilter) ห้ามให้เบราว์เซอร์/พร็อกซีเก็บผลไปใช้ซ้ำข้ามผู้ใช้
header("Cache-Control: no-store, no-cache, must-revalidate");
header("Pragma: no-cache");

$db = new DatabaseServer();
$date = new i_date();
$util = new apiUtil();

$mode = $_REQUEST["mode"] ?? null;
$type = $_REQUEST["type"] ?? null;
$act = $_REQUEST["act"] ?? null;

$root = "data";
$data = array();

$limit = $_REQUEST["limit"] ?? null;
$start = $_REQUEST["start"] ?? null;

function get($a) {
    return $a ?? 0;
}

// user ใครuser มัน: admin (i_type_user = 2 หรือ user_id = 1) เห็นทุกรายการ ผู้ใช้อื่นเห็นเฉพาะรายการ
// ที่ตัวเองเป็นคนสร้าง (dc_user_create_id) ไม่ปนกับของเจ้าหน้าที่คนอื่นแม้จะอยู่หน่วยงานเดียวกัน
// ใช้กับทุกรายการหลักของเมนูเวชภัณฑ์ (PR / สัญญา / งวด / รับของ) - $alias = ตัวย่อตารางที่มี
// คอลัมน์ dc_user_create_id ของแถวสัญญา/PR (sp_tor_period_bill)
function medsupOwnFilter($alias, $strictOwn = false) {
    $uid = intval($_SESSION["user_id"] ?? 0);
    if ($uid === 1 || intval($_SESSION["i_type_user"] ?? 0) === 2) {
        return "";
    }
    // [ผู้ใช้ยืนยัน] เจ้าหน้าที่ฝ่ายเภสัช (9 คนด้านล่าง) เห็นรายการสัญญาเภสัช (APF) ของทุกคนที่ ST00095 ส่งมอบงาน (ดูว่าใครนำเข้า/ออก IR ไปแล้ว)
    // แต่พอไปถึงขั้นตรวจรับ/ออกเลข AP ($strictOwn = ST00096) และทำใบเบิกที่ EIS ต่างคนต่างเห็นของตัวเอง = เลข IR ที่ตัวเองเป็นคนกดยืนยันยอด
    // (ยังไม่มีผู้ยืนยัน = ตกเป็นของผู้สร้างสัญญา) ส่วนเวชภัณฑ์/ฝ่ายอื่นยังเป็น "ใครของมัน" เหมือนเดิม - ถ้าเพิ่ม/ลดเจ้าหน้าที่ แก้รายชื่อนี้ และ NMU_EIS po/api/List_poReg.php
    // 60373 sittisak / 60374 pojanee / 60375 nittaya.t / 60377 patita / 60378 chaturong / 60379 noppdol.kam / 60380 fontong / 60381 napapar / 60552 pasitra / 61721 suchada.th
    if (in_array($uid, array(60373, 60374, 60375, 60377, 60378, 60379, 60380, 60381, 60552, 61721), true)) {
        if ($strictOwn) {
            return " and (exists (select 1 from NMU_ERP.dbo.sp_tor_period_bill_receive ro where ro.c_ir_code = r.c_ir_code and ro.i_enabled = 1 and ro.dc_user_ir_confirm_id = {$uid})"
                . " or ({$alias}.dc_user_create_id = {$uid} and not exists (select 1 from NMU_ERP.dbo.sp_tor_period_bill_receive ro2 where ro2.c_ir_code = r.c_ir_code and ro2.i_enabled = 1 and ro2.dc_user_ir_confirm_id is not null)))";
        }
        return " and ({$alias}.dc_user_create_id = {$uid} or {$alias}.c_ap_dept_type = 'APF')";
    }
    return " and {$alias}.dc_user_create_id = {$uid}";
}

if (!get($start)) {
    $start = 0;
}
if (!get($limit)) {
    $limit = 20;
} else {
    $limit = ($limit + $start);
}

$arrParam = array();

if ($type == "medsup_period_bill") {
    // ================= รายการหลัก (กริด) : กลุ่มตาม hdr id ================= //
    // ไม่แสดงแถว PR ที่ยังไม่ได้ทำสัญญา (c_contract_code ยังว่าง - เป็น "stub" ที่สร้าง
    // จากเมนู "การจัดทำ PR (หน่วยงาน) เวชภัณฑ์") ในกริดนี้ เพื่อไม่ให้ผู้ใช้กดเข้าไปแก้ไข
    // แถว PR ตรงๆ (จะข้ามขั้นตอนเลือกจาก dropdown "เลือกจาก PR ที่มีอยู่" ในฟอร์ม "เพิ่ม
    // รายการใหม่" ไปโดยไม่ตั้งใจ) ต้องผ่าน dropdown นั้นเท่านั้นถึงจะดึง PR มาทำสัญญาต่อได้
    $wh = " and s.i_enabled = 1 and s.c_contract_code is not null";
    $wh .= medsupOwnFilter("s"); // user ใครuser มัน (admin เห็นทั้งหมด)
    if ($act == "SEARCH") {
        $wh .= (!empty($_REQUEST['c_contract_code'])) ? " and s.c_contract_code like '%" . sqlStr($_REQUEST['c_contract_code'] ?? null) . "%'" : "";
    }

    $sqlTempTable = "select s.sp_tor_period_bill_hdr_id
                     , row_number() over (order by s.sp_tor_period_bill_hdr_id DESC) as row
                     from NMU_ERP.dbo.sp_tor_period_bill s
                     where 1=1 {$wh}
                     group by s.sp_tor_period_bill_hdr_id";

    $arrParam[] = $start;
    $arrParam[] = $limit;
    $sqlMain = "select a.row
                    , g.sp_tor_period_bill_hdr_id
                    , max(g.sp_tor_contract_id) as sp_tor_contract_id
                    , max(g.sp_tor_id) as sp_tor_id
                    , max(g.pr_hdr_id) as pr_hdr_id
                    , max(g.sp_tor_hdr_period_id) as sp_tor_hdr_period_id
                    , max(g.c_contract_code) as c_contract_code
                    , max(g.i_period) as i_period
                    , max(g.c_project_name) as c_project_name
                    , max(g.c_contract_type) as c_contract_type
                    , max(g.c_ap_dept_type) as c_ap_dept_type
                    , max(g.dc_expense_budget_type_id) as dc_expense_budget_type_id
                    , max(g.c_fund_source) as c_fund_source
                    , max(g.f_fund_amt) as f_fund_amt
                    , max(g.dc_expense_budget_type_id2) as dc_expense_budget_type_id2
                    , max(g.c_fund_source2) as c_fund_source2
                    , max(g.f_fund_amt2) as f_fund_amt2
                    , max(g.dc_expense_budget_type_id3) as dc_expense_budget_type_id3
                    , max(g.c_fund_source3) as c_fund_source3
                    , max(g.f_fund_amt3) as f_fund_amt3
                    , max(g.c_overlap) as c_overlap
                    , max(g.i_budget_year_overlap) as i_budget_year_overlap
                    , max(g.c_overlap2) as c_overlap2
                    , max(g.i_budget_year_overlap2) as i_budget_year_overlap2
                    , max(g.c_overlap3) as c_overlap3
                    , max(g.i_budget_year_overlap3) as i_budget_year_overlap3
                    , max(g.po_expense_id) as po_expense_id
                    , max(g.c_expense_name) as c_expense_name
                    , max(g.i_budget_year) as i_budget_year
                    , convert(varchar, max(g.d_start_date), 120) as d_start_date
                    , convert(varchar, max(g.d_end_date), 120) as d_end_date
                    , max(g.c_po_no) as c_po_no
                    , max(g.dc_creditor_id) as dc_creditor_id
                    , max(g.c_creditor_name) as c_creditor_name
                    , max(g.c_tax_number_imp) as c_tax_number_imp
                    , count(*) as n_lines
                    , sum(isnull(g.f_period_amt, 0)) as f_total_amt
                    , convert(varchar, max(g.d_create), 120) as d_create
                    , (select top 1 c_full_name from dbo.dc_user where dc_user_id = max(g.dc_user_create_id)) as c_create_name
                    , max(g.bg_reserve_money_id) as bg_reserve_money_id
                    , convert(varchar, max(g.d_ap_reserve), 120) as d_ap_reserve
                    , max(g.bg_reserve_money_id2) as bg_reserve_money_id2
                    , convert(varchar, max(g.d_ap_reserve2), 120) as d_ap_reserve2
                    , max(g.bg_reserve_money_id3) as bg_reserve_money_id3
                    , convert(varchar, max(g.d_ap_reserve3), 120) as d_ap_reserve3
                "
                . " from ({$sqlTempTable}) a "
                . " inner join NMU_ERP.dbo.sp_tor_period_bill g on g.sp_tor_period_bill_hdr_id = a.sp_tor_period_bill_hdr_id and g.i_enabled = 1"
                . " where a.row > ? and a.row <= ?"
                . " group by a.row, g.sp_tor_period_bill_hdr_id";

    $stmt = $db->QueryParam($sqlMain, $arrParam);
    while ($row = $db->Fetch($stmt)) {
        $temp = array(
            "no" => intval($row["row"]),
            "id" => intval($row["sp_tor_period_bill_hdr_id"]),
            "sp_tor_period_bill_hdr_id" => intval($row["sp_tor_period_bill_hdr_id"]),
            "sp_tor_contract_id" => intval($row["sp_tor_contract_id"]),
            "sp_tor_id" => intval($row["sp_tor_id"]),
            // PR ต้นทาง (sp_tor_period_bill_hdr_id ของแถว PR) ที่สัญญานี้เลือกมาทำต่อ - ใช้จองเงินขั้นสัญญา
            "pr_hdr_id" => empty($row["pr_hdr_id"]) ? "" : intval($row["pr_hdr_id"]),
            "sp_tor_hdr_period_id" => intval($row["sp_tor_hdr_period_id"]),
            "c_contract_code" => $row["c_contract_code"],
            "i_period" => intval($row["i_period"]),
            "c_project_name" => $row["c_project_name"],
            "c_contract_type" => $row["c_contract_type"],
            // รหัสหน่วยงานที่ใช้ออกเลข AP (APPS พัสดุ/APMSD เภสัช/APMS เวชภัณฑ์) - เดิม
            // เป็นข้อความคงที่ "APMS - เวชภัณฑ์" ในฟอร์ม ตอนนี้เลือกได้จริงและมีผลต่อ
            // prefix ตอนออกเลข AP จริง (ดู mnMedSupPeriodBillReceiveController.php)
            "c_ap_dept_type" => empty($row["c_ap_dept_type"]) ? "APMSD" : $row["c_ap_dept_type"],
            "dc_expense_budget_type_id" => intval($row["dc_expense_budget_type_id"]),
            "c_fund_source" => $row["c_fund_source"],
            "f_fund_amt" => is_null($row["f_fund_amt"]) ? "" : number_format($row["f_fund_amt"], 2),
            "dc_expense_budget_type_id2" => intval($row["dc_expense_budget_type_id2"]),
            "c_fund_source2" => $row["c_fund_source2"],
            "f_fund_amt2" => is_null($row["f_fund_amt2"]) ? "" : number_format($row["f_fund_amt2"], 2),
            "dc_expense_budget_type_id3" => intval($row["dc_expense_budget_type_id3"]),
            "c_fund_source3" => $row["c_fund_source3"],
            "f_fund_amt3" => is_null($row["f_fund_amt3"]) ? "" : number_format($row["f_fund_amt3"], 2),
            // เลขที่ใบกันเหลื่อม/ปีงบประมาณของใบกันเหลื่อมที่เลือกไว้ต่อแหล่งเงิน (ถ้ามี -
            // ไม่มี = แหล่งเงินนั้นใช้งบประมาณปีต่อปีตามปกติ)
            "c_overlap" => $row["c_overlap"],
            "i_budget_year_overlap" => $row["i_budget_year_overlap"],
            "c_overlap2" => $row["c_overlap2"],
            "i_budget_year_overlap2" => $row["i_budget_year_overlap2"],
            "c_overlap3" => $row["c_overlap3"],
            "i_budget_year_overlap3" => $row["i_budget_year_overlap3"],
            "po_expense_id" => intval($row["po_expense_id"]),
            "c_expense_name" => $row["c_expense_name"],
            "i_budget_year" => $row["i_budget_year"],
            "d_start_date" => empty($row["d_start_date"]) ? "" : $date->extDateBuddha($row["d_start_date"]),
            "d_end_date" => empty($row["d_end_date"]) ? "" : $date->extDateBuddha($row["d_end_date"]),
            "c_po_no" => $row["c_po_no"],
            "dc_creditor_id" => intval($row["dc_creditor_id"]),
            "c_creditor_name" => $row["c_creditor_name"],
            "c_tax_number_imp" => $row["c_tax_number_imp"],
            "n_lines" => intval($row["n_lines"]),
            "f_total_amt" => number_format($row["f_total_amt"], 2),
            "d_create" => empty($row["d_create"]) ? "" : $date->extDateBuddha($row["d_create"]),
            "c_create_name" => $row["c_create_name"],
            // สถานะจองเงิน (AP-API) ต่อแหล่งเงิน - ไม่ว่าง = จองแล้ว/ล็อกแหล่งเงินนั้น
            "bg_reserve_money_id" => is_null($row["bg_reserve_money_id"]) ? "" : $row["bg_reserve_money_id"],
            "d_ap_reserve" => empty($row["d_ap_reserve"]) ? "" : $date->extDateBuddha($row["d_ap_reserve"]),
            "bg_reserve_money_id2" => is_null($row["bg_reserve_money_id2"]) ? "" : $row["bg_reserve_money_id2"],
            "d_ap_reserve2" => empty($row["d_ap_reserve2"]) ? "" : $date->extDateBuddha($row["d_ap_reserve2"]),
            "bg_reserve_money_id3" => is_null($row["bg_reserve_money_id3"]) ? "" : $row["bg_reserve_money_id3"],
            "d_ap_reserve3" => empty($row["d_ap_reserve3"]) ? "" : $date->extDateBuddha($row["d_ap_reserve3"]),
        );
        ${$root}[] = $temp;
    }

    // สัญญาที่นำเข้าจากไฟล์และระบบ ERP เวชภัณฑ์จองเงินไว้แล้ว - เช็คสดจากระบบงบต่อแหล่งเงิน (ว่าง =
    // ไม่มี) หน้าจอใช้แสดงสถานะ + ซ่อนปุ่มจองเงินไม่ให้จองซ้ำ (ทำหลังอ่านแถวหลักครบแล้ว)
    foreach (${$root} as $i => $temp) {
        foreach (array("", "2", "3") as $sfx) {
            $erp = empty($temp["bg_reserve_money_id" . $sfx])
                ? medSupErpReserve($db, $temp["sp_tor_period_bill_hdr_id"], $temp["dc_expense_budget_type_id" . $sfx])
                : null;
            ${$root}[$i]["erp_reserve_status" . $sfx] = $erp
                ? $erp["text"] . (empty($erp["date"]) ? "" : " เมื่อ " . $date->extDateBuddha($erp["date"]))
                : "";
        }
    }

    $sqlCount = "select count(*) as totalCount from ({$sqlTempTable}) a";
    $totalCount = $db->GetDataBySQL($sqlCount, array());
    echo json_encode(array("totalCount" => $totalCount, $root => ${$root}));
    exit();
} else if ($type == "medsup_period_bill_flat") {
    // ================= รายการหลัก (กริด) : 1 แถวต่อ 1 งวด ================= //
    // ใช้กับเมนู "ส่งมอบงาน (เวชภัณฑ์)" - ต่างจาก type=medsup_period_bill ที่ group
    // รวมเป็น 1 แถวต่อสัญญา (hdr) ตรงนี้แสดงทุกงวดแยกแถวเลย ไม่ต้องดับเบิลคลิกเข้าไปดู
    // ไม่แสดงแถว PR ที่ยังไม่ได้ทำสัญญา (c_contract_code ยังว่าง - แถว "stub" จากเมนู
    // "การจัดทำ PR (หน่วยงาน) เวชภัณฑ์") เพราะ flow ต้องผ่าน "บันทึกรายละเอียดในสัญญา
    // (เวชภัณฑ์)" ก่อนเสมอ ถึงจะมีงวด/เอกสารให้ "ส่งมอบงาน" จริง (เหมือนที่แก้ไปแล้วกับ
    // type=medsup_period_bill ของกริดหลักฝั่งบันทึกรายละเอียดในสัญญา)
    $wh = " and s.i_enabled = 1 and s.c_contract_code is not null";
    $wh .= medsupOwnFilter("s"); // user ใครuser มัน (admin เห็นทั้งหมด)
    if ($act == "SEARCH") {
        $wh .= (!empty($_REQUEST['c_contract_code'])) ? " and s.c_contract_code like '%" . sqlStr($_REQUEST['c_contract_code'] ?? null) . "%'" : "";
    }

    $sqlTempTable = "select s.sp_tor_period_bill_id
                     , row_number() over (order by s.sp_tor_period_bill_hdr_id DESC, s.i_period ASC) as row
                     from NMU_ERP.dbo.sp_tor_period_bill s
                     where 1=1 {$wh}";

    // คอลัมน์เลขใบเบิก (c_code_ref) มาจากสคริปต์ sp_tor_period_bill_checking_withdraw.sql - ไม่มีก็แสดงว่าง
    $flatHasWd = intval($db->GetDataBySQL("select case when col_length('NMU_ERP.dbo.sp_tor_period_bill_checking', 'c_code_ref') is not null then 1 else 0 end", array()));
    $flatWdSel = $flatHasWd
        ? "stuff((select distinct ', ' + c.c_code_ref from NMU_ERP.dbo.sp_tor_period_bill_checking c where c.c_ir_code in (select r3.c_ir_code from NMU_ERP.dbo.sp_tor_period_bill_receive r3 where r3.sp_tor_period_bill_id = g.sp_tor_period_bill_id and r3.i_enabled = 1 and r3.c_ir_code is not null) and c.i_enabled = 1 and c.c_code_ref is not null and not (exists (select 1 from " . DB_NMU_EIS . "po_working_hdr hx where hx.c_code_ref = c.c_code_ref) and not exists (select 1 from " . DB_NMU_EIS . "po_working_hdr hy where hy.c_code_ref = c.c_code_ref and hy.i_enable = 1)) for xml path('')), 1, 2, '')"
        : "cast(null as varchar(200))";
    $arrParam[] = $start;
    $arrParam[] = $limit;
    $sqlMain = "select a.row
                    , g.sp_tor_period_bill_id
                    , g.sp_tor_period_bill_hdr_id
                    , g.sp_tor_contract_id
                    , g.sp_tor_hdr_period_id
                    , g.c_contract_code
                    , g.i_period
                    , g.c_doc_ref
                    , convert(varchar, g.d_doc_dateSub, 120) as d_doc_dateSub
                    , g.f_period_amt
                    , g.c_detail
                    , g.dc_expense_budget_type_id_dtl
                    , g.c_fund_source_dtl
                    , g.f_fund_amt_dtl
                    , g.c_project_name
                    , g.c_contract_type
                    , g.po_expense_id
                    , g.c_expense_name
                    , g.i_budget_year
                    , g.c_overlap, g.i_budget_year_overlap
                    , g.c_overlap2, g.i_budget_year_overlap2
                    , g.c_overlap3, g.i_budget_year_overlap3
                    , g.c_po_no
                    , g.dc_creditor_id
                    , g.c_creditor_name
                    , g.c_tax_number_imp
                    , (select top 1 c_full_name from dbo.dc_user where dc_user_id = g.dc_user_create_id) as c_import_user
                    , stuff((select distinct ', ' + u.c_full_name
                             from NMU_ERP.dbo.sp_tor_period_bill_receive r2
                             inner join dbo.dc_user u on u.dc_user_id = isnull(r2.dc_user_ir_confirm_id, r2.dc_user_update_id)
                             where r2.sp_tor_period_bill_id = g.sp_tor_period_bill_id and r2.i_enabled = 1 and r2.c_ir_code is not null
                             for xml path('')), 1, 2, '') as c_ir_users
                    , (select count(*) from NMU_ERP.dbo.sp_tor_period_bill_receive r4 where r4.sp_tor_period_bill_id = g.sp_tor_period_bill_id and r4.i_enabled = 1) as n_receive
                    , (select count(*) from NMU_ERP.dbo.sp_tor_period_bill_receive r4 where r4.sp_tor_period_bill_id = g.sp_tor_period_bill_id and r4.i_enabled = 1 and r4.c_ir_code is not null) as n_ir
                    , (select count(*) from NMU_ERP.dbo.sp_tor_period_bill_receive r4 where r4.sp_tor_period_bill_id = g.sp_tor_period_bill_id and r4.i_enabled = 1 and r4.c_ap_code is not null) as n_ap
                    , stuff((select distinct ', ' + r5.c_ir_code from NMU_ERP.dbo.sp_tor_period_bill_receive r5 where r5.sp_tor_period_bill_id = g.sp_tor_period_bill_id and r5.i_enabled = 1 and r5.c_ir_code is not null for xml path('')), 1, 2, '') as c_ir_codes
                    , stuff((select distinct ', ' + r6.c_ap_code from NMU_ERP.dbo.sp_tor_period_bill_receive r6 where r6.sp_tor_period_bill_id = g.sp_tor_period_bill_id and r6.i_enabled = 1 and r6.c_ap_code is not null for xml path('')), 1, 2, '') as c_ap_codes
                    , " . $flatWdSel . " as c_wd_codes
                    , g.c_ap_dept_type
                    , stuff((select distinct ',' + cast(isnull(r7.dc_user_ir_confirm_id, r7.dc_user_update_id) as varchar(20)) from NMU_ERP.dbo.sp_tor_period_bill_receive r7 where r7.sp_tor_period_bill_id = g.sp_tor_period_bill_id and r7.i_enabled = 1 and r7.c_ir_code is not null for xml path('')), 1, 1, '') as c_ir_user_ids
                "
                . " from ({$sqlTempTable}) a "
                . " inner join NMU_ERP.dbo.sp_tor_period_bill g on g.sp_tor_period_bill_id = a.sp_tor_period_bill_id"
                . " where a.row > ? and a.row <= ?"
                . " order by a.row";

    $stmt = $db->QueryParam($sqlMain, $arrParam);
    while ($row = $db->Fetch($stmt)) {
        $temp = array(
            "no" => intval($row["row"]),
            "id" => intval($row["sp_tor_period_bill_id"]),
            "sp_tor_period_bill_id" => intval($row["sp_tor_period_bill_id"]),
            "sp_tor_period_bill_hdr_id" => intval($row["sp_tor_period_bill_hdr_id"]),
            "sp_tor_contract_id" => intval($row["sp_tor_contract_id"]),
            "sp_tor_hdr_period_id" => intval($row["sp_tor_hdr_period_id"]),
            "c_contract_code" => $row["c_contract_code"],
            "i_period" => intval($row["i_period"]),
            "c_doc_ref" => $row["c_doc_ref"],
            "d_doc_dateSub" => empty($row["d_doc_dateSub"]) ? "" : $date->extDateBuddha($row["d_doc_dateSub"]),
            "f_period_amt" => number_format($row["f_period_amt"], 2),
            "c_detail" => $row["c_detail"],
            "dc_expense_budget_type_id_dtl" => intval($row["dc_expense_budget_type_id_dtl"]),
            "c_fund_source_dtl" => $row["c_fund_source_dtl"],
            "f_fund_amt_dtl" => is_null($row["f_fund_amt_dtl"]) ? "" : number_format($row["f_fund_amt_dtl"], 2),
            "c_project_name" => $row["c_project_name"],
            "c_contract_type" => $row["c_contract_type"],
            "po_expense_id" => intval($row["po_expense_id"]),
            "c_expense_name" => $row["c_expense_name"],
            // i_budget_year เก็บเป็น ค.ศ. (id ของ Ext.storeYearPeriodBill ฝั่ง JS) - แปลงเป็น
            // พ.ศ. ก่อนแสดงผล ให้ตรงกับธรรมเนียมการแสดงปีงบประมาณที่อื่นในระบบ
            "i_budget_year" => empty($row["i_budget_year"]) ? "" : intval($row["i_budget_year"]) + 543,
            // เลขที่ใบกันเหลื่อม/ปีของใบกัน (พ.ศ.) ต่อแหล่งเงิน - ใช้แสดงที่หน้าต่างรายละเอียดส่งมอบงาน (ST00095)
            "c_overlap" => $row["c_overlap"],
            "i_budget_year_overlap" => empty($row["i_budget_year_overlap"]) ? "" : intval($row["i_budget_year_overlap"]) + 543,
            "c_overlap2" => $row["c_overlap2"],
            "i_budget_year_overlap2" => empty($row["i_budget_year_overlap2"]) ? "" : intval($row["i_budget_year_overlap2"]) + 543,
            "c_overlap3" => $row["c_overlap3"],
            "i_budget_year_overlap3" => empty($row["i_budget_year_overlap3"]) ? "" : intval($row["i_budget_year_overlap3"]) + 543,
            "c_po_no" => $row["c_po_no"],
            "dc_creditor_id" => intval($row["dc_creditor_id"]),
            "c_creditor_name" => $row["c_creditor_name"],
            "c_tax_number_imp" => $row["c_tax_number_imp"],
            "c_import_user" => $row["c_import_user"],
            "c_ir_users" => $row["c_ir_users"],
            "n_receive" => intval($row["n_receive"]),
            "n_ir" => intval($row["n_ir"]),
            "n_ap" => intval($row["n_ap"]),
            "c_ir_codes" => $row["c_ir_codes"],
            "c_ap_codes" => $row["c_ap_codes"],
            "c_wd_codes" => $row["c_wd_codes"],
            // [ผู้ใช้ขอ] เภสัช (APF): งวดที่คนอื่นออกเลข IR ไปแล้ว คนอื่นเข้าไปออก IR/ทำรายการซ้ำไม่ได้ (ผู้ดูแลระบบและเจ้าของ IR เข้าได้ปกติ)
            "b_locked_other" => (!medsupIsAdmin() && $row["c_ap_dept_type"] === "APF" && !empty($row["c_ir_user_ids"])
                && !in_array(strval(intval($_SESSION["user_id"] ?? 0)), explode(",", $row["c_ir_user_ids"]), true)) ? 1 : 0,
        );
        ${$root}[] = $temp;
    }

    $sqlCount = "select count(*) as totalCount from ({$sqlTempTable}) a";
    $totalCount = $db->GetDataBySQL($sqlCount, array());
    echo json_encode(array("totalCount" => $totalCount, $root => ${$root}));
    exit();
} else if ($type == "medsup_period_bill_dtl1") {
    // ================= รายละเอียดแต่ละแถว (ตอนเปิดแก้ไข) ================= //
    // ปกติกรองด้วย sp_tor_period_bill_hdr_id (แสดงทุกงวดของสัญญานั้น) - แต่ถ้าส่ง
    // sp_tor_period_bill_id มาด้วย (เมนู "ส่งมอบงาน (เวชภัณฑ์)" ที่ต้องการดูแค่งวดที่
    // เลือกงวดเดียว ไม่ใช่ทุกงวดของสัญญา) ให้กรองเฉพาะงวดนั้นแทน
    $rowId = $_REQUEST['sp_tor_period_bill_id'] ?? null;
    if (!empty($rowId)) {
        $arrParam[] = $rowId;
        $whDtl1 = "sp_tor_period_bill_id = ?";
    } else {
        $arrParam[] = $_REQUEST['sp_tor_period_bill_hdr_id'] ?? null;
        $whDtl1 = "sp_tor_period_bill_hdr_id = ?";
    }
    $sqlMain = "select sp_tor_period_bill_id, sp_tor_period_bill_hdr_id, sp_tor_contract_id, sp_tor_hdr_period_id
                    , c_contract_code, i_period, c_doc_ref
                    , convert(varchar, d_doc_dateSub, 120) as d_doc_dateSub
                    , f_period_amt, c_detail
                    , dc_expense_budget_type_id_dtl, c_fund_source_dtl, f_fund_amt_dtl
                from NMU_ERP.dbo.sp_tor_period_bill
                where {$whDtl1} and i_enabled = 1
                order by sp_tor_period_bill_id";

    $stmt = $db->QueryParam($sqlMain, $arrParam);
    $i = 1;
    while ($row = $db->Fetch($stmt)) {
        $temp = array(
            "row" => $i++,
            "id" => intval($row["sp_tor_period_bill_id"]),
            "sp_tor_period_bill_hdr_id" => intval($row["sp_tor_period_bill_hdr_id"]),
            "sp_tor_contract_id" => intval($row["sp_tor_contract_id"]),
            "sp_tor_hdr_period_id" => intval($row["sp_tor_hdr_period_id"]),
            "c_contract_code" => $row["c_contract_code"],
            "i_period" => intval($row["i_period"]),
            "c_doc_ref" => $row["c_doc_ref"],
            "d_doc_dateSub" => empty($row["d_doc_dateSub"]) ? "" : $date->extDateBuddha($row["d_doc_dateSub"]),
            "f_period_amt" => number_format($row["f_period_amt"], 2),
            "c_detail" => $row["c_detail"],
            "dc_expense_budget_type_id_dtl" => intval($row["dc_expense_budget_type_id_dtl"]),
            "c_fund_source_dtl" => $row["c_fund_source_dtl"],
            "f_fund_amt_dtl" => is_null($row["f_fund_amt_dtl"]) ? "" : number_format($row["f_fund_amt_dtl"], 2),
        );
        ${$root}[] = $temp;
    }
    echo json_encode(array($root => ${$root}));
    exit();
} else if ($type == "medsup_period_bill_receive") {
    // ================= รายการ "รับของ" ย่อยของงวดที่เลือก ================= //
    // ใช้กับเมนู "ส่งมอบงาน (เวชภัณฑ์)" - 1 งวดรับของทยอยได้หลายครั้ง (หลายแถว)
    // รวมแถวของงวดอื่นที่ใช้เลข IR เดียวกับงวดนี้ (กรณีรวมข้ามงวดออก IR เดียว) เพื่อให้แถวสรุป IR ยอดรวมครบ
    // - ฝั่งหน้าจอนับเฉพาะแถวของงวดนี้ (sp_tor_period_bill_id ตรงกับงวดที่เปิด) เป็นยอดใช้ไปของงวด
    $recBillId = intval($_REQUEST['sp_tor_period_bill_id'] ?? 0);
    $arrParam = array($recBillId, $recBillId);
    // เลขคุมตรวจรับ EGP ที่นำเข้ามากับไฟล์ (คอลัมน์จาก sp_tor_period_bill_receive_egp_no.sql - ยังไม่รัน = ว่าง)
    $egpCol = intval($db->GetDataBySQL("select case when COL_LENGTH('NMU_ERP.dbo.sp_tor_period_bill_receive', 'c_egp_no') is null then 0 else 1 end", array())) === 1
        ? ", c_egp_no" : ", cast(null as varchar(50)) as c_egp_no";
    $sqlMain = "select sp_tor_period_bill_receive_id, sp_tor_period_bill_id
                    , (select top 1 pb.i_period from NMU_ERP.dbo.sp_tor_period_bill pb where pb.sp_tor_period_bill_id = sp_tor_period_bill_receive.sp_tor_period_bill_id) as i_period
                    , c_receive_code
                    , convert(varchar, d_receive_date, 120) as d_receive_date
                    , c_detail, f_amt, c_ir_code
                    , convert(varchar, d_ir_issue, 120) as d_ir_issue
                    , c_ap_code
                    , convert(varchar, d_ap_issue, 120) as d_ap_issue
                    , c_erp_stock_code {$egpCol}
                    , draft_f_total_vat, draft_b_vat, draft_f_vat_percent
                    , draft_b_wht, draft_f_wht_percent, draft_f_penalty
                    , draft_b_guarantee, draft_f_guarantee_percent, draft_f_other
                    , draft_f_vat_amt, draft_f_wht_amt
                    , i_budget_year, c_overlap
                    , b_ir_confirm, b_ap_unlock
                from NMU_ERP.dbo.sp_tor_period_bill_receive
                where i_enabled = 1 and (sp_tor_period_bill_id = ?
                    or c_ir_code in (select r9.c_ir_code from NMU_ERP.dbo.sp_tor_period_bill_receive r9
                                     where r9.sp_tor_period_bill_id = ? and r9.i_enabled = 1 and r9.c_ir_code is not null))
                order by sp_tor_period_bill_receive_id";

    $stmt = $db->QueryParam($sqlMain, $arrParam);
    while ($row = $db->Fetch($stmt)) {
        ${$root}[] = array(
            "id" => intval($row["sp_tor_period_bill_receive_id"]),
            "sp_tor_period_bill_id" => intval($row["sp_tor_period_bill_id"]),
            "i_period" => intval($row["i_period"]),
            "c_receive_code" => $row["c_receive_code"],
            "d_receive_date" => empty($row["d_receive_date"]) ? "" : $date->extDateBuddha($row["d_receive_date"]),
            "c_detail" => $row["c_detail"],
            "f_amt" => is_null($row["f_amt"]) ? "" : number_format($row["f_amt"], 2),
            "c_ir_code" => $row["c_ir_code"],
            "d_ir_issue" => empty($row["d_ir_issue"]) ? "" : $date->extDateBuddha($row["d_ir_issue"]),
            "c_ap_code" => $row["c_ap_code"],
            "d_ap_issue" => empty($row["d_ap_issue"]) ? "" : $date->extDateBuddha($row["d_ap_issue"]),
            "c_erp_stock_code" => $row["c_erp_stock_code"],
            "c_egp_no" => $row["c_egp_no"],
            "i_budget_year" => empty($row["i_budget_year"]) ? "" : intval($row["i_budget_year"]) + 543,
            "c_overlap" => $row["c_overlap"] ?? "",
            "draft_f_total_vat" => is_null($row["draft_f_total_vat"]) ? "" : number_format($row["draft_f_total_vat"], 2),
            "draft_b_vat" => intval($row["draft_b_vat"]),
            "draft_f_vat_percent" => $row["draft_f_vat_percent"],
            "draft_b_wht" => intval($row["draft_b_wht"]),
            "draft_f_wht_percent" => $row["draft_f_wht_percent"],
            "draft_f_penalty" => is_null($row["draft_f_penalty"]) ? "" : number_format($row["draft_f_penalty"], 2),
            "draft_b_guarantee" => intval($row["draft_b_guarantee"]),
            "draft_f_guarantee_percent" => $row["draft_f_guarantee_percent"],
            "draft_f_other" => is_null($row["draft_f_other"]) ? "" : number_format($row["draft_f_other"], 2),
            // ไม่ใส่จุลภาคหลักพัน - ค่าถูกเติมลง NumberField ตรงๆ (parseFloat อ่าน "1,070.00" ได้แค่ 1)
            "draft_f_vat_amt" => is_null($row["draft_f_vat_amt"]) ? "" : number_format($row["draft_f_vat_amt"], 2, ".", ""),
            "draft_f_wht_amt" => is_null($row["draft_f_wht_amt"]) ? "" : number_format($row["draft_f_wht_amt"], 2, ".", ""),
            // กด "ยืนยันยอด" ของเลข IR นี้แล้ว (ดู mode CONFIRM_IR)
            "b_ir_confirm" => intval($row["b_ir_confirm"]),
            // ผู้ดูแลระบบปลดล็อก IR ที่ออกเลขตรวจรับแล้วให้แก้ได้ (ดู mode UNLOCK_AP)
            "b_ap_unlock" => intval($row["b_ap_unlock"]),
        );
    }
    echo json_encode(array($root => ${$root}));
    exit();
} else if ($type == "medsup_period_bill_receive_pool") {
    // [ผู้ใช้ขอ] รายการรับของที่ "ยังไม่ออกเลข IR" ของทุกงวดในสัญญาเดียวกัน (หน่วยงานเดียวกัน) กับงวดที่เปิดอยู่
    // ใช้ติ๊กรวมข้ามงวดเพื่อออกเลข IR เดียว (-> AP/ใบเบิกเดียว) เช่น สัญญา 2 งวดที่เบิกใบเดียว
    $poolBillId = intval($_REQUEST['sp_tor_period_bill_id'] ?? 0);
    $egpColPool = intval($db->GetDataBySQL("select case when COL_LENGTH('NMU_ERP.dbo.sp_tor_period_bill_receive', 'c_egp_no') is null then 0 else 1 end", array())) === 1
        ? ", r.c_egp_no" : ", cast(null as varchar(50)) as c_egp_no";
    $sqlPool = "select r.sp_tor_period_bill_receive_id, r.sp_tor_period_bill_id, g.i_period
                    , r.c_receive_code, convert(varchar, r.d_receive_date, 120) as d_receive_date
                    , r.c_detail, r.f_amt {$egpColPool}
                from NMU_ERP.dbo.sp_tor_period_bill cur
                inner join NMU_ERP.dbo.sp_tor_period_bill g
                    on g.c_contract_code = cur.c_contract_code and g.i_enabled = 1
                    and isnull(g.c_ap_dept_type, 'APMSD') = isnull(cur.c_ap_dept_type, 'APMSD')
                inner join NMU_ERP.dbo.sp_tor_period_bill_receive r
                    on r.sp_tor_period_bill_id = g.sp_tor_period_bill_id and r.i_enabled = 1 and r.c_ir_code is null
                where cur.sp_tor_period_bill_id = ? " . medsupOwnFilter("g", false) . "
                order by g.i_period, r.sp_tor_period_bill_receive_id";
    $stmt = $db->QueryParam($sqlPool, array($poolBillId));
    while ($row = $db->Fetch($stmt)) {
        ${$root}[] = array(
            "id" => intval($row["sp_tor_period_bill_receive_id"]),
            "sp_tor_period_bill_id" => intval($row["sp_tor_period_bill_id"]),
            "i_period" => intval($row["i_period"]),
            "c_receive_code" => $row["c_receive_code"],
            "d_receive_date" => empty($row["d_receive_date"]) ? "" : $date->extDateBuddha($row["d_receive_date"]),
            "c_detail" => $row["c_detail"],
            "f_amt" => is_null($row["f_amt"]) ? "" : number_format($row["f_amt"], 2),
            "c_egp_no" => $row["c_egp_no"],
        );
    }
    echo json_encode(array($root => ${$root}));
    exit();
} else if ($type == "medsup_whoami") {
    // ผู้ใช้ปัจจุบันเป็นผู้ดูแลระบบไหม - ใช้ซ่อน/แสดงเมนู "ปลดล็อกเลขตรวจรับ (Admin)" ที่ ST00095
    // (เซิร์ฟเวอร์เช็คสิทธิ์ซ้ำเสมอใน mode UNLOCK_AP)
    echo json_encode(array("is_admin" => medsupIsAdmin()));
    exit();
} else if ($type == "medsup_ir_pending_ap") {
    // ================= รายการที่ออกเลข IR แล้ว (เมนู "ตรวจรับ (เวชภัณฑ์)") ================= //
    // 1 แถว = 1 เลข IR (รวมยอด/จำนวนรายการของทุกแถวย่อยที่แชร์เลข IR เดียวกันเข้าด้วยกัน)
    // แสดงทั้งที่ยังไม่ออกเลข AP และออกไปแล้ว (ผู้ใช้ต้องการเห็นรายการที่ออกเลข AP ไป
    // แล้วในหน้านี้ด้วย ไม่ให้หายไปจากคิว - เดิมกรอง c_ap_code is null ออกไปเลย) คอลัมน์
    // "เลข AP"/"วันที่ออกเลข AP" ในกริดจะโชว์ค่าจริงถ้าออกไปแล้ว หรือว่างถ้ายังไม่ออก
    $wh = " and r.c_ir_code is not null and r.i_enabled = 1";
    // [ผู้ใช้ยืนยัน] เลข IR ขึ้นหน้านี้ได้ก็ต่อเมื่อกด "ยืนยันยอด" ที่ ST00095 แล้ว (ทุกแถวของ
    // IR b_ir_confirm = 1 - แถวที่เพิ่ง merge เข้ามา/ถูกล้างสถานะหลังแก้ยอด ทำให้ IR หลุดไปจน
    // กว่าจะยืนยันใหม่) ยกเว้น IR ที่ออกเลข AP ไปแล้ว ให้ขึ้นเสมอ (ไม่ให้หายจากประวัติ)
    $wh .= " and (r.c_ap_code is not null or not exists (select 1 from NMU_ERP.dbo.sp_tor_period_bill_receive rc
                where rc.c_ir_code = r.c_ir_code and rc.i_enabled = 1 and isnull(rc.b_ir_confirm, 0) = 0))";
    $wh .= medsupOwnFilter("g", true); // ตรวจรับ: เภสัช = ของ IR ที่ตัวเองยืนยันยอด / ฝ่ายอื่นของใครของมัน (admin เห็นทั้งหมด)
    // ค้นหาโดยเลขที่สัญญา (ค่าเริ่มต้น) หรือฟิลด์อื่นตามที่เลือกใน "ค้นหาโดย" - เผื่อ
    // ความเข้ากันได้แบบเดิม (SEARCH + c_contract_code) ให้ยังใช้ได้เหมือนเดิมด้วย
    // หมายเหตุ: ST0013 มี "เลขที่ตรวจรับ"/"เลขที่ใบเบิก" ในตัวเลือกนี้ด้วย แต่เมนูนี้ไม่มี
    // แนวคิดที่ตรงกัน (ไม่ออกเลขตรวจรับ/ไม่มีเลขที่ใบเบิกแยก) จึงไม่มีในนี้
    $searchByColumns = array(
        'c_contract_code' => 'g.c_contract_code',
        'c_ir_code' => 'r.c_ir_code',
        'c_ap_code' => 'r.c_ap_code', // เลขตรวจรับ (AP) เช่น 50-APMSD-2569-000003
        'c_creditor_name' => 'g.c_creditor_name',
        'c_tax_number_imp' => 'g.c_tax_number_imp',
        'c_overlap' => null, // จัดการแยกด้านล่าง (ต้องเช็ค 3 คอลัมน์)
    );
    $searchBy = $_REQUEST['search_by'] ?? 'c_contract_code';
    $searchText = $_REQUEST['search_text'] ?? ($_REQUEST['c_contract_code'] ?? '');
    if (!empty($searchText)) {
        $searchTextEsc = str_replace("'", "''", $searchText);
        if ($searchBy === 'c_overlap') {
            $wh .= " and (g.c_overlap like '%{$searchTextEsc}%' or g.c_overlap2 like '%{$searchTextEsc}%' or g.c_overlap3 like '%{$searchTextEsc}%')";
        } else {
            $col = $searchByColumns[$searchBy] ?? 'g.c_contract_code';
            $wh .= " and {$col} like '%{$searchTextEsc}%'";
        }
    }
    if (!empty($_REQUEST['c_ap_dept_type'])) {
        $wh .= " and isnull(g.c_ap_dept_type, 'APMSD') = '" . str_replace("'", "''", $_REQUEST['c_ap_dept_type']) . "'";
    }
    if (!empty($_REQUEST['i_budget_year'])) {
        // ฟิลด์ค้นหารับเป็น พ.ศ. ตามที่แสดงในกริด - แปลงกลับเป็น ค.ศ. ก่อนเทียบกับ
        // g.i_budget_year ที่เก็บเป็น ค.ศ.
        // IR ที่ใช้ใบกันเหลื่อม ปีงบประมาณของเอกสาร = ปีงบ (1 ต.ค.) ของวันที่ออกเลข IR (ปีที่ใช้เงินเป็นปีของใบกัน
        // ดูตัวกรอง "ปีที่ใช้ประมาณ") ส่วนที่ไม่ใช่กันเหลื่อมใช้ปีงบของสัญญาเหมือนเดิม
        // [ผู้ใช้ยืนยัน] ทุก IR (ใช้ใบกันและไม่ใช้) ใช้ปีงบของวันที่ออกเลข IR เหมือนกัน ไม่งั้น IR ของสัญญาปีงบเก่าจะหายเมื่อหน้าเปิดมาที่ปีปัจจุบัน
        // เภสัช (APF) ใช้ปีงบของวันที่ออกเลข IR กับทุก IR - เวชภัณฑ์/พัสดุคงกฎเดิม (ใช้ใบกัน = ปีของวันที่ออก IR / ไม่ใช้ใบกัน = ปีงบของสัญญา)
        $wh .= " and (case when g.c_ap_dept_type = 'APF' or isnull(g.c_overlap,'') <> '' or isnull(g.c_overlap2,'') <> '' or isnull(g.c_overlap3,'') <> ''"
            . " then year(dateadd(month, 3, r.d_ir_issue)) else g.i_budget_year end) = " . (intval($_REQUEST['i_budget_year']) - 543);
    }
    if (!empty($_REQUEST['c_fund_source'])) {
        $wh .= " and g.c_fund_source_dtl = '" . str_replace("'", "''", $_REQUEST['c_fund_source']) . "'";
    }
    if (!empty($_REQUEST['c_contract_type'])) {
        $wh .= " and g.c_contract_type = '" . str_replace("'", "''", $_REQUEST['c_contract_type']) . "'";
    }
    if (isset($_REQUEST['i_reserved']) && $_REQUEST['i_reserved'] !== '') {
        // สถานะการจอง (AP-API) ต่อแหล่งเงิน - ไม่ว่างช่องใดช่องหนึ่งใน 3 แหล่งเงิน = จองแล้ว
        $wh .= $_REQUEST['i_reserved'] == '1'
            ? " and (g.bg_reserve_money_id is not null or g.bg_reserve_money_id2 is not null or g.bg_reserve_money_id3 is not null)"
            : " and g.bg_reserve_money_id is null and g.bg_reserve_money_id2 is null and g.bg_reserve_money_id3 is null";
    }
    if (isset($_REQUEST['i_checking_ready']) && $_REQUEST['i_checking_ready'] !== '') {
        $wh .= $_REQUEST['i_checking_ready'] == '1'
            ? " and exists (select 1 from NMU_ERP.dbo.sp_tor_period_bill_checking c2 where c2.c_ir_code = r.c_ir_code and c2.i_enabled = 1 and c2.d_checking is not null)"
            : " and not exists (select 1 from NMU_ERP.dbo.sp_tor_period_bill_checking c2 where c2.c_ir_code = r.c_ir_code and c2.i_enabled = 1 and c2.d_checking is not null)";
    }
    if (!empty($_REQUEST['i_budget_year_use'])) {
        $wh .= " and exists (select 1 from NMU_ERP.dbo.sp_tor_period_bill_checking c3 where c3.c_ir_code = r.c_ir_code and c3.i_enabled = 1 and c3.i_budget_year_use = " . intval($_REQUEST['i_budget_year_use']) . ")";
    }
    if (!empty($_REQUEST['own_only'])) {
        $wh .= " and r.dc_user_update_id = " . intval($_SESSION["user_id"] ?? 0);
    }

    // คอลัมน์ c_code_ref/po_working_hdr_id (ใบเบิก EIS) มาจากสคริปต์ sp_tor_period_bill_checking_withdraw.sql ซึ่งหายได้เมื่อ
    // restore ฐานข้อมูล - ถ้าไม่มีคอลัมน์ให้แสดงว่างแทน (ไม่ให้ทั้งรายการล่มเงียบๆ) แล้วค่อยรันสคริปต์ให้ครบ
    $hasWdCols = $db->GetDataBySQL("select case when col_length('NMU_ERP.dbo.sp_tor_period_bill_checking', 'c_code_ref') is not null
                                          and col_length('NMU_ERP.dbo.sp_tor_period_bill_checking', 'po_working_hdr_id') is not null then 1 else 0 end", array());
    $wdCodeRefSql = intval($hasWdCols) ? "max(chk.c_code_ref)" : "cast(null as nvarchar(50))";
    $wdHdrIdSql = intval($hasWdCols) ? "max(chk.po_working_hdr_id)" : "cast(null as bigint)";

    // Allow the list to load before the source-column migration is applied.
    $inputTypeSql = intval($db->GetDataBySQL("SELECT COL_LENGTH('NMU_ERP.dbo.sp_tor_period_bill_receive', 'i_input_type')", array())) > 0
        ? "max(isnull(r.i_input_type, 0))" : "0";

    $sqlTempTable = "select r.c_ir_code
                     , row_number() over (order by max(r.d_ir_issue) desc) as row
                     from NMU_ERP.dbo.sp_tor_period_bill_receive r
                     inner join NMU_ERP.dbo.sp_tor_period_bill g on g.sp_tor_period_bill_id = r.sp_tor_period_bill_id
                     where 1=1 {$wh}
                     group by r.c_ir_code";

    $arrParam[] = $start;
    $arrParam[] = $limit;
    $sqlMain = "select a.row
                    , r.c_ir_code
                    , max(r.sp_tor_period_bill_id) as sp_tor_period_bill_id
                    , max(g.c_contract_code) as c_contract_code
                    , max(g.c_project_name) as c_project_name
                    , max(g.c_expense_name) as c_expense_name
                    , max(g.i_period) as i_period
                    , max(case when r.i_budget_year is not null then r.i_budget_year else g.i_budget_year end) as i_budget_year
                    , max(g.c_ap_dept_type) as c_ap_dept_type
                    , {$inputTypeSql} as i_input_type
                    , max(case when r.i_budget_year is not null then r.c_overlap else g.c_overlap end) as c_overlap
                    , max(case when r.i_budget_year is not null then (case when r.c_overlap like '[0-9][0-9]-%' then 1957 + cast(left(r.c_overlap, 2) as int) else null end) else g.i_budget_year_overlap end) as i_budget_year_overlap
                    , max(g.c_overlap2) as c_overlap2
                    , max(g.i_budget_year_overlap2) as i_budget_year_overlap2
                    , max(g.c_overlap3) as c_overlap3
                    , max(g.i_budget_year_overlap3) as i_budget_year_overlap3
                    , count(*) as n_lines
                    , sum(r.f_amt) as f_total_amt
                    , convert(varchar, max(r.d_receive_date), 120) as d_receive_date_last
                    , convert(varchar, max(r.d_ir_issue), 120) as d_ir_issue
                    , max(r.c_ap_code) as c_ap_code
                    , convert(varchar, max(r.d_ap_issue), 120) as d_ap_issue
                    , (select top 1 c_full_name from dbo.dc_user where dc_user_id = max(r.dc_user_update_id)) as c_create_name
                    -- กรอกรายละเอียดตรวจรับ (รายการส่งเบิก) ครบหรือยัง - เงื่อนไขก่อน
                    -- ออกเลข AP ได้ (ดู mnMedSupPeriodBillReceiveController.php mode
                    -- SAVE_CHECKING/ISSUE_AP)
                    , max(case when chk.d_checking is not null then 1 else 0 end) as i_checking_ready
                    , max(chk.c_disburse_detail) as c_disburse_detail
                    , max(chk.sp_tor_period_bill_checking_id) as chk_id
                    , convert(varchar, max(chk.d_checking), 120) as d_checking
                    -- เลขที่ใบขอเบิก (D...) ที่ EIS ออกให้ - EIS เขียนกลับตอนบันทึกใบเบิก (po/api/mn_poReg.php)
                    -- ต้องมีคอลัมน์จาก dc/scriptBaseUpdate/sp_tor_period_bill_checking_withdraw.sql
                    , {$wdCodeRefSql} as c_code_ref
                    , {$wdHdrIdSql} as po_working_hdr_id
                "
                . " from ({$sqlTempTable}) a "
                . " inner join NMU_ERP.dbo.sp_tor_period_bill_receive r on r.c_ir_code = a.c_ir_code and r.i_enabled = 1"
                . " inner join NMU_ERP.dbo.sp_tor_period_bill g on g.sp_tor_period_bill_id = r.sp_tor_period_bill_id"
                . " left join NMU_ERP.dbo.sp_tor_period_bill_checking chk on chk.c_ir_code = r.c_ir_code and chk.i_enabled = 1"
                . " where a.row > ? and a.row <= ?"
                . " group by a.row, r.c_ir_code"
                . " order by a.row";

    $stmt = $db->QueryParam($sqlMain, $arrParam);
    while ($row = $db->Fetch($stmt)) {
        $temp = array(
            // JsonStore idProperty ใช้ c_ir_code ตรงๆ ได้เลย (เป็น string unique อยู่แล้ว
            // ไม่มี id เชิงตัวเลขระดับกลุ่มจริงๆ ในฐานข้อมูล)
            "id" => $row["c_ir_code"],
            "c_ir_code" => $row["c_ir_code"],
            "sp_tor_period_bill_id" => intval($row["sp_tor_period_bill_id"]),
            "c_contract_code" => $row["c_contract_code"],
            "c_project_name" => $row["c_project_name"],
            "c_expense_name" => $row["c_expense_name"],
            "i_period" => intval($row["i_period"]),
            // ใช้ใบกันเหลื่อม = ปีงบประมาณของเอกสารเป็นปีงบของวันที่ออกเลข IR (ปีของใบกันดู i_budget_year_overlap)
            "i_budget_year" => (!empty($row["c_overlap"]) || !empty($row["c_overlap2"]) || !empty($row["c_overlap3"]) || $row["c_ap_dept_type"] === "APF") && !empty($row["d_ir_issue"])
                ? (intval(date("Y", strtotime($row["d_ir_issue"]))) + (intval(date("n", strtotime($row["d_ir_issue"]))) >= 10 ? 1 : 0) + 543)
                : (empty($row["i_budget_year"]) ? "" : intval($row["i_budget_year"]) + 543),
            "i_input_type" => intval($row["i_input_type"] ?? 0),
            "c_ap_dept_type" => empty($row["c_ap_dept_type"]) ? "APMSD" : $row["c_ap_dept_type"],
            // เลขที่ใบกันเหลื่อม/ปีงบประมาณของใบกันเหลื่อม (ถ้ามี) - เอาไว้ให้ฟอร์ม
            // "รายละเอียดตรวจรับ" เปลี่ยนช่อง "ใช้เงินปีงบประมาณ" ให้ตรงกับที่บันทึกไว้
            // จริงตอนบันทึกรายละเอียดสัญญา (มีได้สูงสุด 3 แหล่งเงิน เอาแหล่งแรกที่มีค่า)
            // i_budget_year_overlap[n] เก็บเป็น ค.ศ. เหมือน i_budget_year หลัก - แปลงเป็น
            // พ.ศ. ก่อนส่งออก (จุดนี้เท่านั้น - ไม่แตะ query "medsup_period_bill" เดิมที่
            // ใช้ค่า ค.ศ. ดิบภายในของมันเอง)
            "c_overlap" => $row["c_overlap"],
            "i_budget_year_overlap" => empty($row["i_budget_year_overlap"]) ? "" : intval($row["i_budget_year_overlap"]) + 543,
            "c_overlap2" => $row["c_overlap2"],
            "i_budget_year_overlap2" => empty($row["i_budget_year_overlap2"]) ? "" : intval($row["i_budget_year_overlap2"]) + 543,
            "c_overlap3" => $row["c_overlap3"],
            "i_budget_year_overlap3" => empty($row["i_budget_year_overlap3"]) ? "" : intval($row["i_budget_year_overlap3"]) + 543,
            "n_lines" => intval($row["n_lines"]),
            // ออกเลข AP แล้วและมีรายการส่งเบิกบันทึกไว้ - โชว์รายการส่งเบิกแทน "N รายการ"
            // (ตามที่ผู้ใช้ระบุ) ถ้ายังไม่ออกเลข AP ยังคงโชว์ "N รายการ" ที่มาจาก IR ดิบ
            // เหมือนเดิม
            "c_detail" => (!empty($row["c_ap_code"]) && !empty($row["c_disburse_detail"]))
                ? $row["c_disburse_detail"]
                : $row["n_lines"] . " รายการ",
            "f_total_amt" => number_format($row["f_total_amt"], 2),
            "d_receive_date_last" => empty($row["d_receive_date_last"]) ? "" : $date->extDateBuddha($row["d_receive_date_last"]),
            "d_ir_issue" => empty($row["d_ir_issue"]) ? "" : $date->extDateBuddha($row["d_ir_issue"]),
            "c_create_name" => $row["c_create_name"],
            "i_checking_ready" => intval($row["i_checking_ready"]),
            "d_checking" => empty($row["d_checking"]) ? "" : $date->extDateBuddha($row["d_checking"]),
            "chk_id" => intval($row["chk_id"]), // sp_tor_period_bill_checking_id - ใช้เปิดใบขอเบิก (ร่าง) PDF ของ EIS
            "c_code_ref" => $row["c_code_ref"],
            "po_working_hdr_id" => intval($row["po_working_hdr_id"]),
            // แสดงเลข AP จริงถ้าออกไปแล้ว (แถวนี้ไม่ได้ถูกกรองออกจากกริดอีกต่อไปหลังออก
            // เลข AP - ผู้ใช้ต้องการให้ยังเห็นรายการที่ทำเสร็จแล้วค้างอยู่ในหน้านี้ด้วย)
            "c_ap_code" => $row["c_ap_code"],
            "d_ap_issue" => empty($row["d_ap_issue"]) ? "" : $date->extDateBuddha($row["d_ap_issue"]),
        );
        ${$root}[] = $temp;
    }

    // [ผู้ใช้ขอ] สถานะใบเบิก (D...) ใน EIS: หักงบประมาณแล้วหรือยัง + ทักท้วงฏีกา + เอกสารทักท้วง (อ่านอย่างเดียว)
    // ถ้าอ่านฝั่ง EIS ไม่ได้ ให้ข้าม (กริดยังแสดงปกติ ไม่มีสถานะ)
    $wdCodes = array();
    foreach (${$root} as $tmpRow) {
        if (!empty($tmpRow["c_code_ref"])) {
            $wdCodes[] = $tmpRow["c_code_ref"];
        }
    }
    if (!empty($wdCodes)) {
        include_once(__DIR__ . "/medsupWdStatus.php");
        try {
            $wdMap = medsupWdStatusMap($db, $date, $wdCodes);
        } catch (Throwable $e) {
            $wdMap = array();
        }
        foreach (${$root} as $i => $tmpRow) {
            $info = $wdMap[$tmpRow["c_code_ref"] ?? ""] ?? null;
            ${$root}[$i]["wd_status"] = $info ? $info["wd_status"] : 0;
            ${$root}[$i]["wd_status_text"] = $info ? $info["wd_status_text"] : "";
            ${$root}[$i]["b_wd_deducted"] = $info ? $info["b_wd_deducted"] : 0;
            ${$root}[$i]["b_wd_protest_now"] = $info ? $info["b_wd_protest_now"] : 0;
            ${$root}[$i]["b_wd_cancelled"] = $info ? $info["b_wd_cancelled"] : 0;
            ${$root}[$i]["protests"] = $info ? $info["protests"] : array();
        }
    }

    $sqlCount = "select count(*) as totalCount from ({$sqlTempTable}) a";
    $totalCount = $db->GetDataBySQL($sqlCount, array());
    echo json_encode(array("totalCount" => $totalCount, $root => ${$root}));
    exit();
} else if ($type == "medsup_ap_filter_lookup") {
    // ================= ตัวเลือกของแถบค้นหา/กรองในเมนู "ตรวจรับ (เวชภัณฑ์)" ================= //
    // ดึงค่าที่มีอยู่จริงในข้อมูล (ไม่ใช่ master list กลาง) มาให้เลือกกรอง: แหล่งเงิน,
    // ปีงบประมาณ (ของสัญญา), ปีที่ใช้ประมาณ (ที่เคยกรอกไว้ในฟอร์มตรวจรับ)
    $fundSources = array();
    $stmtFund = $db->QueryParam(
        "select distinct c_fund_source_dtl from NMU_ERP.dbo.sp_tor_period_bill
         where dc_cost_id = 82 and i_enabled = 1 and c_fund_source_dtl is not null and ltrim(rtrim(c_fund_source_dtl)) <> ''
         order by c_fund_source_dtl",
        array()
    );
    while ($rowFund = $db->Fetch($stmtFund)) {
        $fundSources[] = $rowFund["c_fund_source_dtl"];
    }

    $budgetYears = array();
    $stmtYear = $db->QueryParam(
        "select distinct i_budget_year from NMU_ERP.dbo.sp_tor_period_bill
         where dc_cost_id = 82 and i_enabled = 1 and i_budget_year is not null
         order by i_budget_year desc",
        array()
    );
    while ($rowYear = $db->Fetch($stmtYear)) {
        $budgetYears[] = intval($rowYear["i_budget_year"]) + 543;
    }

    $budgetYearsUse = array();
    $stmtYearUse = $db->QueryParam(
        "select distinct i_budget_year_use from NMU_ERP.dbo.sp_tor_period_bill_checking
         where i_enabled = 1 and i_budget_year_use is not null
         order by i_budget_year_use desc",
        array()
    );
    while ($rowYearUse = $db->Fetch($stmtYearUse)) {
        $budgetYearsUse[] = intval($rowYearUse["i_budget_year_use"]);
    }

    echo json_encode(array(
        "fund_sources" => $fundSources,
        "budget_years" => $budgetYears,
        "budget_years_use" => $budgetYearsUse,
    ));
    exit();
} else if ($type == "medsup_receive_by_ir") {
    // ================= รายการย่อยจริงภายใต้เลข IR หนึ่งๆ (ดับเบิลคลิกดูรายละเอียด) ================= //
    // ใช้กับเมนู "ตรวจรับ (เวชภัณฑ์)" - อ่านอย่างเดียว (แก้ไข/ลบรายการย่อยทำที่เมนู
    // "ส่งมอบงาน (เวชภัณฑ์)" เท่านั้น)
    $arrParam[] = $_REQUEST['c_ir_code'] ?? null;
    $sqlMain = "select sp_tor_period_bill_receive_id, c_receive_code
                    , convert(varchar, d_receive_date, 120) as d_receive_date
                    , c_detail, f_amt
                from NMU_ERP.dbo.sp_tor_period_bill_receive
                where c_ir_code = ? and i_enabled = 1
                order by sp_tor_period_bill_receive_id";
    $stmt = $db->QueryParam($sqlMain, $arrParam);
    while ($row = $db->Fetch($stmt)) {
        ${$root}[] = array(
            "id" => intval($row["sp_tor_period_bill_receive_id"]),
            "c_receive_code" => $row["c_receive_code"],
            "d_receive_date" => empty($row["d_receive_date"]) ? "" : $date->extDateBuddha($row["d_receive_date"]),
            "c_detail" => $row["c_detail"],
            "f_amt" => is_null($row["f_amt"]) ? "" : number_format($row["f_amt"], 2),
        );
    }
    echo json_encode(array($root => ${$root}));
    exit();
} else if ($type == "medsup_checking_by_ir") {
    // ================= รายละเอียดตรวจรับที่เคยบันทึกไว้ของเลข IR หนึ่งๆ (ถ้ามี) ================= //
    // ใช้เปิดฟอร์ม "รายละเอียดตรวจรับ" ที่เมนู "ตรวจรับ (เวชภัณฑ์)" - ไม่มีแถวคืนค่า
    // แปลว่ายังไม่เคยกรอก (ฟอร์มฝั่ง JS จะเติมค่าเริ่มต้นเอาเอง)
    $arrParam[] = $_REQUEST['c_ir_code'] ?? null;
    $sqlMain = "select c_ir_code
                    , convert(varchar, d_doc_complete, 120) as d_doc_complete
                    , convert(varchar, d_checking, 120) as d_checking
                    , c_egp_no, c_disburse_detail, i_budget_year_use
                    , f_total_vat, b_vat, f_vat_percent, f_before_vat, f_vat_amt, f_request_amt
                    , b_wht, f_wht_percent, f_wht_amt, f_penalty
                    , b_guarantee, f_guarantee_percent, f_guarantee_amt, f_other, f_pay_amt
                    , dc_cost_responsible_id, dc_cost_owner_id
                    , c_overlap_no, i_budget_year_ref, c_item_name
                from NMU_ERP.dbo.sp_tor_period_bill_checking
                where c_ir_code = ? and i_enabled = 1";
    $stmt = $db->QueryParam($sqlMain, $arrParam);
    $row = $db->Fetch($stmt);
    // เลขคุมตรวจรับ EGP ที่นำเข้าจากไฟล์ (เก็บที่รายการรับของ sp_tor_period_bill_receive.c_egp_no)
    // ฟอร์มใช้เติมช่อง "เลขที่ EGP" ให้อัตโนมัติ - ยังไม่รัน sp_tor_period_bill_receive_egp_no.sql = ว่าง
    $egpImport = "";
    if (intval($db->GetDataBySQL("select case when COL_LENGTH('NMU_ERP.dbo.sp_tor_period_bill_receive', 'c_egp_no') is null then 0 else 1 end", array())) === 1) {
        $egpImport = strval($db->GetDataBySQL(
            "select top 1 c_egp_no from NMU_ERP.dbo.sp_tor_period_bill_receive
             where c_ir_code = ? and i_enabled = 1 and isnull(c_egp_no, '') <> ''
             order by sp_tor_period_bill_receive_id", array($_REQUEST['c_ir_code'] ?? null)));
    }
    if ($row) {
        ${$root}[] = array(
            "c_egp_no_import" => $egpImport,
            "c_ir_code" => $row["c_ir_code"],
            "d_doc_complete" => empty($row["d_doc_complete"]) ? "" : $date->extDateBuddha($row["d_doc_complete"]),
            "d_checking" => empty($row["d_checking"]) ? "" : $date->extDateBuddha($row["d_checking"]),
            "c_egp_no" => $row["c_egp_no"],
            "c_disburse_detail" => $row["c_disburse_detail"],
            // เก็บเป็น พ.ศ. ตรงๆ ตามที่ผู้ใช้เลือก (ไม่แปลง ค.ศ.<->พ.ศ. ต่างจาก
            // sp_tor_period_bill.i_budget_year ที่เก็บเป็น ค.ศ.)
            "i_budget_year_use" => empty($row["i_budget_year_use"]) ? "" : intval($row["i_budget_year_use"]),
            "f_total_vat" => is_null($row["f_total_vat"]) ? "" : number_format($row["f_total_vat"], 2),
            "b_vat" => intval($row["b_vat"]),
            "f_vat_percent" => $row["f_vat_percent"],
            // ค่า VAT จริงที่บันทึกไว้ (อาจเป็นค่าที่ user แก้ไขเองทับค่าที่คำนวณได้จาก % ก็
            // ได้ - ดึงมาเติมตรงๆ แทนที่จะคำนวณใหม่จาก % เสมอ เผื่อ user เคยแก้ไขเองไว้)
            "f_vat_amt" => is_null($row["f_vat_amt"]) ? "" : number_format($row["f_vat_amt"], 2),
            "f_wht_percent" => $row["f_wht_percent"],
            // ค่าภาษีหัก ณ ที่จ่ายจริงที่บันทึกไว้ (อาจเป็นค่าที่ user แก้ไขเองทับค่าที่
            // คำนวณได้จาก % ก็ได้) - ดึงมาเติมตรงๆ เช่นเดียวกับ f_vat_amt
            "f_wht_amt" => is_null($row["f_wht_amt"]) ? "" : number_format($row["f_wht_amt"], 2),
            "b_wht" => intval($row["b_wht"]),
            "f_penalty" => is_null($row["f_penalty"]) ? "0.00" : number_format($row["f_penalty"], 2),
            "b_guarantee" => intval($row["b_guarantee"]),
            "f_guarantee_percent" => $row["f_guarantee_percent"],
            "f_other" => is_null($row["f_other"]) ? "0.00" : number_format($row["f_other"], 2),
            "dc_cost_responsible_id" => intval($row["dc_cost_responsible_id"]),
            "dc_cost_owner_id" => intval($row["dc_cost_owner_id"]),
            "c_overlap_no" => $row["c_overlap_no"],
            "i_budget_year_ref" => empty($row["i_budget_year_ref"]) ? "" : intval($row["i_budget_year_ref"]),
            "c_item_name" => $row["c_item_name"],
        );
    } else {
        // ยังไม่เคยบันทึกรายละเอียดตรวจรับจริงเลย - ใช้ "ร่าง" VAT ที่กรอกไว้ที่เมนู
        // "ส่งมอบงาน (เวชภัณฑ์)" (ST00095 - ดู mode SAVE_VAT_DRAFT) ร่างเก็บแยกรายการ
        // (ผู้ใช้ยืนยัน) ยอดของเลข IR = ผลรวมทุกรายการใน IR นี้ (medsupIrMoney) ฟอร์มฝั่ง
        // JS รับ response รูปแบบเดียวกับตอนเจอ checking จริง - ไม่มีรายการไหนมีร่างเลย
        // ไม่คืนแถว (JS คิดค่าเริ่มต้นจาก % เอง)
        $m = medsupIrMoney($db, $_REQUEST['c_ir_code'] ?? null);
        if ($m !== null && $m["has_draft"]) {
            ${$root}[] = array(
                "c_egp_no_import" => $egpImport,
                "c_ir_code" => $_REQUEST['c_ir_code'] ?? null,
                "f_total_vat" => number_format($m["f_total_vat"], 2, ".", ""),
                "b_vat" => intval($m["b_vat"]),
                "f_vat_percent" => $m["f_vat_percent"],
                "b_wht" => intval($m["b_wht"]),
                "f_wht_percent" => $m["f_wht_percent"],
                "f_penalty" => number_format($m["f_penalty"], 2, ".", ""),
                "b_guarantee" => intval($m["b_guarantee"]),
                "f_guarantee_percent" => $m["f_guarantee_percent"],
                "f_other" => number_format($m["f_other"], 2, ".", ""),
                "f_vat_amt" => number_format($m["f_vat_amt"], 2, ".", ""),
                "f_wht_amt" => number_format($m["f_wht_amt"], 2, ".", ""),
            );
        }
    }
    // เตือนล่วงหน้าตั้งแต่เปิดฟอร์มตรวจรับ ถ้ายอดเงินของ IR ยังไม่ผ่านเงื่อนไขออกเลข AP
    // (เงื่อนไขเดียวกับที่เช็คจริงตอนบันทึก - ดู medsupIrVatCheck) "" = ผ่าน
    $irForCheck = $_REQUEST['c_ir_code'] ?? null;
    if ($row) {
        $vatWarning = medsupIrVatCheck($db, $irForCheck, $row["f_total_vat"] ?? 0, $row["f_vat_amt"] ?? 0, $row["f_wht_amt"] ?? 0);
    } else {
        $mChk = medsupIrMoney($db, $irForCheck);
        $vatWarning = $mChk === null ? "" : medsupIrVatCheck($db, $irForCheck, $mChk["f_total_vat"], $mChk["f_vat_amt"], $mChk["f_wht_amt"]);
    }
    // [ผู้ใช้ขอ] วันที่บันทึกการตรวจรับที่นำเข้ามากับไฟล์ (sp_tor_period_bill_receive.d_checking_import - เอาวันแรกของ IR นี้)
    // ฟอร์มใช้เติมช่อง "วันที่ตรวจรับ" อัตโนมัติ ถ้ายังไม่เคยบันทึกตรวจรับ - ยังไม่รัน sp_tor_period_bill_receive_d_checking_import.sql = ว่าง
    $chkImport = "";
    if (intval($db->GetDataBySQL("select case when COL_LENGTH('NMU_ERP.dbo.sp_tor_period_bill_receive', 'd_checking_import') is null then 0 else 1 end", array())) === 1) {
        $chkImportRaw = $db->GetDataBySQL(
            "select top 1 convert(varchar, d_checking_import, 120) from NMU_ERP.dbo.sp_tor_period_bill_receive
             where c_ir_code = ? and i_enabled = 1 and d_checking_import is not null
             order by d_checking_import, sp_tor_period_bill_receive_id", array($irForCheck));
        $chkImport = empty($chkImportRaw) ? "" : $date->extDateBuddha($chkImportRaw);
    }
    echo json_encode(array($root => ${$root}, "vat_warning" => $vatWarning, "d_checking_import" => $chkImport));
    exit();
} else if ($type == "medsup_pr_list") {
    // ================= รายการ PR ที่ยังไม่ผูกสัญญา (เมนู "การจัดทำ PR (หน่วยงาน)
    // เวชภัณฑ์" - regTorMedSup.js) ================= //
    // แถวที่สร้างจากเมนูนี้ (mode ADD_PR) จะมี c_contract_code เป็น NULL เสมอ (ยังไม่มี
    // สัญญาจริง) พอเมนู "บันทึกรายละเอียดในสัญญา (เวชภัณฑ์)" เลือกไปทำสัญญาต่อแล้ว
    // c_contract_code จะถูกเติมทับ แถวนั้นก็จะหลุดออกจากรายการนี้ไปเอง
    $wh = " and s.i_enabled = 1 and s.c_contract_code is null";
    $wh .= medsupOwnFilter("s"); // user ใครuser มัน (admin เห็นทั้งหมด)
    if ($act == "SEARCH") {
        $wh .= (!empty($_REQUEST['c_project_name'])) ? " and s.c_project_name like '%" . sqlStr($_REQUEST['c_project_name'] ?? null) . "%'" : "";
    }
    $arrParam[] = $start;
    $arrParam[] = $limit;
    $sqlMain = "select row_number() over (order by s.sp_tor_period_bill_id desc) as row
                    , s.sp_tor_period_bill_id, s.sp_tor_period_bill_hdr_id
                    , s.c_pr_code, s.c_project_name, s.i_budget_year, s.c_ap_dept_type, s.i_type_bg
                    , s.dc_cost_id
                    , s.po_expense_id, s.c_expense_name
                    , s.dc_expense_budget_type_id, s.c_fund_source, s.f_fund_amt, s.i_pr_type
                    , s.dc_expense_budget_type_id2, s.c_fund_source2, s.f_fund_amt2, s.i_pr_type2
                    , s.dc_expense_budget_type_id3, s.c_fund_source3, s.f_fund_amt3, s.i_pr_type3
                    , s.i_purchase, s.i_product_type
                    , s.c_pr_doc_ref, convert(varchar, s.d_pr_doc_ref, 120) as d_pr_doc_ref
                    , s.bg_reserve_money_id, convert(varchar, s.d_ap_reserve, 120) as d_ap_reserve
                    , s.bg_reserve_money_id2, convert(varchar, s.d_ap_reserve2, 120) as d_ap_reserve2
                    , s.bg_reserve_money_id3, convert(varchar, s.d_ap_reserve3, 120) as d_ap_reserve3
                    , convert(varchar, s.d_create, 120) as d_create
                    , (select top 1 c_full_name from dbo.dc_user where dc_user_id = s.dc_user_create_id) as c_create_name
                from NMU_ERP.dbo.sp_tor_period_bill s
                where 1=1 {$wh}";
    $sqlCount = "select count(*) as n from NMU_ERP.dbo.sp_tor_period_bill s where 1=1 {$wh}";
    $totalCount = $db->GetDataBySQL($sqlCount, array());
    $sqlPaged = "select * from ({$sqlMain}) a where a.row > ? and a.row <= ? order by a.row";
    $stmt = $db->QueryParam($sqlPaged, $arrParam);
    while ($row = $db->Fetch($stmt)) {
        ${$root}[] = array(
            "no" => intval($row["row"]),
            "id" => intval($row["sp_tor_period_bill_id"]),
            "sp_tor_period_bill_id" => intval($row["sp_tor_period_bill_id"]),
            "sp_tor_period_bill_hdr_id" => intval($row["sp_tor_period_bill_hdr_id"]),
            "c_pr_code" => $row["c_pr_code"],
            "c_project_name" => $row["c_project_name"],
            "i_budget_year" => empty($row["i_budget_year"]) ? "" : intval($row["i_budget_year"]) + 543,
            "c_ap_dept_type" => $row["c_ap_dept_type"],
            "i_type_bg" => isset($row["i_type_bg"]) ? intval($row["i_type_bg"]) : 1,
            "dc_cost_id" => intval($row["dc_cost_id"]),
            "po_expense_id" => intval($row["po_expense_id"]),
            "c_expense_name" => $row["c_expense_name"],
            "dc_expense_budget_type_id" => intval($row["dc_expense_budget_type_id"]),
            "c_fund_source" => $row["c_fund_source"],
            "f_fund_amt" => is_null($row["f_fund_amt"]) ? "" : number_format($row["f_fund_amt"], 2),
            "i_pr_type" => isset($row["i_pr_type"]) ? intval($row["i_pr_type"]) : 1,
            "dc_expense_budget_type_id2" => intval($row["dc_expense_budget_type_id2"]),
            "c_fund_source2" => $row["c_fund_source2"],
            "f_fund_amt2" => is_null($row["f_fund_amt2"]) ? "" : number_format($row["f_fund_amt2"], 2),
            "i_pr_type2" => isset($row["i_pr_type2"]) ? intval($row["i_pr_type2"]) : null,
            "dc_expense_budget_type_id3" => intval($row["dc_expense_budget_type_id3"]),
            "c_fund_source3" => $row["c_fund_source3"],
            "f_fund_amt3" => is_null($row["f_fund_amt3"]) ? "" : number_format($row["f_fund_amt3"], 2),
            "i_pr_type3" => isset($row["i_pr_type3"]) ? intval($row["i_pr_type3"]) : null,
            "i_purchase" => isset($row["i_purchase"]) ? intval($row["i_purchase"]) : 1,
            "i_product_type" => isset($row["i_product_type"]) ? intval($row["i_product_type"]) : null,
            "c_pr_doc_ref" => $row["c_pr_doc_ref"],
            "d_pr_doc_ref" => empty($row["d_pr_doc_ref"]) ? "" : $date->extDateBuddha($row["d_pr_doc_ref"]),
            // สถานะจองเงินขั้น PR ต่อแหล่งเงิน (ว่าง = ยังไม่ได้จอง)
            "bg_reserve_money_id" => is_null($row["bg_reserve_money_id"]) ? "" : $row["bg_reserve_money_id"],
            "d_ap_reserve" => empty($row["d_ap_reserve"]) ? "" : $date->extDateBuddha($row["d_ap_reserve"]),
            "bg_reserve_money_id2" => is_null($row["bg_reserve_money_id2"]) ? "" : $row["bg_reserve_money_id2"],
            "d_ap_reserve2" => empty($row["d_ap_reserve2"]) ? "" : $date->extDateBuddha($row["d_ap_reserve2"]),
            "bg_reserve_money_id3" => is_null($row["bg_reserve_money_id3"]) ? "" : $row["bg_reserve_money_id3"],
            "d_ap_reserve3" => empty($row["d_ap_reserve3"]) ? "" : $date->extDateBuddha($row["d_ap_reserve3"]),
            "d_create" => $row["d_create"],
            "c_create_name" => $row["c_create_name"],
        );
    }
    echo json_encode(array($root => ${$root}, "totalCount" => intval($totalCount)));
    exit();
} else if ($type == "lookup_contract") {
    // ================= ค้นหาสัญญา (combo เลขที่สัญญา) ================= //
    // ดึงข้อมูล PO/ผู้ขาย/วันที่เริ่ม-สิ้นสุดสัญญา มาแสดงเป็น reference ด้วย (ตาม
    // field เดียวกับที่กริดหลักเมนู "บันทึกรายละเอียดในสัญญา" ใช้: d_doc_date =
    // วันที่เริ่มสัญญา, d_due_date = วันที่สิ้นสุดสัญญา, c_tax_number_imp = เลขผู้เสียภาษี)
    $q = $_REQUEST['query'] ?? '';
    $arrParam[] = "%{$q}%";
    $sqlMain = "select top 30 c.sp_tor_contract_id, c.sp_tor_id, c.c_code as c_contract_code, c.c_name, c.i_yyyy
                    , c.c_po_no, convert(varchar, c.d_po_date, 120) as d_po_date
                    , convert(varchar, c.d_doc_date, 120) as d_start_date
                    , convert(varchar, c.d_due_date, 120) as d_end_date
                    , c.dc_creditor_id, cr.c_name as c_creditor_name, cr.c_tax_number_imp as c_creditor_tax_no
                from NMU_ERP.dbo.sp_tor_contract c
                left join NMU.dbo.dc_creditor cr on cr.dc_creditor_id = c.dc_creditor_id
                where isnull(c.i_enabled,1) = 1 and c.c_code like ?
                order by c.c_code desc";
    $stmt = $db->QueryParam($sqlMain, $arrParam);
    while ($row = $db->Fetch($stmt)) {
        ${$root}[] = array(
            "sp_tor_contract_id" => intval($row["sp_tor_contract_id"]),
            // pr_id ของ AP-API - ใช้ตอนกด "จองเงิน" (ต้องมี PR ต้นทางจริงในระบบ)
            "sp_tor_id" => intval($row["sp_tor_id"]),
            "c_contract_code" => $row["c_contract_code"],
            "c_name" => $row["c_name"],
            "i_yyyy" => $row["i_yyyy"],
            "c_po_no" => $row["c_po_no"],
            "d_po_date" => empty($row["d_po_date"]) ? "" : $date->extDateBuddha($row["d_po_date"]),
            "d_start_date" => empty($row["d_start_date"]) ? "" : $date->extDateBuddha($row["d_start_date"]),
            "d_end_date" => empty($row["d_end_date"]) ? "" : $date->extDateBuddha($row["d_end_date"]),
            "dc_creditor_id" => intval($row["dc_creditor_id"]),
            "c_creditor_name" => $row["c_creditor_name"],
            "c_creditor_tax_no" => $row["c_creditor_tax_no"],
        );
    }
    echo json_encode(array($root => ${$root}));
    exit();
} else if ($type == "lookup_creditor") {
    // ================= ค้นหาผู้ขาย/ผู้รับจ้าง (combo ผู้ขาย) ================= //
    $q = $_REQUEST['query'] ?? '';
    $arrParam[] = "%{$q}%";
    $arrParam[] = "%{$q}%";
    // c_has_addr = มีข้อมูลที่อยู่ภาษี (tax_c_name + จังหวัด/ที่อยู่) - ทะเบียนมีรายการชื่อ/เลขภาษีซ้ำกัน บางตัวไม่มีที่อยู่
    // ทำให้ใบขอเบิกไม่แสดงที่อยู่ จึงเรียงตัวที่มีที่อยู่ก่อนและให้หน้าจอติดป้ายบอก
    // [ผู้ใช้สั่ง 2569-12-28] กรองเหมือนช่อง "จ่ายให้" ของหน้าเบิก (NMU_EIS po type dc_creditor: i_enable = 1, i_delete = 2, i_key = 1)
    // ผู้ขาย i_key อื่น (เช่น 9) เลือกในสัญญาได้แต่ไปทำใบเบิกไม่ได้
    $sqlMain = "select top 30 dc_creditor_id, c_code, c_name, c_tax_number_imp as c_tax_no
                    , case when isnull(tax_c_name, '') <> '' and (isnull(tax_c_province, '') <> '' or isnull(tax_c_house_no, '') <> '') then 1 else 0 end as c_has_addr
                from NMU.dbo.dc_creditor
                where i_enable = 1 and i_delete = 2 and i_key = 1
                    and (c_name like ? or c_tax_number_imp like ?)
                order by case when isnull(tax_c_name, '') <> '' and (isnull(tax_c_province, '') <> '' or isnull(tax_c_house_no, '') <> '') then 0 else 1 end, c_name";
    $stmt = $db->QueryParam($sqlMain, $arrParam);
    while ($row = $db->Fetch($stmt)) {
        ${$root}[] = array(
            "dc_creditor_id" => intval($row["dc_creditor_id"]),
            "c_code" => $row["c_code"],
            "c_name" => $row["c_name"],
            "c_tax_no" => $row["c_tax_no"],
            "c_has_addr" => intval($row["c_has_addr"]),
        );
    }
    echo json_encode(array($root => ${$root}));
    exit();
} else if ($type == "lookup_period") {
    // ================= งวดที่ของสัญญาที่เลือก ================= //
    $arrParam[] = $_REQUEST['sp_tor_contract_id'] ?? 0;
    $sqlMain = "select sp_tor_hdr_period_id, i_period, sp_tor_contract_id, i_yyyy
                from NMU_ERP.dbo.sp_tor_hdr_period
                where sp_tor_contract_id = ? and isnull(i_enabled,1) = 1
                order by i_period";
    $stmt = $db->QueryParam($sqlMain, $arrParam);
    while ($row = $db->Fetch($stmt)) {
        ${$root}[] = array(
            "sp_tor_hdr_period_id" => intval($row["sp_tor_hdr_period_id"]),
            "i_period" => intval($row["i_period"]),
            "sp_tor_contract_id" => intval($row["sp_tor_contract_id"]),
            "i_yyyy" => $row["i_yyyy"],
        );
    }
    echo json_encode(array($root => ${$root}));
    exit();
}

echo json_encode(array($root => array()));
exit();
