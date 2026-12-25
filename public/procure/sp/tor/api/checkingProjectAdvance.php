<?php
function checkingProjectAdvanceSelect($db, $alias) {
    $exists = intval($db->GetDataBySQL("SELECT COL_LENGTH('dbo.sp_tor_hdr_period','i_project_advance_pay')",array())) > 0;
    return $exists ? 'ISNULL('.$alias.'.i_project_advance_pay,0)' : 'CAST(0 AS bit)';
}
function checkingProjectAdvanceToken($session, $id) {
    return hash_hmac('sha256','procure-checking-advance|'.($session['user_id'] ?? 0).'|'.(int)$id,session_id());
}
function checkingProjectAdvanceForCheck($db, $id) {
    $select = checkingProjectAdvanceSelect($db,'p');
    if ($select === 'CAST(0 AS bit)') return false;
    return (int)$db->GetDataBySQL("SELECT {$select} FROM dbo.sp_check_period_hdr h
        INNER JOIN dbo.sp_tor_hdr_period p ON p.sp_tor_hdr_period_id=h.sp_tor_hdr_period_id
            AND p.sp_tor_contract_id=h.sp_tor_contract_id
        WHERE h.sp_check_period_hdr_id=? AND h.i_enabled=1 AND p.i_enabled=1",array((int)$id)) === 1;
}
// Called within the AP issuance transaction; client flags never authorize this path.
function checkingProjectAdvanceIssueContext($db, $session, $id, $token) {
    if (empty($session['user_id']) || !is_string($token) || !hash_equals(checkingProjectAdvanceToken($session,$id),$token)) {
        throw new DomainException('กรุณาเปิดหน้าตรวจรับใหม่');
    }
    if (checkingProjectAdvanceSelect($db,'p') === 'CAST(0 AS bit)') throw new DomainException('ยังไม่ติดตั้งข้อมูลเงินทดรองจ่าย');
    $row = $db->GetDataBySQL("SELECT h.sp_check_period_hdr_id,h.sp_tor_contract_id,h.i_status_checking,
        h.c_code,h.ap_code,h.c_checking_code,h.i_is_warranty,
        CONVERT(varchar(10),h.d_checking_date,23) AS d_checking_date,
        h.dc_user_create_cost_id,h.sp_emp_id,c.dc_cost_id AS contract_cost_id,
        pr.dc_cost_id,pr.dc_cost2_id AS dc_cost_origin_id,p.i_project_advance_pay,
        (SELECT TOP 1 d.i_product_type FROM dbo.sp_check_period_dtl d
            WHERE d.sp_check_period_hdr_id=h.sp_check_period_hdr_id ORDER BY d.sp_check_period_dtl_id) AS i_product_type
        FROM dbo.sp_check_period_hdr h WITH (UPDLOCK,HOLDLOCK)
        INNER JOIN dbo.sp_tor_hdr_period p WITH (UPDLOCK,HOLDLOCK)
            ON p.sp_tor_hdr_period_id=h.sp_tor_hdr_period_id AND p.sp_tor_contract_id=h.sp_tor_contract_id
        INNER JOIN dbo.sp_tor_contract c ON c.sp_tor_contract_id=h.sp_tor_contract_id
        INNER JOIN dbo.sp_tor pr ON pr.tor_id=c.sp_tor_id
        WHERE h.sp_check_period_hdr_id=? AND h.i_enabled=1 AND p.i_enabled=1 AND c.i_enabled=1 AND pr.i_enabled=1",array((int)$id));
    if (!$row || (int)$row['i_project_advance_pay'] !== 1) throw new DomainException('งวดนี้ไม่ได้บันทึกเป็นเงินทดรองจ่าย');
    $admin = (int)($session['dc_center_user'] ?? 0) === 1 || (int)$session['user_id'] === 1;
    $cost = (int)($session['dc_cost_id'] ?? 0);
    $assigned = (int)($session['sp_emp_id'] ?? 0) > 0 && (int)$session['sp_emp_id'] === (int)$row['sp_emp_id'];
    if (!$admin && !$assigned && !in_array($cost,array((int)$row['contract_cost_id'],(int)$row['dc_user_create_cost_id']),true)) {
        throw new DomainException('ไม่มีสิทธิ์ออกเลขตรวจรับของหน่วยงานนี้');
    }
    if ((int)$row['i_status_checking'] !== 1) throw new DomainException('กรุณาบันทึกผลตรวจรับเป็นผ่านก่อนออกเลข AP');
    return $row;
}
