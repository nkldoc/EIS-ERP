<?php
include '../../../conf/config.php';
include '../../../lib/database/DatabaseServer.php';
require_once __DIR__.'/checkingPeriodGuard.php';
header('Content-Type: application/json; charset=utf-8');
if (empty($_SESSION['user_id'])) {
    http_response_code(403);
    echo json_encode(array('success'=>false,'msg'=>'กรุณาเข้าสู่ระบบ'), JSON_UNESCAPED_UNICODE);
    exit;
}
try {
    $db = new DatabaseServer();
    $periods = array_map('checkingClosedPeriodBoundary', checkingClosedPeriodRows($db, 12));
    echo json_encode(array('success'=>true,'data'=>$periods ? $periods[0] : null,
        'periods'=>$periods, 'workspace'=>'supplies'), JSON_UNESCAPED_UNICODE);
} catch (Throwable $error) {
    echo json_encode(array('success'=>false,'msg'=>$error->getMessage()), JSON_UNESCAPED_UNICODE);
}
