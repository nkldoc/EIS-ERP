<?php
// Each workspace reads its own accounting period database.
function checkingNeedsClosedPeriodValidation($record) {
    return trim((string)($record['c_checking_code'] ?? '')) === '';
}
function checkingClosedPeriodRows($db, $limit = 1) {
    $limit = max(1, min(12, intval($limit)));
    $table = DB_NMU_EIS . 'gl_dc_period';
    // Reopened old months must not hide newer closures; exclude future placeholders.
    $currentPeriod = intval((new DateTimeImmutable('now', new DateTimeZone('Asia/Bangkok')))->format('Ym'));
    $yearSql = "(CASE WHEN TRY_CONVERT(int,c_yyyy)>=2400 THEN TRY_CONVERT(int,c_yyyy)-543 ELSE TRY_CONVERT(int,c_yyyy) END)";
    $stmt = $db->QueryParam("SELECT TOP " . $limit . " c_mm,c_yyyy FROM " . $table . "
        WHERE i_system='4' AND i_status=2 AND i_last_period=1
          AND " . $yearSql . "*100+TRY_CONVERT(int,c_mm) <= ?
        ORDER BY " . $yearSql . " DESC,TRY_CONVERT(int,c_mm) DESC", array($currentPeriod));
    if (!$stmt) throw new RuntimeException('ไม่สามารถตรวจสอบรอบปิดเดือน กรุณาลองใหม่');
    $rows = array();
    while ($row = $db->Fetch($stmt)) $rows[] = $row;
    return $rows;
}
function checkingClosedPeriod($db) {
    $rows = checkingClosedPeriodRows($db);
    return $rows ? checkingClosedPeriodBoundary($rows[0]) : null;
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
        'closed_date'=>$start->modify('last day of this month')->format('Y-m-d'),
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
