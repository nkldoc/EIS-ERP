<?php
require_once '../../../conf/config.php';
require_once '../../../lib/database/DatabaseServer.php';
header('Content-Type: application/json; charset=utf-8');
function amountAdminReply($status, $data) {
    http_response_code($status);
    echo json_encode($data, JSON_UNESCAPED_UNICODE);
    exit;
}
if (empty($_SESSION['user_id'])) amountAdminReply(401, array('success'=>false,'msg'=>'กรุณาเข้าสู่ระบบใหม่'));
if (intval($_SESSION['dc_center_user'] ?? 0) !== 1) amountAdminReply(403, array('success'=>false,'msg'=>'เฉพาะ Admin เท่านั้น'));
$save = ($_POST['mode'] ?? '') === 'save';
$input = $save ? $_POST : $_GET;
$id = intval($input['sp_tor_id'] ?? 0);
$contractId = intval($input['sp_tor_contract_id'] ?? 0);
if ($id <= 0) amountAdminReply(400, array('success'=>false,'msg'=>'กรุณาเลือก PR'));
$token = hash_hmac('sha256', 'pr-contract-amount|' . $_SESSION['user_id'] . '|' . $id . '|' . $contractId, session_id());
if ($save && (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST' || !hash_equals($token, (string)($_POST['csrf_token'] ?? '')))) {
    amountAdminReply(403, array('success'=>false,'msg'=>'กรุณาเปิดหน้าจอแก้ไขใหม่'));
}
$db = new DatabaseServer();
$query = function ($sql, $params = array()) use ($db) {
    $stmt = sqlsrv_query($db->conn, $sql, $params);
    if (!$stmt) throw new RuntimeException('อ่านหรือบันทึกข้อมูลไม่สำเร็จ');
    return $stmt;
};
$rows = function ($sql, $params = array()) use ($query) {
    $stmt = $query($sql, $params); $result = array();
    while ($row = sqlsrv_fetch_array($stmt, SQLSRV_FETCH_ASSOC)) $result[] = $row;
    return $result;
};
$transaction = false;
try {
    if ($save) {
        if (!sqlsrv_begin_transaction($db->conn)) throw new RuntimeException('เริ่มรายการไม่สำเร็จ');
        $transaction = true;
    }
    $hint = $save ? ' WITH (UPDLOCK,HOLDLOCK)' : '';
    $pr = $rows('SELECT tor_id,c_code,f_total_amt FROM dbo.sp_tor' . $hint . ' WHERE tor_id=?', array($id));
    if (!$pr) throw new DomainException('ไม่พบ PR');
    $contracts = $rows('SELECT sp_tor_contract_id,c_code,f_total_amt FROM dbo.sp_tor_contract' . $hint .
        ' WHERE sp_tor_id=? AND i_enabled=1' . ($contractId > 0 ? ' AND sp_tor_contract_id=?' : '') . ' ORDER BY sp_tor_contract_id',
        $contractId > 0 ? array($id,$contractId) : array($id));
    if ($contractId > 0 && !$contracts) throw new DomainException('สัญญาไม่ตรงกับ PR หรือยกเลิกแล้ว');
    $contractIds = array_map(function ($row) { return intval($row['sp_tor_contract_id']); }, $contracts);
    // PR and PO reservations only. Inspection reservations have their own amounts.
    $bookings = $rows('SELECT bg_reserve_money_id,po_id,f_amt,i_year,dc_budget_type_id FROM NMU_EIS..bg_reserve_money' . $hint .
        ' WHERE i_sys=1 AND i_enable=1 AND pr_id=? AND ISNULL(chk_id,0)=0
          AND (ISNULL(po_id,0)=0 OR po_id IN (' . ($contractIds ? implode(',', $contractIds) : '0') . ')) ORDER BY bg_reserve_money_id', array($id));
    $snapshot = hash_hmac('sha256', json_encode(array($pr,$contracts,$bookings)), session_id());
    if (!$save) amountAdminReply(200, array('success'=>true,'pr'=>$pr[0],'contracts'=>$contracts,'bookings'=>$bookings,'csrf_token'=>$token,'snapshot'=>$snapshot));
    if (!hash_equals($snapshot, (string)($_POST['snapshot'] ?? ''))) throw new DomainException('ข้อมูลเปลี่ยนแปลงแล้ว กรุณาปิดและเปิดหน้าจอแก้ไขใหม่');
    $reason = trim((string)($_POST['reason'] ?? ''));
    if ($reason === '' || mb_strlen($reason, 'UTF-8') > 1000) throw new InvalidArgumentException('กรุณาระบุเหตุผลไม่เกิน 1,000 ตัวอักษร');
    $amount = function ($value) {
        if (!is_scalar($value) || !preg_match('/^\d{1,13}(?:\.\d{1,2})?$/D', (string)$value)) {
            throw new InvalidArgumentException('วงเงินต้องไม่ติดลบ และมีทศนิยมไม่เกิน 2 ตำแหน่ง');
        }
        return number_format((float)$value, 2, '.', '');
    };
    $prAmount = $amount($_POST['pr_amount'] ?? '');
    $draft = json_decode($_POST['contracts'] ?? '[]', true);
    if (!is_array($draft) || count($draft) !== count($contracts)) throw new InvalidArgumentException('รายการสัญญาไม่ครบถ้วน');
    $changes = array(array('sp_tor','tor_id',$id,$pr[0]['f_total_amt'],$prAmount));
    foreach ($contracts as $contract) {
        $cid = intval($contract['sp_tor_contract_id']);
        if (!array_key_exists($cid,$draft)) throw new InvalidArgumentException('รายการสัญญาไม่ตรงกับ PR');
        $new = $amount($draft[$cid]);
        if ((float)$new > (float)$prAmount) throw new InvalidArgumentException('วงเงินสัญญาต้องไม่เกินวงเงิน PR');
        $periods = $rows('SELECT CASE WHEN COALESCE(SUM(CAST(f_total_amt AS decimal(18,2))),0)>CAST(? AS decimal(18,2)) THEN 1 ELSE 0 END AS exceeds
            FROM dbo.sp_tor_hdr_period WITH (UPDLOCK,HOLDLOCK) WHERE sp_tor_contract_id=? AND i_enabled=1', array($new,$cid));
        if (intval($periods[0]['exceeds']) === 1) throw new InvalidArgumentException('วงเงินสัญญาต่ำกว่ายอดรวมงวดที่ใช้งาน: ' . $contract['c_code']);
        $changes[] = array('sp_tor_contract','sp_tor_contract_id',$cid,$contract['f_total_amt'],$new);
    }
    // A contract-specific editor must also respect other active contracts on this PR.
    $others = $rows('SELECT sp_tor_contract_id,f_total_amt FROM dbo.sp_tor_contract WITH (UPDLOCK,HOLDLOCK) WHERE sp_tor_id=? AND i_enabled=1', array($id));
    $total = 0;
    foreach ($others as $other) $total += (float)($draft[intval($other['sp_tor_contract_id'])] ?? $other['f_total_amt']);
    if (round($total,2) > (float)$prAmount) throw new InvalidArgumentException('วงเงิน PR ต่ำกว่ายอดรวมสัญญาที่ใช้งาน');
    $bookingDraft = json_decode($_POST['bookings'] ?? '{}', true);
    if (!is_array($bookingDraft) || count($bookingDraft) !== count($bookings)) throw new InvalidArgumentException('รายการจองเงินไม่ครบถ้วน กรุณาเปิดหน้าจอใหม่');
    $bookingTotals = array();
    foreach ($bookings as $booking) {
        $bookingId = intval($booking['bg_reserve_money_id']);
        if (!array_key_exists($bookingId,$bookingDraft)) throw new InvalidArgumentException('รายการจองเงินไม่ตรงกับ PR/สัญญา');
        $new = $amount($bookingDraft[$bookingId]);
        $poId = intval($booking['po_id']);
        $bookingTotals[$poId] = ($bookingTotals[$poId] ?? 0) + (float)$new;
    }
    foreach ($bookingTotals as $poId=>$booked) {
        $expected = $poId === 0 ? $prAmount : $draft[$poId];
        if (round($booked,2) !== (float)$expected) throw new InvalidArgumentException('ยอดจองรวมต้องตรงกับวงเงิน ' . ($poId === 0 ? 'PR' : 'สัญญา ID ' . $poId));
    }
    foreach ($changes as $change) {
        list($table,$key,$rowId,$old,$new) = $change;
        if ($old !== null && number_format((float)$old,2,'.','') === $new) continue;
        $query('UPDATE dbo.[' . $table . '] SET f_total_amt=?,d_update=GETDATE(),dc_user_update_id=?,dc_user_update_cost_id=? WHERE [' . $key . ']=?',
            array($new,$_SESSION['user_id'],$_SESSION['dc_cost_id'] ?? null,$rowId));
        $query('INSERT INTO NMU_ERPLOG..sys_log_change (table_name,row_id,row_field,field_name,old_value,new_value,user_id,date_create,remarks) VALUES(?,?,?,?,?,?,?,GETDATE(),?)',
            array($table,$rowId,$key,'f_total_amt',$old,$new,$_SESSION['user_id'],$reason));
    }
    foreach ($bookings as $booking) {
        $bookingId = intval($booking['bg_reserve_money_id']);
        $new = $amount($bookingDraft[$bookingId]);
        if ($booking['f_amt'] !== null && number_format((float)$booking['f_amt'],2,'.','') === $new) continue;
        $query('UPDATE NMU_EIS..bg_reserve_money SET f_amt=?,d_update=GETDATE()
            WHERE bg_reserve_money_id=? AND i_sys=1 AND i_enable=1 AND pr_id=? AND ISNULL(chk_id,0)=0', array($new,$bookingId,$id));
        $query('INSERT INTO NMU_ERPLOG..sys_log_change (table_name,row_id,row_field,field_name,old_value,new_value,user_id,date_create,remarks) VALUES(?,?,?,?,?,?,?,GETDATE(),?)',
            array('bg_reserve_money',$bookingId,'bg_reserve_money_id','f_amt',$booking['f_amt'],$new,$_SESSION['user_id'],$reason));
    }
    if (!sqlsrv_commit($db->conn)) throw new RuntimeException('ยืนยันรายการไม่สำเร็จ');
    $transaction = false;
    amountAdminReply(200, array('success'=>true,'msg'=>'บันทึกวงเงิน PR สัญญา และยอดจองเงิน พร้อมประวัติแล้ว'));
} catch (Throwable $error) {
    if ($transaction) sqlsrv_rollback($db->conn);
    amountAdminReply($error instanceof DomainException ? 409 : ($error instanceof InvalidArgumentException ? 400 : 500), array('success'=>false,'msg'=>$error->getMessage()));
}
