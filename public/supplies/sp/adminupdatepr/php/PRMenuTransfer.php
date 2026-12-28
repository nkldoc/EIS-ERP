<?php
require '../../../conf/config.php';
require '../../../lib/database/DatabaseServer.php';
require __DIR__.'/PRMenuTransferService.php';
require_once dirname(__DIR__,5).'/app/WorkspaceSecurity.php';
header('Content-Type: application/json; charset=utf-8');
function prMenuTransferReply($data) {echo json_encode($data,JSON_UNESCAPED_UNICODE);exit;}
if (empty($_SESSION['user_id'])) prMenuTransferReply(array('success'=>false,'msg'=>'กรุณาเข้าสู่ระบบ'));
$db=new DatabaseServer();$transaction=false;
try {
    $query=function($sql,$params=array())use($db){
        $stmt=@sqlsrv_query($db->conn,$sql,$params);
        if ($stmt===false) {error_log('PRMenuTransfer: '.json_encode(sqlsrv_errors()));throw new RuntimeException('อ่านหรือบันทึกข้อมูลไม่สำเร็จ กรุณาลองใหม่');}
        return $stmt;
    };
    $rows=function($sql,$params=array())use($query){
        $stmt=$query($sql,$params);$data=array();while($row=sqlsrv_fetch_array($stmt,SQLSRV_FETCH_ASSOC))$data[]=$row;
        sqlsrv_free_stmt($stmt);return $data;
    };
    $permission=$rows('SELECT TOP 1 u.dc_user_id FROM dbo.dc_user u JOIN dbo.dc_menu m ON m.c_filelocation=? AND m.i_enable=1 AND m.i_delete=2 WHERE u.dc_user_id=? AND (u.i_type_user=2 OR EXISTS(SELECT 1 FROM dbo.dc_user_menu p WHERE p.dc_menu_id=m.dc_menu_id AND p.dc_user_id=u.dc_user_id))',array('sp-AdminUpdatePR',$_SESSION['user_id']));
    if (!$permission) throw new InvalidArgumentException('ไม่มีสิทธิ์ย้ายสถานะเมนู PR');
    if (($_SERVER['REQUEST_METHOD'] ?? '')!=='POST') throw new InvalidArgumentException('คำสั่งไม่ถูกต้อง');
    $action=$_POST['action'] ?? '';
    if ($action==='options') {
        $departments=$rows('SELECT dc_department_id AS id,c_name AS label FROM dbo.sp_department ORDER BY c_name,i_seq');
        $employees=$rows("SELECT sp_emp_id AS id,dc_department_id,CONCAT(c_name,N' [',emp_code,N']') AS label FROM dbo.sp_emp ORDER BY c_name");
        $statuses=$rows("SELECT sp_status_hdr_id AS id,c_code AS code,CONCAT(c_code,N' - ',c_name) AS label FROM dbo.sp_status_hdr WHERE c_code IS NOT NULL AND c_code<>'' ORDER BY c_code,sp_status_hdr_id");
        prMenuTransferReply(array('success'=>true,'departments'=>$departments,'employees'=>$employees,'statuses'=>$statuses));
    }
    if ($action==='search') {
        unset($_SESSION['pr_menu_transfer_preview']);
        list($where,$params)=prMenuTransferWhere($_POST);
        $data=$rows(prMenuTransferSelect().' WHERE '.$where.' ORDER BY t.tor_id DESC',$params);
        $preview=prMenuTransferPreview($data);$_SESSION['pr_menu_transfer_preview']=$preview;
        prMenuTransferReply(array('success'=>true,'data'=>$data,'total'=>count($data),'token'=>$preview['token']));
    }
    if ($action==='history') {
        $start=max(0,(int)($_POST['start'] ?? 0));$limit=min(100,max(1,(int)($_POST['limit'] ?? 50)));
        $q=trim((string)($_POST['q'] ?? ''));
        if (strlen($q)>600) throw new InvalidArgumentException('คำค้นยาวเกินไป');
        $from=" FROM NMU_ERPLOG..sys_log_change l LEFT JOIN dbo.sp_tor t ON t.tor_id=l.row_id
            LEFT JOIN dbo.sp_status_hdr old ON l.field_name='tor_status_id' AND CONVERT(varchar(30),old.sp_status_hdr_id)=l.old_value
            LEFT JOIN dbo.sp_status_hdr dest ON l.field_name='tor_status_id' AND CONVERT(varchar(30),dest.sp_status_hdr_id)=l.new_value
            LEFT JOIN dbo.sp_department src ON l.field_name='dc_department_id' AND CONVERT(varchar(30),src.dc_department_id)=l.old_value
            LEFT JOIN dbo.sp_department dst ON l.field_name='dc_department_id' AND CONVERT(varchar(30),dst.dc_department_id)=l.new_value
            LEFT JOIN dbo.dc_user u ON u.dc_user_id=l.user_id
            WHERE l.table_name='sp_tor' AND (l.field_name='tor_status_id' OR (l.field_name='dc_department_id' AND (l.remarks LIKE 'Workline transfer %' OR l.remarks LIKE 'PR menu transfer %' OR l.remarks LIKE 'Admin workline reset %')))";
        $params=array();
        if($q!==''){$from.=' AND (t.c_code LIKE ? OR t.c_name LIKE ?)';$params=array('%'.$q.'%','%'.$q.'%');}
        $count=$rows('SELECT COUNT(*) AS total'.$from,$params);
        $sql="SELECT CONVERT(varchar(23),l.date_create,121) AS moved_at,l.row_id,t.c_code AS pr_code,t.c_name AS pr_name,t.i_pr_year,
            l.field_name,l.old_value,l.new_value,
            CASE WHEN l.field_name='tor_status_id' THEN CONCAT(old.c_code,N' - ',old.c_name) ELSE src.c_name END AS old_label,
            CASE WHEN l.field_name='tor_status_id' THEN CONCAT(dest.c_code,N' - ',dest.c_name) ELSE dst.c_name END AS new_label,
            u.c_full_name AS actor_name,l.user_id,l.remarks";
        $data=$rows($sql.$from.' ORDER BY l.date_create DESC,l.row_id DESC,l.field_name,l.old_value,l.new_value OFFSET ? ROWS FETCH NEXT ? ROWS ONLY',array_merge($params,array($start,$limit)));
        prMenuTransferReply(array('success'=>true,'data'=>$data,'total'=>(int)$count[0]['total']));
    }
    if ($action!=='save') throw new InvalidArgumentException('คำสั่งไม่ถูกต้อง');
    if (!WorkspaceSecurity::validCsrf($_POST['csrf_token'] ?? null)) throw new InvalidArgumentException('กรุณาเปิดหน้าใหม่แล้วลองอีกครั้ง');
    $preview=$_SESSION['pr_menu_transfer_preview'] ?? array();
    $ids=prMenuTransferSelection($_POST,$preview);
    $target=prMenuTransferId($_POST['target'] ?? null);
    $reason=trim((string)($_POST['reason'] ?? ''));
    $reasonLength=preg_match_all('/./us',$reason);
    if ($reason==='' || $reasonLength===false || $reasonLength>100) throw new InvalidArgumentException('กรุณาระบุเหตุผลไม่เกิน 100 ตัวอักษร');
    $clear=$_POST['clear_department'] ?? '0';
    if (!in_array($clear,array('0','1'),true)) throw new InvalidArgumentException('ตัวเลือกสายงานไม่ถูกต้อง');
    if (!sqlsrv_begin_transaction($db->conn)) throw new RuntimeException('เริ่มบันทึกไม่สำเร็จ');
    $transaction=true;
    $status=$rows('SELECT sp_status_hdr_id AS id,c_code AS code FROM dbo.sp_status_hdr WITH (UPDLOCK,HOLDLOCK) WHERE sp_status_hdr_id=? AND c_code IS NOT NULL AND c_code<>?',array($target,''));
    if (!$status) throw new InvalidArgumentException('ไม่พบสถานะเมนูปลายทาง');
    $data=$rows(prMenuTransferSelect(true).' WHERE t.tor_id IN ('.implode(',',array_fill(0,count($ids),'?')).') ORDER BY t.tor_id',$ids);
    prMenuTransferValidateRows($data,$ids,$preview);
    $batch=bin2hex(random_bytes(8));
    $clearDepartment=$clear==='1' || $status[0]['code']==='ST0003';
    $result=prMenuTransferSave($query,$data,$target,$clearDepartment,(int)$_SESSION['user_id'],$_SESSION['dc_cost_id'] ?? null,$reason,$batch);
    if (!sqlsrv_commit($db->conn)) throw new RuntimeException('ยืนยันบันทึกไม่สำเร็จ');
    $transaction=false;unset($_SESSION['pr_menu_transfer_preview']);
    prMenuTransferReply(array_merge(array('success'=>true,'msg'=>'บันทึกการย้ายสถานะเมนูแล้ว'),$result));
} catch (Throwable $e) {
    if ($transaction) sqlsrv_rollback($db->conn);
    if (($_POST['action'] ?? '')==='save') unset($_SESSION['pr_menu_transfer_preview']);
    prMenuTransferReply(array('success'=>false,'msg'=>$e->getMessage()));
}
