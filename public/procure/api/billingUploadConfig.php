<?php
require_once __DIR__ . '/../conf/config.php';
require_once dirname(__DIR__, 3) . '/app/BillingUploadConfig.php';
require_once dirname(__DIR__, 3) . '/app/WorkspaceSecurity.php';
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
WorkspaceSecurity::requireLogin();
if ((int)($_SESSION['dc_center_user'] ?? 0) !== 1) WorkspaceSecurity::deny(403, 'Administrator required');
try {
    $method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
    if ($method === 'POST') {
        if (!WorkspaceSecurity::validCsrf($_POST['csrf_token'] ?? null)) WorkspaceSecurity::deny(403, 'Invalid CSRF token');
        $max = filter_var($_POST['max_mb'] ?? null, FILTER_VALIDATE_INT);
        BillingUploadConfig::save($max, (int)$_SESSION['user_id']);
    } elseif ($method !== 'GET') {
        WorkspaceSecurity::deny(405, 'GET or POST required');
    }
    echo json_encode(['success'=>true, 'data'=>BillingUploadConfig::read()]);
} catch (InvalidArgumentException $e) {
    WorkspaceSecurity::deny(400, $e->getMessage());
} catch (Throwable $e) {
    error_log('Billing upload config: ' . $e->getMessage());
    WorkspaceSecurity::deny(500, 'Cannot read or save upload configuration');
}
