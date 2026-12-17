<?php
// Use the accounting database configured for the current workspace.
function checkingNeedsClosedPeriodValidation($record) {
    return trim((string)($record['c_checking_code'] ?? '')) === '';
}
// รอบปิดล่าสุด = เดือนที่ปิดแล้วและอยู่ก่อนเดือนที่เปิดอยู่เดือนแรก (ไม่นับเดือนของปีถัดไปที่ระบบสร้างไว้ล่วงหน้าเป็นสถานะปิด)
function checkingClosedPeriod($db) {
    $stmt = $db->QueryParam("SELECT TOP 1 c_mm,c_yyyy FROM " . DB_NMU . "gl_dc_period WHERE i_system='4' AND i_status=2 AND i_last_period=1 AND TRY_CONVERT(int,c_yyyy)*100+TRY_CONVERT(int,c_mm) < ISNULL((SELECT MIN(TRY_CONVERT(int,o.c_yyyy)*100+TRY_CONVERT(int,o.c_mm)) FROM " . DB_NMU . "gl_dc_period o WHERE o.i_system='4' AND o.i_status=1 AND o.i_last_period=1),999999) ORDER BY TRY_CONVERT(int,c_yyyy) DESC,TRY_CONVERT(int,c_mm) DESC", array());
    if (!$stmt) throw new RuntimeException('ไม่สามารถตรวจสอบรอบปิดเดือน กรุณาลองใหม่');
    $row = $db->Fetch($stmt);
    if (!$row) return null;
    return checkingClosedPeriodBoundary($row);
}
function checkingClosedPeriodBoundary($row) {
    $year = intval($row['c_yyyy']);
    if ($year >= 2400) $year -= 543;
    $month = intval($row['c_mm']);
    if ($year < 1900 || $year > 2399 || $month < 1 || $month > 12) {
        throw new RuntimeException('ข้อมูลรอบปิดเดือนไม่ถูกต้อง กรุณาติดต่อฝ่ายบัญชี');
    }
    $start = new DateTimeImmutable(sprintf('%04d-%02d-01', $year, $month));
    return array('closed_month'=>sprintf('%02d/%04d', $month, $year+543),
        'min_date'=>$start->modify('first day of next month')->format('Y-m-d'));
}
function checkingPeriodDateError($dateText, $boundary) {
    $date = is_string($dateText) ? DateTimeImmutable::createFromFormat('!Y-m-d', $dateText) : false;
    if (!$date || $date->format('Y-m-d') !== $dateText) return 'วันที่ตรวจรับไม่ถูกต้อง';
    if (!$boundary || $dateText >= $boundary['min_date']) return '';
    return 'ไม่สามารถบันทึกวันที่ตรวจรับ ' . $date->format('d-m-') . (intval($date->format('Y'))+543)
        . ' เนื่องจากระบบจัดซื้อ/พัสดุปิดงวดถึงเดือน ' . $boundary['closed_month']
        . ' แล้ว กรุณาเลือกวันที่ตั้งแต่ ' . substr($boundary['min_date'],8,2) . '-'
        . substr($boundary['min_date'],5,2) . '-' . (intval(substr($boundary['min_date'],0,4))+543);
}
