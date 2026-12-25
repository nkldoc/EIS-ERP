<?php
require_once __DIR__ . '/ProjectOverlapReservation.php';
// DatabaseServer's default SQL errors exit before rollback; this endpoint throws instead.
class ProjectReservationDatabase extends DatabaseServer {
    public function QueryParam($sql,$params) {
        $stmt = @sqlsrv_query($this->conn,$sql,$params);
        if ($stmt === false) throw new RuntimeException('Reservation query failed');
        return $stmt;
    }
}
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
$db = null;
$transaction = false;
try {
    if (empty($_SESSION['user_id'])) throw new DomainException('กรุณาเข้าสู่ระบบ');
    $token = hash_hmac('sha256','project-overlap-reserve|'.$projectReservationSystem.'|'.$_SESSION['user_id'],session_id());
    $mode = (string)($_REQUEST['mode'] ?? 'LIST');
    if (!in_array($mode,array('LIST','RESERVE'),true)) throw new DomainException('Invalid action');
    if ($mode === 'RESERVE' && (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST'
        || !hash_equals($token,(string)($_POST['csrf_token'] ?? '')))) throw new DomainException('กรุณาเปิดหน้าจองใบกันใหม่');
    $db = new ProjectReservationDatabase();
    $db->BeginTran();
    $transaction = true;
    if ($mode === 'LIST') {
        $contract = projectReservationContract($db,$_SESSION,(int)($_REQUEST['id'] ?? 0));
        $rows = projectReservationRows($db,$projectReservationSystem,$contract['sp_tor_contract_id']);
        $result = array('success'=>true,'csrf_token'=>$token,'rows'=>$rows,'f_total_amt'=>$contract['f_total_amt']);
        if (!empty($projectReservationSaveSelection)) {
            $documents = array();
            $documentStmt = projectOverlapRows($db,(int)$contract['parent_id'],(int)$contract['sp_tor_contract_id']);
            while ($documentStmt && $document = $db->Fetch($documentStmt)) $documents[] = $document;
            if ($documentStmt) $db->FreeSTMT($documentStmt);
            $result['documents'] = $documents;
            $result['pr_id'] = (int)$contract['sp_tor_id'];
            $result['po_id'] = (int)$contract['sp_tor_contract_id'];
        }
    } else {
        $result = projectReservationSave($db,$_SESSION,$projectReservationSystem,$_POST,!empty($projectReservationSaveSelection));
    }
    if (!$db->CommitTran()) throw new RuntimeException('Reservation commit failed');
    $transaction = false;
    echo json_encode($result,JSON_UNESCAPED_UNICODE);
} catch (Throwable $error) {
    if ($transaction) $db->RollBackTran();
    if (!$error instanceof DomainException) error_log('PROJECT_OVERLAP_RESERVE '.$error->getMessage());
    echo json_encode(array('success'=>false,'msg'=>$error instanceof DomainException ? $error->getMessage() : 'บันทึกจองใบกันไม่สำเร็จ กรุณาลองใหม่'),JSON_UNESCAPED_UNICODE);
}
