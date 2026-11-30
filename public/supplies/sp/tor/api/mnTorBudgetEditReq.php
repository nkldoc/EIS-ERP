<?php
// คำขอแก้ไข ประเภท PR / แหล่งเงิน ของ PR ที่ทำสัญญาแล้ว (ปุ่มที่หน้า ST0009)
// mode: REQUEST (เจ้าของเรื่องส่งคำขอ) | LIST (ดูคำขอของ PR นี้)
// ตาราง dbo.sp_tor_budget_edit_req ดู dc/scriptBaseUpdate/create_sp_tor_budget_edit_req.sql
// การอนุมัติ (พี่เกด) ยังไม่ได้ทำในไฟล์นี้
include("../../../conf/config.php");
include("../../../lib/database/DatabaseServer.php");
$db = new DatabaseServer();

function out($arr) {
    echo json_encode($arr);
    exit;
}

$userId = $_SESSION['user_id'] ?? null;
$costId = $_SESSION['dc_cost_id'] ?? null;
if (!$userId) {
    http_response_code(401);
    out(['success' => false, 'msg' => 'Session expired']);
}

$mode = $_REQUEST['mode'] ?? '';
$now = date('Y-m-d H:i:s');


if ($mode === 'LIST') {
    $torId = intval($_REQUEST['tor_id'] ?? 0);
    $rows = array();
    $stmt = $db->QueryParam(
        "SELECT r.sp_tor_budget_edit_req_id, r.old_i_type_bg, r.new_i_type_bg, r.old_dc_expense_budget_type_id,
                r.new_dc_expense_budget_type_id, r.c_fund_action, r.c_reason, r.i_status, r.c_result_comment,
                convert(varchar, r.d_req, 120) AS d_req, convert(varchar, r.d_result, 120) AS d_result
         FROM dbo.sp_tor_budget_edit_req r WHERE r.sp_tor_id = ? ORDER BY r.sp_tor_budget_edit_req_id DESC",
        array($torId)
    );
    while ($stmt && ($row = $db->Fetch($stmt))) {
        $rows[] = $row;
    }
    out(['success' => true, 'data' => $rows]);
}

