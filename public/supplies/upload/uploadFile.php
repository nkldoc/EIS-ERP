<?php
require_once __DIR__ . '/../conf/config.php';
require_once dirname(__DIR__, 3) . '/app/WorkspaceSecurity.php';
require_once dirname(__DIR__, 3) . '/app/SafeUpload.php';
WorkspaceSecurity::requireLogin();
header('Content-Type: application/json; charset=utf-8');
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') WorkspaceSecurity::deny(405, 'POST required');
if (!WorkspaceSecurity::validCsrf($_POST['csrf_token'] ?? null)) WorkspaceSecurity::deny(403, 'Invalid CSRF token');
$id = filter_var($_POST['document_id'] ?? null, FILTER_VALIDATE_INT, ['options'=>['min_range'=>1]]);
if (!$id) WorkspaceSecurity::deny(400, 'Invalid document');
require_once __DIR__ . '/../lib/database/DatabaseServer.php';
$db = new DatabaseServer();
$targetFile = null;
try {
    $pr = SafeUpload::component($_POST['mypr'] ?? null);
    $temp = SafeUpload::validate($_FILES['myfile'] ?? [], 'pdf', 50 * 1024 * 1024);
    $stmt = $db->QueryParam('SELECT document_id,c_code FROM dbo.sp_sign_document
        WHERE document_id=? AND c_code=? AND (dc_user_create_id=? OR dc_user_create_cost_id=? OR ?=1)',
        [$id, $pr, (int)$_SESSION['user_id'], (int)($_SESSION['dc_cost_id'] ?? 0), (int)($_SESSION['dc_center_user'] ?? 0)]);
    $document = $stmt ? $db->Fetch($stmt) : null;
    if (!$document) WorkspaceSecurity::deny(403, 'Document access denied');
    $pr = SafeUpload::component($document['c_code']);
    $targetDir = SafeUpload::directory('D:/Documents/' . YEARBG, $pr);
    $filename = $_FILES['myfile']['name'];
    $targetFile = $targetDir . '/' . $filename;
    // Exclusive creation prevents overwriting existing documents.
    $out = @fopen($targetFile, 'x+b');
    if (!$out) WorkspaceSecurity::deny(409, 'File already exists or destination is unavailable');
    $in = fopen($temp, 'rb');
    if (!$in) { fclose($out); throw new RuntimeException('Cannot read upload'); }
    try { $copied = stream_copy_to_stream($in, $out); }
    finally { fclose($in); fclose($out); }
    if ($copied !== filesize($temp)) throw new RuntimeException('Cannot save upload');
    $dir = str_replace(chr(92), '/', dirname($targetDir));
    if (!$db->QueryParam('UPDATE dbo.sp_sign_document SET dir=?,filename=? WHERE document_id=? AND c_code=?', [$dir, $filename, $id, $pr])) {
        throw new RuntimeException('Cannot save document');
    }
    echo json_encode(['success'=>true, 'message'=>'Upload successful']);
} catch (InvalidArgumentException $e) {
    WorkspaceSecurity::deny(400, $e->getMessage());
} catch (Throwable $e) {
    if ($targetFile !== null && is_file($targetFile)) unlink($targetFile);
    error_log('Supplies document upload failed');
    WorkspaceSecurity::deny(500, 'Unable to save document');
}
