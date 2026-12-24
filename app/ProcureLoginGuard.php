<?php
/*
 * C3 (Security Audit EIS-ERP รอบ 2): guard กลางของ procure
 * เรียกจาก public/procure/conf/config.php หลัง session_start() และตรวจหมดอายุแล้ว:
 *     require_once dirname(__DIR__, 3) . '/app/ProcureLoginGuard.php';
 *     procureLoginGuard();
 * ทุกไฟล์ที่ include config ต้อง login (มี $_SESSION['user_id'])
 * ยกเว้น access/login*.php, logout.php, signin.php, presence-token.php และการรันจาก CLI
 * ไม่ login: เปิดหน้าเว็บ (GET + Accept text/html) -> redirect ไป access/logout.php ; อื่น ๆ -> 401 JSON
 */
if (!function_exists('procureLoginGuard')) {
    function procureLoginGuard()
    {
        if (PHP_SAPI === 'cli') {
            return;
        }
        $script = str_replace('\\', '/', (string) ($_SERVER['SCRIPT_NAME'] ?? $_SERVER['PHP_SELF'] ?? ''));
        $entry = basename($script);
        $public = strpos($script, '/access/') !== false && in_array($entry, array(
            'login.php', 'login_1.php', 'login_2.php', 'login_3.php', 'logout.php', 'signin.php', 'presence-token.php',
        ), true);
        if ($public || !empty($_SESSION['user_id'])) {
            return;
        }
        $base = preg_match('#^(.*?/procure)/#i', $script, $m) ? $m[1] : '/procure';
        $accept = strtolower((string) ($_SERVER['HTTP_ACCEPT'] ?? ''));
        $ajax = strtolower((string) ($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '')) === 'xmlhttprequest';
        header('Cache-Control: no-store');
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_write_close();
        }
        if (!$ajax && in_array($_SERVER['REQUEST_METHOD'] ?? 'GET', array('GET', 'HEAD'), true)
                && strpos($accept, 'text/html') !== false) {
            header('Location: ' . $base . '/access/logout.php', true, 303);
            exit;
        }
        http_response_code(401);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(array('success' => false, 'code' => 'NOT_LOGGED_IN', 'msg' => 'กรุณาเข้าสู่ระบบใหม่'), JSON_UNESCAPED_UNICODE);
        exit;
    }
}