if ($mode === 'REQUEST') {
    $torId = intval($_REQUEST['tor_id'] ?? 0);
    $contractId = intval($_REQUEST['sp_tor_contract_id'] ?? 0);
    $newType = intval($_REQUEST['new_i_type_bg'] ?? 0);
    $fundAction = trim($_REQUEST['fund_action'] ?? 'change');
    $newFund = intval($_REQUEST['new_dc_expense_budget_type_id'] ?? 0);
    $reason = trim($_REQUEST['reason'] ?? '');

    if ($torId <= 0) {
        out(['success' => false, 'msg' => 'ไม่พบ PR']);
    }
    if ($reason === '') {
        out(['success' => false, 'msg' => 'กรุณากรอกเหตุผลที่ขอแก้ไข']);
    }
    // ทั้งสองหัวข้อเป็นทางเลือก: ไม่เลือก = ไม่ขอเปลี่ยน (newType 0 / fundAction none) แต่ต้องเลือกอย่างน้อยหนึ่งอย่าง
    if (!in_array($fundAction, array("cancel", "none"), true)) {
        out(['success' => false, 'msg' => 'รูปแบบการแก้ไขแหล่งเงินไม่ถูกต้อง']);
    }
    if ($fundAction === 'change' && $newFund <= 0) {
        out(['success' => false, 'msg' => 'กรุณาเลือกแหล่งเงินที่ต้องการใช้']);
    }
    // ประเภท PR ต้องเป็นประเภทที่เปิดใช้งานอยู่ในตาราง sp_type_bg (ชุดเดียวกับ combo ประเภท PR ของระบบ)
    if ($newType !== 0) {
        $validType = $db->GetDataBySQL(
            "SELECT COUNT(*) AS n FROM dbo.sp_type_bg WHERE sp_type_bg_id = ? AND i_enabled = 1",
            array($newType)
        );
        if (intval($validType) <= 0) {
            out(['success' => false, 'msg' => 'ประเภท PR ไม่ถูกต้อง']);
        }
    }
    if ($newType === 0 && $fundAction === 'none') {
        out(['success' => false, 'msg' => 'กรุณาเลือกอย่างน้อย 1 อย่าง (ประเภท PR หรือการแก้ไขแหล่งเงิน)']);
    }

    $tor = $db->GetDataBySQL(
        "SELECT tor_id, i_type_bg, dc_expense_budget_type_id, i_enabled FROM dbo.sp_tor WHERE tor_id = ?",
        array($torId)
    );
    if (empty($tor) || intval($tor['i_enabled']) != 1) {
        out(['success' => false, 'msg' => 'ไม่พบ PR หรือ PR ถูกยกเลิกแล้ว']);
    }

    $dup = $db->GetDataBySQL(
        "SELECT COUNT(*) AS n FROM dbo.sp_tor_budget_edit_req WHERE sp_tor_id = ? AND i_status = 1",
        array($torId)
    );
    if (intval($dup) > 0) { // คอลัมน์เดียว -> scalar
        out(['success' => false, 'msg' => 'PR นี้มีคำขอแก้ไขที่รออนุมัติอยู่แล้ว']);
    }

    $ok = $db->QueryParam(
        "INSERT INTO dbo.sp_tor_budget_edit_req
            (sp_tor_id, sp_tor_contract_id, old_i_type_bg, new_i_type_bg, old_dc_expense_budget_type_id,
             new_dc_expense_budget_type_id, c_fund_action, c_reason, i_status, dc_user_req_id, dc_user_req_cost_id, d_req)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?, 1, ?, ?, ?)",
        array(
            $torId,
            $contractId > 0 ? $contractId : null,
            $tor['i_type_bg'],
            $newType > 0 ? $newType : null,
            $tor['dc_expense_budget_type_id'],
            $fundAction === 'change' ? $newFund : null,
            $fundAction,
            $reason,
            $userId,
            $costId,
            $now,
        )
    );
    if ($ok) {
        // ให้ PR ไปปรากฏในหน้า แก้ไขเงินงบประมาณ (รายการ PR) เหมือนขั้นตอนแก้ไขเงินเดิม:
        // sp_tor.i_step_bg = 1 + แถว sp_tor_bg_log (i_edit=1, i_number_bg=1, ยังไม่มี c_comment_edit1)
        $ok = $db->QueryParam("UPDATE dbo.sp_tor SET i_step_bg = 1, d_update = ? WHERE tor_id = ?", array($now, $torId));
        $ok = $ok && $db->QueryParam(
            "INSERT INTO dbo.sp_tor_bg_log
                (sp_tor_id, sp_tor_contract_id, dc_expense_budget_type_id, f_total_amt, i_pr_type, c_comment,
                 i_edit, i_amount_bg, i_number_bg, i_status, d_create, dc_user_create_id, dc_user_create_cost_id, d_update, dc_user_update_id, dc_user_update_cost_id)
             SELECT ?, ?, dc_expense_budget_type_id, f_total_amt, i_type_bg, ?, 1, 0, 1, 1, ?, ?, ?, ?, ?, ?
             FROM dbo.sp_tor WHERE tor_id = ?",
            array($torId, $contractId > 0 ? $contractId : null, $reason, $now, $userId, $costId, $now, $userId, $costId, $torId)
        );
    }
    out($ok
        ? ['success' => true, 'msg' => 'ส่งคำขอแก้ไขประเภท PR / แหล่งเงินให้ผู้อนุมัติแล้ว รอการอนุมัติ']
        : ['success' => false, 'msg' => 'บันทึกคำขอไม่สำเร็จ']);
}

// ---------- ฝั่งผู้อนุมัติ (พี่เกด) ----------
// ใส่ user id ของผู้อนุมัติที่นี่ (ตอนนี้ 0 = ยังไม่กำหนด, ผู้ดูแลระบบ uid 1 อนุมัติได้เสมอ)
const BUDGET_EDIT_APPROVER_ID = 0;
// ผู้อนุมัติ = ผู้ใช้ระดับ 1 (ผู้ดูแลระบบ) หรือ user id ที่กำหนดไว้ข้างบน
$isApprover = (intval($_SESSION['i_level'] ?? 0) === 1) || (intval($userId) === 1) || (BUDGET_EDIT_APPROVER_ID > 0 && intval($userId) === BUDGET_EDIT_APPROVER_ID);

