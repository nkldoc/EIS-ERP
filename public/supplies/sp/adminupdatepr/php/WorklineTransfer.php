<?php
require '../../../conf/config.php';
require '../../../lib/database/DatabaseServer.php';
require __DIR__.'/WorklineTransferService.php';
header('Content-Type: application/json; charset=utf-8');
function worklineTransferReply($data) { echo json_encode($data,JSON_UNESCAPED_UNICODE); exit; }
if (empty($_SESSION['user_id'])) worklineTransferReply(array('success'=>false,'msg'=>'กรุณาเข้าสู่ระบบ'));
$db = new DatabaseServer();
$transaction = false;
try {
    $query = function($sql,$params=array()) use ($db) {
        $stmt = @sqlsrv_query($db->conn,$sql,$params);
        if ($stmt === false) {
            error_log('Workline transfer: '.json_encode(sqlsrv_errors()));
            throw new RuntimeException('ไม่สามารถอ่านหรือบันทึกข้อมูลได้ ข้อมูลการย้ายยังไม่ถูกบันทึก');
        }
        return $stmt;
    };
    $rows = function($sql,$params=array()) use ($query) {
        $stmt=$query($sql,$params);$result=array();
        while ($row=sqlsrv_fetch_array($stmt,SQLSRV_FETCH_ASSOC)) $result[]=$row;
        sqlsrv_free_stmt($stmt);return $result;
    };
    // Match the existing AdminUpdatePR management permission, checked server-side.
    $permission=$rows('SELECT TOP 1 u.dc_user_id FROM dbo.dc_user u JOIN dbo.dc_menu m ON m.c_filelocation=? AND m.i_enable=1 AND m.i_delete=2 WHERE u.dc_user_id=? AND (u.i_type_user=2 OR EXISTS(SELECT 1 FROM dbo.dc_user_menu p WHERE p.dc_menu_id=m.dc_menu_id AND p.dc_user_id=u.dc_user_id))',array('sp-AdminUpdatePR',$_SESSION['user_id']));
    if (!$permission) throw new InvalidArgumentException('ไม่มีสิทธิ์จัดการสายงาน');
    if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') throw new InvalidArgumentException('คำสั่งไม่ถูกต้อง');
    $action=$_POST['action'] ?? '';
    if (!in_array($action,array('preview','save'),true)) throw new InvalidArgumentException('คำสั่งไม่ถูกต้อง');
    list($source,$target)=worklineTransferInput($_POST);
    $mode=worklineTransferMode($_POST);
    if ($action==='save') {
        $preview=$_SESSION['workline_transfer_preview'] ?? array();
        if (!$preview || time()-$preview['created_at']>900 || $preview['source']!==$source || $preview['target']!==$target || ($preview['mode'] ?? 'all')!==$mode
            || !hash_equals($preview['token'],(string)($_POST['token'] ?? ''))) {
            throw new InvalidArgumentException('กรุณาตรวจสอบรายการก่อนย้ายอีกครั้ง');
        }
    }
    if (!sqlsrv_begin_transaction($db->conn)) throw new RuntimeException('ไม่สามารถเริ่มบันทึกข้อมูล');
    $transaction=true;
    $snapshot=worklineTransferSnapshot($rows,$source,$target,$mode);
    $fingerprint=worklineTransferFingerprint($snapshot);
    if ($action==='preview') {
        if (!sqlsrv_commit($db->conn)) throw new RuntimeException('ไม่สามารถตรวจสอบรายการ');
        $transaction=false;
        $token=bin2hex(random_bytes(32));
        $_SESSION['workline_transfer_preview']=array('source'=>$source,'target'=>$target,'mode'=>$mode,'created_at'=>time(),'token'=>$token,'fingerprint'=>$fingerprint);
        worklineTransferReply(array('success'=>true,'data'=>$snapshot,'token'=>$token));
    }
    if (!hash_equals($preview['fingerprint'],$fingerprint)) throw new InvalidArgumentException('ข้อมูลมีการเปลี่ยนแปลง กรุณาตรวจสอบรายการก่อนย้ายใหม่');
    $changed=worklineTransferSave($query,$snapshot,(int)$_SESSION['user_id'],(int)($_SESSION['dc_cost_id'] ?? 0));
    if (!sqlsrv_commit($db->conn)) throw new RuntimeException('บันทึกไม่สำเร็จ');
    $transaction=false;unset($_SESSION['workline_transfer_preview']);
    worklineTransferReply(array('success'=>true,'changed'=>$changed,'msg'=>'ย้ายสายงานเรียบร้อยแล้ว'));
} catch (Exception $e) {
    if ($transaction) sqlsrv_rollback($db->conn);
    worklineTransferReply(array('success'=>false,'msg'=>$e->getMessage()));
}
