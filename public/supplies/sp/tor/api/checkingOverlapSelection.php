<?php
function checkingHasOverlap2Column($db) {
    return intval($db->GetDataBySQL("SELECT COL_LENGTH('dbo.sp_check_period_hdr','use_contract_overlap2')", array())) > 0;
}
function checkingUsesSecondOverlap(array $check, array $contract) {
    if (isset($check['use_contract_overlap2'])) return intval($check['use_contract_overlap2']) === 1;
    $code = trim((string)($check['c_overlap'] ?? $check['resolved_overlap_code'] ?? ''));
    $second = trim((string)($contract['c_overlap2'] ?? ''));
    return $second !== '' && $code === $second && $code !== trim((string)($contract['c_overlap'] ?? ''));
}
function checkingNormalizeOverlap2($raw) {
    if (!is_scalar($raw) && $raw !== null) throw new InvalidArgumentException('ตัวเลือกใบกันไม่ถูกต้อง');
    if (is_bool($raw)) return $raw ? '1' : '0';
    if ($raw === null) return '0';
    $value = strtolower(trim((string)$raw));
    if ($value === '' || in_array($value,array('0','false','off','no'),true)) return '0';
    if (in_array($value,array('1','true','on','yes'),true)) return '1';
    throw new InvalidArgumentException('ตัวเลือกใบกันไม่ถูกต้อง');
}
// Return an extra update for the existing GENCHECKINGCODE transaction.
// Clients without this field preserve the stored selection.
function checkingOverlap2SaveSql($db, array $request, $id) {
    if (!array_key_exists('use_contract_overlap2',$request)) return array('',array());
    $value = checkingNormalizeOverlap2($request['use_contract_overlap2']);
    if (!checkingHasOverlap2Column($db)) throw new DomainException('กรุณารัน migration 20261208_sp_check_period_hdr_use_contract_overlap2.sql ก่อนบันทึก');
    $row = $db->GetDataBySQL('SELECT h.use_contract_overlap2,h.c_overlap,h.i_yyyy_overlap,h.bg_reserve_overlap_id,
        c.c_overlap AS first_code,c.i_yyyy_overlap AS first_year,c.c_overlap2,c.i_yyyy_overlap2
        FROM dbo.sp_check_period_hdr h WITH (UPDLOCK,HOLDLOCK)
        LEFT JOIN dbo.sp_mn_contract_hdr m ON m.sp_mn_contract_hdr_id=h.sp_mn_contract_hdr_id
        INNER JOIN dbo.sp_tor_contract c ON c.sp_tor_contract_id=COALESCE(NULLIF(h.sp_tor_contract_id,0),m.sp_contract_id)
        WHERE h.sp_check_period_hdr_id=?',array(intval($id)));
    if (!$row) throw new DomainException('ไม่พบสัญญาของใบตรวจรับ');
    $wasSecond = checkingUsesSecondOverlap($row,array('c_overlap'=>$row['first_code'],'c_overlap2'=>$row['c_overlap2']));
    $params = array(intval($value));
    $sql = 'UPDATE dbo.sp_check_period_hdr SET use_contract_overlap2=?';
    if ($value === '1' || $wasSecond) {
        $code = trim((string)($row[$value === '1' ? 'c_overlap2' : 'first_code'] ?? ''));
        $year = intval($row[$value === '1' ? 'i_yyyy_overlap2' : 'first_year'] ?? 0);
        if ($code === '' || $year <= 0) throw new DomainException($value === '1' ? 'สัญญาไม่มีเลขใบกันหรือปีของใบกันที่ 2' : 'สัญญาไม่มีข้อมูลใบกันที่ 1 สำหรับเปลี่ยนกลับ');
        if ($year >= 2400) $year -= 543;
        if (intval($row['bg_reserve_overlap_id'] ?? 0) > 0) {
            $reservation = $db->GetDataBySQL('SELECT c_code_overlap,i_year FROM NMU_EIS..bg_reserve_overlap WITH (UPDLOCK,HOLDLOCK)
                WHERE bg_reserve_overlap_id=? AND i_sys=1 AND i_enable=1',array(intval($row['bg_reserve_overlap_id'])));
            if ($reservation && (trim((string)$reservation['c_code_overlap']) !== $code || intval($reservation['i_year']) !== $year)) {
                throw new DomainException('มีรายการจองใบกันเดิมอยู่ กรุณายกเลิกหรือแก้ไขรายการจองให้ตรงก่อนเปลี่ยนใบกัน');
            }
        }
        $sql .= ',c_overlap=?,i_yyyy_overlap=?';
        $params[]=$code; $params[]=$year;
    }
    $sql .= ' WHERE sp_check_period_hdr_id=?;'; $params[]=intval($id);
    return array($sql,$params);
}
