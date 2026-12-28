<?php
/**
 * SSO handoff แบบลงลายเซ็น (HMAC-SHA256) สำหรับเข้า NMU_EIS/access/login_1.php
 *
 * ไฟล์นี้มี 4 สำเนาที่ต้องเหมือนกัน:
 *   - C:/xampp/htdocs/NMU_EIS/lib/auth/eisSso.php      (ฝั่งตรวจ: login_1.php)
 *   - D:/EIS-ERP/public/procure/lib/eisSso.php          (ฝั่งออก token)
 *   - D:/EIS-ERP/public/supplies/lib/eisSso.php         (ฝั่งออก token)
 *   - C:/xampp/htdocs/NMU_permission/lib/auth/eisSso.php (ฝั่งออก token: login portal)
 *
 * คีย์ลับเก็บไฟล์เดียวร่วมกัน (ค่าเริ่มต้นด้านล่าง) เปลี่ยนที่อยู่ได้ด้วย define('EIS_SSO_KEY_FILE', '...') ใน config
 * ถ้าแต่ละระบบอยู่คนละเครื่อง ให้คัดลอกไฟล์คีย์ไปไว้ในตำแหน่งเดียวกันทุกเครื่อง
 *
 * ใช้งานฝั่งออก token:  'login_1.php?ss_user_id=' . $uid . '&sso=' . urlencode(eis_sso_token($uid))
 * ใช้งานฝั่งตรวจ:      eis_sso_verify($_REQUEST['ss_user_id'], $_REQUEST['sso'])
 */

if (!function_exists('eis_sso_key')) {

    function eis_sso_key_file()
    {
        return defined('EIS_SSO_KEY_FILE') ? EIS_SSO_KEY_FILE : 'C:/xampp/htdocs/NMU_EIS/tmp/sessions/.eis_sso_key';
    }

    /** คืนคีย์ลับ (สร้างครั้งแรกอัตโนมัติ) หรือ '' ถ้าอ่าน/สร้างไม่ได้ (fail closed) */
    function eis_sso_key()
    {
        static $key = null;
        if ($key !== null) {
            return $key;
        }
        $file = eis_sso_key_file();
        $val  = is_file($file) ? trim((string)@file_get_contents($file)) : '';
        if (strlen($val) < 32) {
            $fp = @fopen($file, 'x'); // สร้างเฉพาะเมื่อยังไม่มี กันชนกันหลาย request
            if ($fp) {
                $val = bin2hex(random_bytes(32));
                fwrite($fp, $val);
                fclose($fp);
            } else {
                $val = trim((string)@file_get_contents($file));
            }
        }
        return $key = (strlen($val) >= 32 ? $val : '');
    }

    /** ออก token อายุ $ttl วินาที ผูกกับ dc_user_id (NMU_DATACENTER) */
    function eis_sso_token($userId, $ttl = 300)
    {
        $key = eis_sso_key();
        $uid = (string)(int)$userId;
        if ($key === '' || $uid === '0') {
            return '';
        }
        $exp = time() + (int)$ttl;
        return $exp . '.' . hash_hmac('sha256', 'eis-sso|v1|' . $uid . '|' . $exp, $key);
    }

    /** ตรวจ token ว่าออกให้ user นี้จริงและยังไม่หมดอายุ */
    function eis_sso_verify($userId, $token)
    {
        $key = eis_sso_key();
        if ($key === '' || !is_string($token) || !preg_match('/^(\d{9,11})\.([0-9a-f]{64})$/', $token, $m)) {
            return false;
        }
        $uid = (string)(int)$userId;
        $exp = (int)$m[1];
        $now = time();
        if ($uid === '0' || (string)$userId !== $uid || $exp < $now || $exp > $now + 900) {
            return false;
        }
        return hash_equals(hash_hmac('sha256', 'eis-sso|v1|' . $uid . '|' . $exp, $key), $m[2]);
    }
}