// รายการคำขอทั้งหมด (รออนุมัติ/อนุมัติแล้ว/ไม่อนุมัติ) สำหรับดูประวัติ ก่อนแก้ไข / หลังแก้ไข
// HISTORY = ประวัติของ PR เดียว (ทุกคนที่ล็อกอินดูได้ ใช้จากหน้า ST0009); LIST_ALL = ทั้งหมด (ผู้อนุมัติ)
if ($mode === 'LIST_ALL' || $mode === 'HISTORY') {
    $torFilter = intval($_REQUEST['tor_id'] ?? 0);
    if ($mode === 'LIST_ALL' && !$isApprover) {
        out(['success' => false, 'msg' => 'ไม่มีสิทธิ์ดูคำขอนี้']);
    }
    $rows = array();
    $stmt = $db->QueryParam(
        "SELECT r.sp_tor_budget_edit_req_id, r.sp_tor_id, t.c_code AS pr_code, c.c_code AS contract_code, r.i_status,
                r.old_i_type_bg, ot.c_name AS old_type_name, r.new_i_type_bg, nt.c_name AS new_type_name,
                r.approved_i_type_bg, at.c_name AS approved_type_name, r.approved_cancel,
                r.old_dc_expense_budget_type_id, oe.c_name AS old_fund_name, r.c_fund_action, r.c_reason,
                r.c_result_comment, convert(varchar, r.d_req, 120) AS d_req, convert(varchar, r.d_result, 120) AS d_result,
                u.c_full_name AS req_name, ru.c_full_name AS result_name
         FROM dbo.sp_tor_budget_edit_req r
         INNER JOIN dbo.sp_tor t ON t.tor_id = r.sp_tor_id
         LEFT JOIN dbo.sp_tor_contract c ON c.sp_tor_contract_id = r.sp_tor_contract_id
         LEFT JOIN dbo.sp_type_bg ot ON ot.sp_type_bg_id = r.old_i_type_bg
         LEFT JOIN dbo.sp_type_bg nt ON nt.sp_type_bg_id = r.new_i_type_bg
         LEFT JOIN dbo.sp_type_bg at ON at.sp_type_bg_id = r.approved_i_type_bg
         LEFT JOIN dbo.dc_expense_budget_type oe ON oe.dc_expense_budget_type_id = r.old_dc_expense_budget_type_id
         LEFT JOIN dbo.dc_user u ON u.dc_user_id = r.dc_user_req_id
         LEFT JOIN dbo.dc_user ru ON ru.dc_user_id = r.dc_user_result_id
         WHERE (? = 0 OR r.sp_tor_id = ?)
         ORDER BY r.sp_tor_budget_edit_req_id DESC",
        array($torFilter, $torFilter)
    );
    while ($stmt && ($row = $db->Fetch($stmt))) {
        $rows[] = $row;
    }
    out(['success' => true, 'data' => $rows]);
}

if ($mode === 'LIST_PENDING') {
    $torFilter = intval($_REQUEST['tor_id'] ?? 0);
    if (!$isApprover) {
        out(['success' => false, 'msg' => 'ไม่มีสิทธิ์อนุมัติคำขอนี้']);
    }
    $rows = array();
    $stmt = $db->QueryParam(
        "SELECT r.sp_tor_budget_edit_req_id, r.sp_tor_id, t.c_code AS pr_code, c.c_code AS contract_code,
                r.old_i_type_bg, ot.c_name AS old_type_name, r.new_i_type_bg, nt.c_name AS new_type_name,
                r.old_dc_expense_budget_type_id, oe.c_name AS old_fund_name,
                r.new_dc_expense_budget_type_id, ne.c_name AS new_fund_name,
                r.c_fund_action, r.c_reason, convert(varchar, r.d_req, 120) AS d_req,
                u.c_full_name AS req_name
         FROM dbo.sp_tor_budget_edit_req r
         INNER JOIN dbo.sp_tor t ON t.tor_id = r.sp_tor_id
         LEFT JOIN dbo.sp_tor_contract c ON c.sp_tor_contract_id = r.sp_tor_contract_id
         LEFT JOIN dbo.sp_type_bg ot ON ot.sp_type_bg_id = r.old_i_type_bg
         LEFT JOIN dbo.sp_type_bg nt ON nt.sp_type_bg_id = r.new_i_type_bg
         LEFT JOIN dbo.dc_expense_budget_type oe ON oe.dc_expense_budget_type_id = r.old_dc_expense_budget_type_id
         LEFT JOIN dbo.dc_expense_budget_type ne ON ne.dc_expense_budget_type_id = r.new_dc_expense_budget_type_id
         LEFT JOIN dbo.dc_user u ON u.dc_user_id = r.dc_user_req_id
         WHERE r.i_status = 1
           AND (? = 0 OR r.sp_tor_id = ?)
         ORDER BY r.sp_tor_budget_edit_req_id DESC",
        array($torFilter, $torFilter)
    );
    while ($stmt && ($row = $db->Fetch($stmt))) {
        $rows[] = $row;
    }
    out(['success' => true, 'data' => $rows]);
}

