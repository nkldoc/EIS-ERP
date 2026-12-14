<?php
require_once __DIR__.'/prOverlapSelection.php';
function prOverlapReserve($db, $session, $id, $expectedDocumentId = 0) {
    $pr = $db->GetDataBySQL("SELECT tor_id,i_type_bg,i_overlap,c_overlap,i_yyyy_overlap,dc_cost2_id,
        f_total_amt,i_pr_type1,dc_expense_budget_type_id,po_expense_id,
        (SELECT TOP 1 r.bg_reserve_overlap_id FROM ".DB_NMU_EIS."bg_reserve_overlap r
         WHERE r.pr_id=p.tor_id AND r.i_sys=".(int)I_SYS." AND r.i_enable=1 AND r.i_reserve=1) AS bg_reserve_overlap_id
        FROM dbo.sp_tor p WITH (UPDLOCK,HOLDLOCK) WHERE tor_id=? AND i_enabled=1", array($id));
    if (!$pr || (int)$pr['i_type_bg']!==4 || empty($pr['c_overlap'])) throw new DomainException('Save the PR and overlap document first');
    if (!prOverlapIsAdmin($session) && (int)$pr['dc_cost2_id']!==(int)($session['dc_cost_id'] ?? 0)) throw new DomainException('PR is outside your department');
    $existing=$db->GetDataBySQL("SELECT TOP 1 bg_reserve_overlap_id FROM ".DB_NMU_EIS."bg_reserve_overlap WITH (UPDLOCK,HOLDLOCK)
        WHERE pr_id=? AND i_sys=? AND i_enable=1 AND i_reserve=1",array($id,I_SYS));
    if ($existing || !empty($pr['bg_reserve_overlap_id'])) throw new DomainException('This PR already has an overlap reservation');
    if ((int)$pr['i_overlap']!==1) throw new DomainException('Confirm the overlap document before reserving');
    // Serialize reservations for this document before recalculating its balance.
    $lock=$db->QueryParam("SELECT bg_reserve_overlap_id FROM ".DB_NMU_EIS."bg_reserve_overlap WITH (UPDLOCK,HOLDLOCK)
        WHERE c_code_overlap=? AND i_year=?",array($pr['c_overlap'],$pr['i_yyyy_overlap']));
    if (!$lock) throw new RuntimeException('Cannot lock overlap reservations');
    $db->FreeSTMT($lock);
    list($sql,$params)=prOverlapQuery($session);
    $stmt=$db->QueryParam($sql,$params); $doc=null;
    while ($stmt && ($row=$db->Fetch($stmt))) {
        if ($row['c_code_ref']===$pr['c_overlap'] && (int)$row['i_year']===(int)$pr['i_yyyy_overlap']) { $doc=$row;break; }
    }
    if ($stmt) $db->FreeSTMT($stmt);
    prOverlapValidate($doc,$pr['dc_cost2_id'],prOverlapIsAdmin($session), $session);
    if ($expectedDocumentId>0 && (int)$doc['id']!==$expectedDocumentId) throw new DomainException('Save the selected overlap document before reserving');
    $amount=round((float)$pr['f_total_amt'],2);
    if ($amount<=0 || $amount>round((float)$doc['f_remain'],2)) throw new DomainException('Insufficient overlap balance for this PR');
    $reserve=$db->GetDataBySQL("SET NOCOUNT ON; INSERT INTO ".DB_NMU_EIS."bg_reserve_overlap
        (c_code_overlap,f_amt,pr_id,po_id,chk_id,i_year,i_pr_type,i_reserve,dc_cost_id,dc_budget_type_id,
         bg_expense_id,i_sys,i_enable,i_finish,i_last,d_create,d_update)
        OUTPUT INSERTED.bg_reserve_overlap_id
        VALUES (?,?,?,0,0,?,?,1,?,?,?, ?,1,0,1,GETDATE(),GETDATE())",
        array($pr['c_overlap'],$amount,$id,$pr['i_yyyy_overlap'],$pr['i_pr_type1'],
            $doc['dc_cost_id'],$pr['dc_expense_budget_type_id'],$pr['po_expense_id'],I_SYS));
    if (!$reserve) throw new RuntimeException('Cannot create overlap reservation');
    $updated=$db->QueryParam("UPDATE dbo.sp_tor SET i_overlap=2,
        dc_user_update_id=?,dc_user_update_cost_id=?,d_update=GETDATE() WHERE tor_id=?",
        array($session['user_id'],$session['dc_cost_id'],$id));
    if (!$updated) throw new RuntimeException('Cannot link overlap reservation');
    $db->FreeSTMT($updated);
    return $reserve;
}

function prOverlapReserveTransaction($db, $session, $id, $expectedDocumentId = 0) {
    // DatabaseServer::BeginTran() returns void; SQL errors terminate inside the wrapper.
    $db->BeginTran();
    try {
        $reserve = prOverlapReserve($db, $session, $id, $expectedDocumentId);
        if (!$db->CommitTran()) throw new RuntimeException('Cannot commit reservation');
        return $reserve;
    } catch (Exception $e) {
        $db->RollBackTran();
        throw $e;
    }
}

function prOverlapReserveError($e) {
    $codes = array(
        'Cannot save overlap selection' => 'PR_OVERLAP_SELECTION',
        'Cannot lock overlap reservations' => 'PR_OVERLAP_LOCK',
        'Cannot create overlap reservation' => 'PR_OVERLAP_INSERT',
        'Cannot link overlap reservation' => 'PR_OVERLAP_LINK',
        'Cannot commit reservation' => 'PR_OVERLAP_COMMIT'
    );
    $code = $codes[$e->getMessage()] ?? 'PR_OVERLAP_DATABASE';
    $messages = array(
        'PR_OVERLAP_SELECTION' => 'Cannot save overlap document selection',
        'PR_OVERLAP_LOCK' => 'ไม่สามารถล็อกข้อมูลใบกันเพื่อจองเงิน',
        'PR_OVERLAP_INSERT' => 'ไม่สามารถสร้างรายการจองใบกัน',
        'PR_OVERLAP_LINK' => 'ไม่สามารถผูกรายการจองกลับ PR',
        'PR_OVERLAP_COMMIT' => 'ไม่สามารถยืนยันการบันทึกการจองใบกัน',
        'PR_OVERLAP_DATABASE' => 'เกิดข้อผิดพลาดขณะจองใบกัน'
    );
    return array('success'=>false, 'error_code'=>$code,
        'msg'=>$e instanceof DomainException ? $e->getMessage() : $messages[$code].' ['.$code.']',
        'api_version'=>'pr-overlap-reserve-v2');
}

function prOverlapSaveSelection($db, $session, $id, $documentId) {
    $pr=$db->GetDataBySQL("SELECT i_type_bg,dc_cost2_id,
        (SELECT TOP 1 r.bg_reserve_overlap_id FROM ".DB_NMU_EIS."bg_reserve_overlap r
         WHERE r.pr_id=p.tor_id AND r.i_sys=".(int)I_SYS." AND r.i_enable=1 AND r.i_reserve=1) AS bg_reserve_overlap_id
        FROM dbo.sp_tor p WITH (UPDLOCK,HOLDLOCK) WHERE tor_id=? AND i_enabled=1",array($id));
    if (!$pr || (int)$pr['i_type_bg']!==4) throw new DomainException('Save this PR as overlap type first');
    if (!prOverlapIsAdmin($session) && (int)$pr['dc_cost2_id']!==(int)($session['dc_cost_id'] ?? 0)) throw new DomainException('PR is outside your department');
    if (!empty($pr['bg_reserve_overlap_id'])) throw new DomainException('This PR already has an overlap reservation');
    $existing=$db->GetDataBySQL("SELECT TOP 1 bg_reserve_overlap_id FROM ".DB_NMU_EIS."bg_reserve_overlap WITH (UPDLOCK,HOLDLOCK)
        WHERE pr_id=? AND i_sys=? AND i_enable=1 AND i_reserve=1",array($id,I_SYS));
    if ($existing) throw new DomainException('This PR already has an overlap reservation');
    if ($documentId<=0) throw new DomainException('Please select an overlap document');
    list($sql,$params)=prOverlapQuery($session,$documentId);
    $doc=prOverlapValidate($db->GetDataBySQL($sql,$params),$pr['dc_cost2_id'],prOverlapIsAdmin($session), $session);
    $stmt=$db->QueryParam("UPDATE dbo.sp_tor SET c_overlap=?,i_yyyy_overlap=?,i_overlap=1,
        dc_user_update_id=?,dc_user_update_cost_id=?,d_update=GETDATE() WHERE tor_id=?",
        array($doc['c_code_ref'],$doc['i_year'],$session['user_id'],$session['dc_cost_id'],$id));
    if (!$stmt) throw new RuntimeException('Cannot save overlap selection');
    $db->FreeSTMT($stmt);
    return $doc;
}
function prOverlapSaveSelectionTransaction($db,$session,$id,$documentId) {
    $db->BeginTran();
    try {
        $doc=prOverlapSaveSelection($db,$session,$id,$documentId);
        if (!$db->CommitTran()) throw new RuntimeException('Cannot commit reservation');
        return $doc;
    } catch (Exception $e) { $db->RollBackTran(); throw $e; }
}
