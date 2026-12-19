<?php
// Retired Java session demonstration.
http_response_code(410);
header('Content-Type: application/json; charset=utf-8');
echo json_encode(['success'=>false, 'msg'=>'Endpoint retired']);
