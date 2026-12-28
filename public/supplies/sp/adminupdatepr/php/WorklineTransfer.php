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
    if (!in_array($action,array('preview','save','history'),true)) throw new InvalidArgumentException('คำสั่งไม่ถูกต้อง');
    if ($action==='history') {
        $start=max(0,(int)($_POST['start'] ?? 0));
        $limit=min(100,max(1,(int)($_POST['limit'] ?? 50)));
        $from=" FROM NMU_ERPLOG..sys_log_change l LEFT JOIN dbo.sp_tor t ON t.tor_id=l.row_id LEFT JOIN dbo.sp_department src ON CONVERT(varchar(30),src.dc_department_id)=l.old_value LEFT JOIN dbo.sp_department dst ON CONVERT(varchar(30),dst.dc_department_id)=l.new_value LEFT JOIN dbo.sp_department cur ON cur.dc_department_id=t.dc_department_id LEFT JOIN dbo.sp_emp owner ON owner.sp_emp_id=t.sp_emp_id LEFT JOIN dbo.dc_user u ON u.dc_user_id=l.user_id WHERE l.table_name='sp_tor' AND l.field_name='dc_department_id' AND l.remarks LIKE 'Workline transfer %'";
        $count=$rows('SELECT COUNT(*) AS total'.$from);
        $data=$rows("SELECT CONVERT(varchar(23),l.date_create,121) AS transferred_at,l.row_id,t.c_code AS pr_code,t.c_name AS pr_name,t.i_pr_year AS pr_year,l.old_value AS source_workline_id,l.new_value AS target_workline_id,COALESCE(src.c_name,l.old_value) AS source_name,COALESCE(dst.c_name,l.new_value) AS target_name,t.dc_department_id AS current_workline_id,cur.c_name AS current_workline_name,t.sp_emp_id AS current_owner_id,owner.c_name AS current_owner_name,u.c_full_name AS actor_name,l.user_id,l.remarks,CASE WHEN l.remarks LIKE '%; mode=unassigned' THEN 'unassigned' WHEN l.remarks LIKE '%; mode=all' THEN 'all' ELSE 'unknown' END AS transfer_mode".$from.' ORDER BY l.date_create DESC,l.row_id DESC,l.old_value,l.new_value OFFSET ? ROWS FETCH NEXT ? ROWS ONLY',array($start,$limit));
        worklineTransferReply(array('success'=>true,'total'=>(int)$count[0]['total'],'data'=>$data));
    }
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
