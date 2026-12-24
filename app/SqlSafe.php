<?php
/*
 * C6 (Security Audit EIS-ERP รอบ 2): ตัวช่วยกัน SQL injection สำหรับ SQL เดิมที่ยังต่อสตริงอยู่
 * โค้ดใหม่ให้ใช้ QueryParam กับ ? แทน
 *  - sqlInt($v): รหัส/ตัวเลขจำนวนเต็ม -> int (ค่าที่ไม่ใช่ตัวเลข = 0)
 *  - sqlNum($v): ยอดเงิน/ทศนิยม -> ตัวเลข (ค่าที่ไม่ใช่ตัวเลข = 0)
 *  - sqlStr($v): ข้อความที่อยู่ใน '...' ของ SQL Server -> เปลี่ยน ' เป็น ''
 * ไฟล์นี้อยู่ใน git (conf/config.php ไม่อยู่ใน git) ไฟล์ที่ใช้ต้อง require_once ไฟล์นี้เอง
 */
if (!function_exists('sqlInt')) {
    function sqlInt($v)
    {
        return (int) (is_numeric($v) ? $v : 0);
    }
}
if (!function_exists('sqlNum')) {
    function sqlNum($v)
    {
        return is_numeric($v) ? (string) (0 + $v) : '0';
    }
}
if (!function_exists('sqlIdent')) {
    // ชื่อคอลัมน์/ตาราง/รายการ ORDER BY: ยอมเฉพาะชื่อ A-Z a-z 0-9 _ . คั่นด้วย , ได้ (เช่น "a.c_code" หรือ "a.id, a.c_name")
    function sqlIdent($v)
    {
        $v = (string) $v;
        return preg_match('/^\s*([A-Za-z0-9_.]+(\s*,\s*[A-Za-z0-9_.]+)*)?\s*$/', $v) ? $v : '';
    }
}
if (!function_exists('sqlDir')) {
    function sqlDir($v)
    {
        return strtoupper(trim((string) $v)) === 'DESC' ? 'DESC' : 'ASC';
    }
}
if (!function_exists('sqlIdSafe')) {
    /*
     * ใช้ตอนรับค่ารหัสจาก request ($x = sqlIdSafe($_REQUEST['x'] ?? null);) แล้วโค้ดเดิมนำไปต่อ SQL ภายหลัง
     *  null / '' / array -> คืนค่าเดิม (การเช็ค empty / != "" เดิมทำงานเหมือนเดิม)
     *  ตัวเลข หรือรายการตัวเลขคั่นด้วย , (เช่น "12" "3.00" "1,2,3") -> คืนค่าเดิม
     *  อย่างอื่น (เช่น "1 OR 1=1") -> "0"
     */
    function sqlIdSafe($v)
    {
        if ($v === null || $v === '' || is_array($v) || is_int($v) || is_float($v)) {
            return $v;
        }
        return preg_match('/^\s*-?\d+(\.\d+)?(\s*,\s*-?\d+(\.\d+)?)*\s*$/', (string) $v) ? $v : '0';
    }
}
if (!function_exists('sqlSafeRequest')) {
    /*
     * กรองพารามิเตอร์มาตรฐานของ grid ExtJS ที่โค้ดเดิมนำไปต่อ SQL ตรง ๆ (ORDER BY {$sort} {$dir}, a.{$filter} LIKE ..., ROW_NUMBER ... {$start}/{$limit})
     *  sort/filter -> ชื่อคอลัมน์ที่ปลอดภัยเท่านั้น (ไม่ผ่าน = ค่าว่าง ให้โค้ดใช้ค่าเริ่มต้นของตัวเอง)
     *  dir         -> ASC/DESC
     *  start/limit -> จำนวนเต็ม
     * เรียกครั้งเดียวต่อ request (ถูกเรียกจาก lib/database/DatabaseServer.php)
     */
    function sqlSafeRequest()
    {
        static $done = false;
        if ($done) {
            return;
        }
        $done = true;
        foreach (array('_REQUEST', '_GET', '_POST') as $sg) {
            if (!isset($GLOBALS[$sg]) || !is_array($GLOBALS[$sg])) {
                continue;
            }
            foreach (array('sort', 'filter') as $k) {
                if (isset($GLOBALS[$sg][$k]) && is_string($GLOBALS[$sg][$k])) {
                    $GLOBALS[$sg][$k] = sqlIdent($GLOBALS[$sg][$k]);
                }
            }
            if (isset($GLOBALS[$sg]['dir']) && is_string($GLOBALS[$sg]['dir']) && $GLOBALS[$sg]['dir'] !== '') {
                $GLOBALS[$sg]['dir'] = sqlDir($GLOBALS[$sg]['dir']);
            }
            foreach (array('start', 'limit') as $k) {
                if (isset($GLOBALS[$sg][$k]) && is_string($GLOBALS[$sg][$k]) && $GLOBALS[$sg][$k] !== '') {
                    $GLOBALS[$sg][$k] = (string) sqlInt($GLOBALS[$sg][$k]);
                }
            }
        }
    }
}
if (!function_exists('sqlStr')) {
    function sqlStr($v)
    {
        return str_replace("'", "''", (string) $v);
    }
}
