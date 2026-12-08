<?php

// ปีงบประมาณ พ.ศ. ของวันที่ออกเลขสัญญา (ปีงบใหม่เริ่ม 1 ตุลาคม)
// คืน 0 เมื่อวันที่ไม่ใช่รูปแบบ ค.ศ. YYYY-MM-DD ที่ถูกต้อง
function contractFiscalYearBE($day)
{
    $day = (string) $day;
    $parsed = DateTime::createFromFormat('!Y-m-d', $day);
    if (!$parsed || $parsed->format('Y-m-d') !== $day) {
        return 0;
    }
    $year = intval($parsed->format('Y')) + 543 + (intval($parsed->format('n')) >= 10 ? 1 : 0);
    return ($year >= 2400 && $year <= 3000) ? $year : 0;
}