if ($mode === 'APPROVE' || $mode === 'REJECT') {
    if (!$isApprover) {
        out(['success' => false, 'msg' => 'ไม่มีสิทธิ์อนุมัติคำขอนี้']);
    }
    $reqId = intval($_REQUEST['id'] ?? 0);
    $comment = trim($_REQUEST['comment'] ?? '');
    if ($mode === 'REJECT' && $comment === '') {
        out(['success' => false, 'msg' => 'กรุณากรอกเหตุผลที่ไม่อนุมัติ']);
    }
    $req = $db->GetDataBySQL(
        "SELECT sp_tor_budget_edit_req_id, sp_tor_id, new_i_type_bg, old_dc_expense_budget_type_id, c_fund_action, i_status
         FROM dbo.sp_tor_budget_edit_req WHERE sp_tor_budget_edit_req_id = ?",
        array($reqId)
    );
    if (empty($req) || intval($req['i_status']) != 1) {
        out(['success' => false, 'msg' => 'ไม่พบคำขอ หรือคำขอถูกดำเนินการไปแล้ว']);
    }
    $torId = intval($req['sp_tor_id']);
    $now = date('Y-m-d H:i:s');

    // การตัดสินของผู้อนุมัติ (แยกกันได้): เปลี่ยนประเภท PR / ยกเลิกก้อนแหล่งเงิน
    $doType = intval($_REQUEST['approve_type'] ?? 0) === 1;
    $doCancel = intval($_REQUEST['approve_cancel'] ?? 0) === 1;
    if ($mode === 'APPROVE' && !$doType && !$doCancel) {
        out(['success' => false, 'msg' => 'กรุณาเลือกอย่างน้อย 1 อย่าง (เปลี่ยนประเภท PR หรือยกเลิกแหล่งเงิน) หรือกด "ไม่อนุมัติ"']);
    }
    // ประเภท PR ที่อนุมัติ = ที่ผู้อนุมัติเลือกในฟอร์ม (ไม่จำเป็นต้องตรงกับที่ผู้ขอระบุ)
    $approvedType = intval($_REQUEST['approve_new_type'] ?? 0);
    if ($mode === 'APPROVE' && $doType && $approvedType <= 0) {
        out(['success' => false, 'msg' => 'กรุณาเลือกประเภท PR']);
    }
    // ก้อนเงินที่เกี่ยวข้อง = แหล่งเงินเดิมของคำขอ (ตรงกับ bg_reserve_money.dc_budget_type_id)
    $fundId = intval($req['old_dc_expense_budget_type_id'] ?? 0);

    $db->BeginTran();
    $ok = true;
    if ($mode === 'APPROVE') {
        if ($doType) {
            // เปลี่ยนประเภท PR ของ PR และของก้อนเงินนั้น (ก้อนอื่นของ PR ไม่แตะ)
            $ok = $ok && $db->QueryParam(
                "UPDATE dbo.sp_tor SET i_type_bg = ?, dc_user_update_id = ?, d_update = ? WHERE tor_id = ?",
                array($approvedType, $userId, $now, $torId)
            );
            $ok = $ok && $db->QueryParam(
                "UPDATE " . DB_NMU_EIS . "bg_reserve_money SET i_pr_type = ? WHERE pr_id = ? AND dc_budget_type_id = ? AND i_enable = 1",
                array($approvedType, $torId, $fundId)
            );
        }
        if ($doCancel) {
            // ยกเลิกเฉพาะก้อนของแหล่งเงินนั้น ทั้งแถวของ PR และแถวของสัญญา
            $ok = $ok && $db->QueryParam(
                "UPDATE " . DB_NMU_EIS . "bg_reserve_money SET i_enable = 2 WHERE pr_id = ? AND dc_budget_type_id = ? AND i_enable = 1",
                array($torId, $fundId)
            );
        }
        // จองเงินใหม่ตามแหล่งเงิน/รายการย่อย/ยอดที่ผู้อนุมัติยืนยัน (ไม่จองซ้ำถ้ามีการจองแหล่งนั้นอยู่แล้ว)
        $newFund = intval($_REQUEST['approve_fund'] ?? 0);
        $newExp  = intval($_REQUEST['approve_expense'] ?? 0);
        $newAmt  = floatval(str_replace(',', '', $_REQUEST['approve_amount'] ?? 0));
        if (!$doCancel && $newFund > 0 && $newExp > 0 && $newAmt > 0) {
            $cnt = $db->GetDataBySQL(
                "SELECT COUNT(*) AS c FROM " . DB_NMU_EIS . "bg_reserve_money WHERE pr_id = ? AND dc_budget_type_id = ? AND i_enable = 1",
                array($torId, $newFund)
            );
            if (intval($cnt['c'] ?? 0) === 0) {
                $tor = $db->GetDataBySQL("SELECT i_type_bg FROM dbo.sp_tor WHERE tor_id = ?", array($torId));
                $prType = $doType ? $approvedType : intval($tor['i_type_bg'] ?? 0);
                $tpl = $db->GetDataBySQL(
                    "SELECT TOP 1 i_sys, dc_cost_id, dc_cost_acc_id, i_year FROM " . DB_NMU_EIS . "bg_reserve_money WHERE pr_id = ? ORDER BY bg_reserve_money_id DESC",
                    array($torId)
                );
                $year = intval($_REQUEST['approve_year'] ?? 0);
                if ($year <= 0) {
                    $year = intval($tpl['i_year'] ?? 0);
                }
                $ok = $ok && $db->QueryParam(
                    "INSERT INTO " . DB_NMU_EIS . "bg_reserve_money (i_sys, pr_id, po_id, chk_id, i_year, i_pr_type, i_reserve, dc_cost_id, dc_budget_type_id, bg_expense_id, i_finish, i_last, f_amt, i_enable, d_create, d_update, dc_cost_acc_id, c_comment) VALUES (?, ?, 0, 0, ?, ?, 1, ?, ?, ?, 0, 1, ?, 1, ?, ?, ?, ?)",
                    array(intval($tpl['i_sys'] ?? 1), $torId, $year, $prType, intval($tpl['dc_cost_id'] ?? 0), $newFund, $newExp, $newAmt, $now, $now, intval($tpl['dc_cost_acc_id'] ?? 0), 'จองจากการอนุมัติแก้ไขแหล่งเงิน')
                );
            }
        }
        // ส่งคืนเจ้าของเรื่อง (สถานะบันทึกรายละเอียดสัญญา 10041)
        $ok = $ok && $db->QueryParam(
            "UPDATE dbo.sp_tor SET tor_status_id = 10041, dc_user_update_id = ?, d_update = ? WHERE tor_id = ?",
            array($userId, $now, $torId)
        );
        $comment = trim(($doType ? "[เปลี่ยนประเภท PR] " : "") . ($doCancel ? "[ยกเลิกก้อนแหล่งเงิน] " : "") . $comment);
    }
    // ปิดรายการในหน้า แก้ไขเงินงบประมาณ (ให้หลุดจากรายการรอ) - ตั้งค่า c_comment_edit1 เป็นผลการตัดสิน
    $ok = $ok && $db->QueryParam(
        "UPDATE dbo.sp_tor_bg_log SET c_comment_edit1 = ?, d_update = ?, dc_user_update_id = ?
          WHERE sp_tor_id = ? AND i_edit = 1 AND i_number_bg = 1 AND ISNULL(c_comment_edit1, '') = ''",
        array(($mode === 'APPROVE' ? 'อนุมัติ: ' : 'ไม่อนุมัติ: ') . $comment, $now, $userId, $torId)
    );
    $ok = $ok && $db->QueryParam("UPDATE dbo.sp_tor SET i_step_bg = 1 WHERE tor_id = ?", array($torId));
    $ok = $ok && $db->QueryParam(
        "UPDATE dbo.sp_tor_budget_edit_req
            SET i_status = ?, c_result_comment = ?, dc_user_result_id = ?, d_result = ?,
                approved_i_type_bg = ?, approved_cancel = ?
          WHERE sp_tor_budget_edit_req_id = ? AND i_status = 1",
        array($mode === 'APPROVE' ? 2 : 3, $comment, $userId, $now,
            $mode === 'APPROVE' && $doType ? $approvedType : null,
            $mode === 'APPROVE' ? ($doCancel ? 1 : 0) : null,
            $reqId)
    );
    if ($ok) {
        $db->CommitTran();
        out(['success' => true, 'msg' => $mode === 'APPROVE'
            ? 'อนุมัติแล้ว ส่งคืนให้เจ้าของเรื่องจองแหล่งเงินใหม่ได้'
            : 'ไม่อนุมัติแล้ว']);
    }
    $db->RollBackTran();
    out(['success' => false, 'msg' => 'ดำเนินการไม่สำเร็จ']);
}

out(['success' => false, 'msg' => 'mode ไม่ถูกต้อง']);
