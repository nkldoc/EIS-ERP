<?php
include('../../../conf/config.php');
include('../../../lib/database/DatabaseServer.php');
header('Content-Type: application/json; charset=utf-8');
$db = new DatabaseServer();
function respond($data) { echo json_encode($data); exit; }
if (empty($_SESSION['user_id'])) respond(array('success' => false, 'msg' => 'กรุณาเข้าสู่ระบบ'));
$permission = $db->GetDataBySQL(
    'SELECT TOP 1 a.dc_menu_id, ISNULL(u.i_type_user,0) AS user_type FROM dc_menu a JOIN dc_user u ON u.dc_user_id=? WHERE a.c_filelocation=? AND a.i_enable=1 AND a.i_delete=2 AND (u.i_type_user=2 OR EXISTS (SELECT 1 FROM dc_user_menu b WHERE b.dc_menu_id=a.dc_menu_id AND b.dc_user_id=u.dc_user_id))',
    array($_SESSION['user_id'], 'sp-AdminUpdatePR')
);
if (!$permission) respond(array('success' => false, 'msg' => 'ไม่มีสิทธิ์เข้าถึงเมนูนี้'));
$action = isset($_REQUEST['action']) ? $_REQUEST['action'] : '';
if ($action === 'product_type_info' || $action === 'save_product_type') {
    $prId = filter_var($_REQUEST['id'] ?? 0, FILTER_VALIDATE_INT);
    $detailId = filter_var($_REQUEST['detail_id'] ?? 0, FILTER_VALIDATE_INT);
    if (!$prId || !$detailId) respond(array('success'=>false, 'msg'=>'ไม่พบ PR หรือรายการย่อย'));
    $row = $db->GetDataBySQL('SELECT s.i_product_type AS header_type,d.i_product_type AS detail_type,d.i_hire_type,s.i_purchase FROM sp_tor s INNER JOIN sp_tor_dtl d ON d.sp_tor_id=s.tor_id WHERE s.tor_id=? AND d.sp_tor_dtl_id=? AND s.i_enabled=1', array($prId,$detailId));
    if (!$row) respond(array('success'=>false, 'msg'=>'ไม่พบรายการย่อยของ PR นี้'));
    if ($action === 'product_type_info') respond(array('success'=>true,'data'=>$row));
    if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') respond(array('success'=>false,'msg'=>'ต้องบันทึกด้วย POST'));
    $type = filter_var($_POST['product_type'] ?? '', FILTER_VALIDATE_INT);
    if ($type === false || !in_array($type,array(0,1,2),true)) respond(array('success'=>false,'msg'=>'กรุณาเลือก ไม่มีของ วัสดุ หรือครุภัณฑ์'));
    if (!sqlsrv_begin_transaction($db->conn)) respond(array('success'=>false,'msg'=>'ไม่สามารถเริ่มบันทึกข้อมูล'));
    // This editor is for PRs before contract creation. Existing contracts use the
    // inspection editor, which also checks accounting and downstream documents.
    $contract = $db->QueryParam('SELECT sp_tor_contract_id FROM sp_tor_contract WITH (UPDLOCK,HOLDLOCK) WHERE sp_tor_id=? AND i_enabled=1',array($prId));
    if (!$contract || $db->Fetch($contract)) {
        sqlsrv_rollback($db->conn);
        respond(array('success'=>false,'msg'=>'มีสัญญาแล้ว กรุณาแก้ประเภทผ่านหน้ารายละเอียดสัญญา/ตรวจรับ'));
    }
    $detail = $db->QueryParam('UPDATE sp_tor_dtl SET i_product_type=?,i_hire_type=? WHERE sp_tor_dtl_id=? AND sp_tor_id=?',array($type,$type===0?0:1,$detailId,$prId));
    $header = $detail ? $db->QueryParam('UPDATE s SET i_product_type=(SELECT CASE WHEN COUNT(DISTINCT CASE WHEN d.i_product_type=3 THEN 1 ELSE ISNULL(d.i_product_type,0) END)=1 THEN MAX(CASE WHEN d.i_product_type=3 THEN 1 ELSE ISNULL(d.i_product_type,0) END) ELSE 0 END FROM sp_tor_dtl d WHERE d.sp_tor_id=s.tor_id),dc_user_update_id=?,dc_user_update_cost_id=?,d_update=GETDATE() FROM sp_tor s WHERE s.tor_id=?',array($_SESSION['user_id'],$_SESSION['dc_cost_id'] ?? null,$prId)) : false;
    if (!$header || !sqlsrv_commit($db->conn)) {
        sqlsrv_rollback($db->conn);
        respond(array('success'=>false,'msg'=>'บันทึกไม่สำเร็จ กรุณาลองใหม่'));
    }
    respond(array('success'=>true,'msg'=>'บันทึกประเภทของรายการย่อยและสรุปหัว PR แล้ว'));
}
respond(array('success'=>false,'msg'=>'Invalid action'));
