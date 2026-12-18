<?php
require '../../../conf/config.php';
require '../../../lib/database/DatabaseServer.php';
require __DIR__.'/PRLifecycleService.php';
header('Content-Type: application/json; charset=utf-8');
function prLifecycleReply($data) { echo json_encode($data, JSON_UNESCAPED_UNICODE); exit; }
if (empty($_SESSION['user_id'])) prLifecycleReply(array('success'=>false,'msg'=>'กรุณาเข้าสู่ระบบ'));
$db = new DatabaseServer();
$transaction = false;
try {
    $query = function ($sql, $params = array()) use ($db) {
        $stmt = @sqlsrv_query($db->conn,$sql,$params);
        if ($stmt === false) {
            error_log('PRLifecycle: '.json_encode(sqlsrv_errors()));
            throw new RuntimeException('อ่านหรือบันทึกข้อมูลไม่สำเร็จ กรุณาติดต่อผู้ดูแลระบบ');
        }
        return $stmt;
    };
    $rows = function ($sql, $params = array()) use ($query) {
        $stmt = $query($sql,$params); $result = array();
        while ($row = sqlsrv_fetch_array($stmt,SQLSRV_FETCH_ASSOC)) $result[] = $row;
        sqlsrv_free_stmt($stmt);
        return $result;
    };
    $permission = $rows("SELECT u.dc_user_id FROM dbo.dc_user u WHERE u.dc_user_id=? AND (u.i_type_user=2 OR ?=1)
        AND EXISTS (SELECT 1 FROM dbo.dc_menu WHERE c_filelocation=? AND i_enable=1 AND i_delete=2)",array($_SESSION['user_id'],(int)($_SESSION['dc_center_user'] ?? 0),'sp-AdminUpdatePR'));
    if (!$permission) throw new InvalidArgumentException('ช่องทางนี้สำหรับผู้ดูแลระบบเท่านั้น');
    $id = (int)($_REQUEST['id'] ?? 0);
    if ($id <= 0) throw new InvalidArgumentException('กรุณาเลือก PR');
    if (empty($_SESSION['pr_lifecycle_csrf'])) $_SESSION['pr_lifecycle_csrf'] = bin2hex(random_bytes(32));
    $action = $_REQUEST['action'] ?? '';
    if (!in_array($action,array('load','save'),true)) throw new InvalidArgumentException('คำสั่งไม่ถูกต้อง');
    if ($action === 'save' && (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST'
        || !hash_equals($_SESSION['pr_lifecycle_csrf'],(string)($_POST['csrf_token'] ?? '')))) {
        throw new InvalidArgumentException('กรุณาเปิดหน้าต่างใหม่แล้วลองอีกครั้ง');
    }
    if (!sqlsrv_begin_transaction($db->conn)) throw new RuntimeException('เริ่มบันทึกไม่สำเร็จ');
    $transaction = true;
    $targets = prLifecycleTargets($rows,$id);
    $fingerprint = prLifecycleFingerprint($targets);
    $state = (int)$targets[0]['rows'][0]['i_enabled'] === 2 ? 1 : 2;
    $blocked = false;
    foreach ($targets[4]['rows'] as $check) {
        $finance = $rows('SELECT h.sp_check_period_hdr_id FROM dbo.sp_check_period_hdr h
            WHERE h.sp_check_period_hdr_id=? AND (ISNULL(h.po_working_hdr_id,0)<>0
            OR EXISTS (SELECT 1 FROM dbo.sp_withdraw w WITH (UPDLOCK,HOLDLOCK) WHERE w.sp_check_period_hdr_id=h.sp_check_period_hdr_id AND w.i_enable=1)
            OR EXISTS (SELECT 1 FROM dbo.sp_check_billing_dtl b WITH (UPDLOCK,HOLDLOCK) WHERE b.sp_check_period_hdr_id=h.sp_check_period_hdr_id))',array($check['id']));
        if ($finance) $blocked = true;
    }
    if ($action === 'load') {
        $counts = array();
        foreach ($targets as $target) {
            $count = array('label'=>$target['label'],'count'=>count($target['rows']));
            if (!empty($target['reservation'])) {
                $count['amount'] = array_sum(array_column($target['rows'],'f_amt'));
                $count['reservation'] = true;
                $count['ids'] = array_column($target['rows'],'id');
            }
            $counts[] = $count;
        }
        sqlsrv_rollback($db->conn); $transaction = false;
        prLifecycleReply(array('success'=>true,'state'=>$state,'counts'=>$counts,'blocked'=>$blocked,
            'fingerprint'=>$fingerprint,'csrf_token'=>$_SESSION['pr_lifecycle_csrf']));
    }
    if ($blocked) throw new InvalidArgumentException('มีเอกสารเบิกจ่ายแล้ว กรุณาจัดการเอกสารเบิกจ่ายก่อนเปลี่ยนสถานะ PR ทั้งชุด');
    if (!hash_equals($fingerprint,(string)($_POST['fingerprint'] ?? '')) || (int)($_POST['state'] ?? 0) !== $state) {
        throw new InvalidArgumentException('ข้อมูลเปลี่ยนแปลงแล้ว กรุณาเปิดหน้าต่างใหม่');
    }
    $reason = trim((string)($_POST['reason'] ?? ''));
    if ($reason === '' || mb_strlen($reason,'UTF-8') > 150) throw new InvalidArgumentException('กรุณาระบุเหตุผลไม่เกิน 150 ตัวอักษร');
    prLifecycleSave($query,$targets,$state,$reason,$_SESSION['user_id'],$_SESSION['dc_cost_id'] ?? null);
    if (!sqlsrv_commit($db->conn)) throw new RuntimeException('ยืนยันบันทึกไม่สำเร็จ');
    $transaction = false;
    prLifecycleReply(array('success'=>true,'state'=>$state,'msg'=>$state === 2 ? 'ยกเลิก PR และรายการที่เกี่ยวข้องแล้ว' : 'เปิดใช้งาน PR และรายการที่เกี่ยวข้องแล้ว'));
} catch (Throwable $error) {
    if ($transaction) sqlsrv_rollback($db->conn);
    prLifecycleReply(array('success'=>false,'msg'=>$error->getMessage()));
}
