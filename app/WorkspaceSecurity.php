<?php
declare(strict_types=1);

final class WorkspaceSecurity
{
    public static function csrfToken(): string
    {
        if (empty($_SESSION['workspace_csrf'])) $_SESSION['workspace_csrf'] = bin2hex(random_bytes(32));
        return $_SESSION['workspace_csrf'];
    }

    public static function validCsrf($token): bool
    {
        return is_string($token) && !empty($_SESSION['workspace_csrf'])
            && hash_equals($_SESSION['workspace_csrf'], $token);
    }

    public static function deny(int $status, string $message): void
    {
        http_response_code($status);
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: no-store');
        echo json_encode(['success'=>false, 'reval'=>1, 'msg'=>$message, 'message'=>$message]);
        exit;
    }

    public static function requireLogin(): void
    {
        if ((int)($_SESSION['user_id'] ?? 0) <= 0) self::deny(401, 'Authentication required');
    }

    public static function guardProcure(string $script, string $root): void
    {
        $script = str_replace('\\', '/', realpath($script) ?: $script);
        $root = rtrim(str_replace('\\', '/', realpath($root) ?: $root), '/') . '/';
        if (stripos($script, $root) !== 0) self::deny(401, 'Authentication required');
        $relative = strtolower(substr($script, strlen($root)));
        // Only credential login and verified portal login are public endpoints.
        if (in_array($relative, ['access/signin.php','access/login.php','access/login_1.php','access/login_2.php','sp/seseion_transfer.php'], true)) return;
        self::requireLogin();
    }

    public static function portalUserId(array $row, string $permission, $db): int
    {
        $cookie = $_COOKIE['PHPSESSID'] ?? '';
        $path = getenv('EIS_PERMISSION_SESSION_DIR') ?: 'C:/xampp/htdocs/NMU_permission/tmp/sessions';
        if (!is_string($cookie) || !preg_match('/^[a-zA-Z0-9,-]{16,128}$/D', $cookie)
            || !is_file($path . '/sess_' . $cookie) || session_status() !== PHP_SESSION_ACTIVE) return 0;
        $name = session_name(); $id = session_id(); $directory = session_save_path();
        $cookies = ini_get('session.use_cookies');
        session_write_close();
        $portal = [];
        try {
            session_name('PHPSESSID'); session_id($cookie); session_save_path($path);
            $_SESSION = [];
            if (session_start(['use_cookies'=>false, 'read_and_close'=>true])) $portal = $_SESSION;
        } finally {
            session_name($name); session_id($id); session_save_path($directory);
            ini_set('session.use_cookies', $cookies);
            if (!session_start()) self::deny(503, 'Session storage unavailable');
        }
        $portalId = (int)($portal['dc_user_id'] ?? 0);
        if ($portalId <= 0 || (int)($portal[$permission] ?? 0) <= 0) return 0;
        if (!empty($row['c_user_name'])) {
            $stmt = $db->QueryParam('SELECT dc_user_id FROM ' . DB_CENTER . 'dc_user WHERE dc_user_id=? AND c_user_name=? AND i_enable=1 AND i_delete=2', [$portalId, $row['c_user_name']]);
            return $stmt && $db->Fetch($stmt) ? $portalId : 0;
        }
        return (int)($row['dc_center_user'] ?? 0) === $portalId ? $portalId : 0;
    }
}
