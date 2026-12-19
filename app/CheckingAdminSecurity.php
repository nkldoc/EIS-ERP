<?php
declare(strict_types=1);
require_once __DIR__ . '/WorkspaceSecurity.php';

final class CheckingAdminSecurity
{
    public static function guard(string $mode): void
    {
        if (!in_array($mode, ['generateOnetimeOTP', 'updateOnetimeRemoveChecking'], true)) return;
        WorkspaceSecurity::requireLogin();
        if ((int)($_SESSION['dc_center_user'] ?? 0) !== 1) WorkspaceSecurity::deny(403, 'Administrator required');
        if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') WorkspaceSecurity::deny(405, 'POST required');
        if (!WorkspaceSecurity::validCsrf($_POST['csrf_token'] ?? null)) WorkspaceSecurity::deny(403, 'Invalid CSRF token');
    }
}
