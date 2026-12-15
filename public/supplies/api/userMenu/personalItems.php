<?php
require_once '../../conf/config.php';
require_once '../../lib/database/DatabaseServer.php';
require_once __DIR__.'/personalItemsService.php';
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
try {
    $userId = intval($_SESSION['user_id'] ?? 0);
    if (!$userId) { http_response_code(401); throw new DomainException('กรุณาเข้าสู่ระบบใหม่'); }
    $mode = $_GET['mode'] ?? $_POST['mode'] ?? 'state';
    if (in_array($mode,array('note_save','note_delete','favorite_save'),true) && ($_SERVER['REQUEST_METHOD'] ?? '')!=='POST') {
        http_response_code(405); throw new DomainException('กรุณาบันทึกด้วย POST');
    }
    $db = new DatabaseServer();
    $query = function ($sql,$params) use ($db) {
        $stmt = @sqlsrv_query($db->conn,'SET NOCOUNT ON; '.$sql,$params);
        if (!$stmt) {
            error_log('Supplies personal items SQL: '.print_r(sqlsrv_errors(),true));
            throw new RuntimeException('ไม่สามารถอ่านหรือบันทึกข้อมูล กรุณาตรวจสอบการติดตั้งฐานข้อมูลสมุดโน้ต');
        }
        $rows = array();
        do {
            if (sqlsrv_num_fields($stmt)>0) while ($row=sqlsrv_fetch_array($stmt,SQLSRV_FETCH_ASSOC)) $rows[]=$row;
            $next = sqlsrv_next_result($stmt);
            if ($next === false) {
                if (sqlsrv_errors()) {
                    error_log('Supplies personal items SQL result: '.print_r(sqlsrv_errors(),true));
                    throw new RuntimeException('ไม่สามารถบันทึกข้อมูล กรุณาลองใหม่');
                }
            }
        } while ($next === true);
        return $rows;
    };
    $token = hash_hmac('sha256','supplies-personal-items|'.$userId,session_id());
    $input = in_array($mode,array('note_save','note_delete','favorite_save'),true) ? $_POST : $_GET;
    $data = suppliesPersonalItems($mode,$input,$userId,intval($_SESSION['i_type_user'] ?? 0)===2,$token,$query);
    echo json_encode(array('success'=>true,'data'=>$data),JSON_UNESCAPED_UNICODE);
} catch (Throwable $error) {
    if (http_response_code()===200) http_response_code($error instanceof OutOfBoundsException ? 404 : ($error instanceof RuntimeException ? 500 : 400));
    echo json_encode(array('success'=>false,'msg'=>$error->getMessage()),JSON_UNESCAPED_UNICODE);
}
