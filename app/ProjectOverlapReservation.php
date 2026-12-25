<?php
// The caller owns the transaction. Lock the contract before its reservations.
function projectReservationContract($db, $session, $id) {
    if (empty($session['user_id'])) throw new DomainException('กรุณาเข้าสู่ระบบ');
    $row = $db->GetDataBySQL("SELECT c.sp_tor_contract_id,c.sp_tor_id,c.parent_id,c.i_booking_bg,
        c.c_overlap,c.c_overlap2,c.i_yyyy_overlap,c.i_yyyy_overlap2,c.i_pr_type1,
        CONVERT(varchar(40),CAST(c.f_total_amt AS decimal(28,2))) AS f_total_amt,
        c.dc_cost_id,p.dc_cost2_id,p.po_expense_id,c.dc_expense_budget_type_id
        FROM dbo.sp_tor_contract c WITH (UPDLOCK,HOLDLOCK)
        INNER JOIN dbo.sp_tor p ON p.tor_id=c.sp_tor_id AND p.i_enabled=1
        WHERE c.sp_tor_contract_id=? AND c.i_enabled=1 AND ISNULL(c.parent_id,0)>0", array($id));
    if (!$row) throw new DomainException('กรุณาบันทึกสัญญาย่อยก่อนจองใบกัน');
    if ((int)($session['dc_center_user'] ?? 0) !== 1 && (int)$row['dc_cost_id'] !== (int)($session['dc_cost_id'] ?? 0)) {
        throw new DomainException('ไม่มีสิทธิ์จองเงินของหน่วยงานนี้');
    }
    if (!in_array((int)$row['i_booking_bg'],array(2,3),true)) throw new DomainException('สัญญานี้ไม่ได้ใช้เงินกันเหลื่อม');
    return $row;
}

function projectReservationRows($db, $system, $id) {
    $stmt = $db->QueryParam("SELECT bg_reserve_overlap_id,c_code_overlap,
        CONVERT(varchar(40),CAST(f_amt AS decimal(28,2))) AS f_amt,i_reserve,chk_id,i_finish
        FROM " . DB_NMU_EIS . "bg_reserve_overlap WITH (UPDLOCK,HOLDLOCK)
        WHERE po_id=? AND i_sys=? AND i_enable=1", array($id,$system));
    $rows = array();
    while ($stmt && $row = $db->Fetch($stmt)) $rows[] = $row;
    if ($stmt) $db->FreeSTMT($stmt);
    return $rows;
}

function projectReservationSave($db, $session, $system, $request, $saveSelection = false) {
    $id = (int)($request['id'] ?? 0);
    $slot = (int)($request['slot'] ?? 0);
    if (!in_array($slot, array(1,2), true)) throw new DomainException('กรุณาระบุใบกันใบที่ 1 หรือ 2');
    $contract = projectReservationContract($db,$session,$id);
    $savedCode = trim((string)$contract[$slot === 1 ? 'c_overlap' : 'c_overlap2']);
    $code = trim((string)($request['code'] ?? ''));
    $selectedDocument = null;
    $scopedRows = null;
    if ($saveSelection) {
        $scopedRows = array();
        $selectionStmt = projectOverlapRows($db,(int)$contract['parent_id'],$id);
        while ($selectionStmt && $row = $db->Fetch($selectionStmt)) $scopedRows[] = $row;
        if ($selectionStmt) $db->FreeSTMT($selectionStmt);
        $selectedDocument = projectOverlapSelection($db,$scopedRows,(int)$contract['parent_id'],$id,$code);
        if (!$selectedDocument) throw new DomainException('กรุณาเลือกใบกันที่อยู่ในขอบเขตหน่วยงานของสัญญา');
    } elseif ($code === '' || $code !== $savedCode) {
        throw new DomainException('กรุณาบันทึกเลขใบกันในสัญญาย่อยก่อนจองเงิน');
    }
    if ($code === trim((string)$contract[$slot === 1 ? 'c_overlap2' : 'c_overlap'])) throw new DomainException('ใบกันใบที่ 1 และ 2 ต้องไม่ซ้ำกัน');
    $amount = projectOverlapCents($request['amount'] ?? '');
    $limit = projectOverlapCents($contract['f_total_amt']);
    if ($amount === null || $amount <= 0 || $limit === null) throw new DomainException('กรุณาระบุยอดจองมากกว่า 0 ให้ถูกต้อง');
    $rows = projectReservationRows($db,$system,$id);
    $existing = null;
    $total = $amount;
    if ((int)$contract['i_booking_bg'] === 3) {
        $annual = $db->GetDataBySQL("SELECT CONVERT(varchar(40),CAST(ISNULL(SUM(CAST(f_amt AS decimal(28,2))),0) AS decimal(28,2)))
            FROM ".DB_NMU_EIS."bg_reserve_money WITH (UPDLOCK,HOLDLOCK)
            WHERE po_id=? AND pr_id=? AND i_sys=? AND i_enable=1 AND i_reserve=2",array($id,$contract['sp_tor_id'],$system));
        $annualCents = projectOverlapCents($annual);
        if ($annualCents === null) throw new DomainException('ตรวจสอบยอดจองเงินประจำปีไม่สำเร็จ');
        $total += $annualCents;
    }
    foreach ($rows as $row) {
        if ($saveSelection && $savedCode !== '' && $savedCode !== $code && $row['c_code_overlap'] === $savedCode) {
            throw new DomainException('ใบกันเดิมมีรายการจองอยู่ กรุณายกเลิกรายการจองเดิมก่อนเปลี่ยนเลขใบกัน');
        }
        if ($row['c_code_overlap'] === $code) {
            if ($existing || (int)$row['i_reserve'] !== 2 || (int)$row['chk_id'] > 0 || (int)$row['i_finish'] === 1) {
                throw new DomainException('ใบกันนี้มีรายการซ้ำหรือถูกใช้ตรวจรับแล้ว กรุณาตรวจสอบรายการจองเดิม');
            }
            $existing = $row;
        } else {
            $other = projectOverlapCents($row['f_amt']);
            if ($other === null || $other < 0) throw new DomainException('ยอดจองเดิมไม่ถูกต้อง');
            $total += $other;
        }
    }
    $warnings = array();
    if ($total > $limit) $warnings[] = 'ยอดจองใบกันรวมเกินวงเงินสัญญาย่อย';
    if ($scopedRows === null) {
        $scopedRows = array();
        $balanceStmt = projectOverlapRows($db,(int)$contract['parent_id'],$id);
        while ($balanceStmt && $balance = $db->Fetch($balanceStmt)) $scopedRows[] = $balance;
        if ($balanceStmt) $db->FreeSTMT($balanceStmt);
    }
    foreach ($scopedRows as $balance) {
        if ((string)$balance['c_code_ref'] === $code) {
            $available = projectOverlapCents($balance['available'] ?? '');
            if ($available !== null && $amount > $available) $warnings[] = 'ยอดเงินคงเหลือในใบกันไม่เพียงพอ';
        }
    }
    if ($warnings && (string)($request['confirmed'] ?? '') !== '1') {
        return array('success'=>false,'needs_confirmation'=>true,'msg'=>implode('<br>',$warnings).' ต้องการบันทึกต่อหรือไม่?');
    }
    // Metadata comes from the saved contract and budget document, never client IDs.
    $doc = $db->GetDataBySQL("SELECT TOP 1 i_year,dc_cost_id FROM " . DB_NMU_EIS . "vw_bg_budget_overlap WHERE c_code_ref=?", array($code));
    $year = $doc ? $doc['i_year'] : $contract[$slot === 1 ? 'i_yyyy_overlap' : 'i_yyyy_overlap2'];
    if (!(int)$year) throw new DomainException('ไม่พบปีของใบกัน กรุณาบันทึกข้อมูลใบกันก่อน');
    $decimal = number_format($amount/100,2,'.','');
    if ($existing) {
        $reserveId = (int)$existing['bg_reserve_overlap_id'];
        $db->QueryParam("UPDATE " . DB_NMU_EIS . "bg_reserve_overlap SET f_amt=?,d_update=GETDATE()
            WHERE bg_reserve_overlap_id=? AND po_id=? AND i_sys=? AND i_enable=1 AND i_reserve=2",
            array($decimal,$reserveId,$id,$system));
    } else {
        $reserveId = $db->GetDataBySQL("SET NOCOUNT ON; INSERT INTO " . DB_NMU_EIS . "bg_reserve_overlap
            (c_code_overlap,f_amt,pr_id,po_id,chk_id,i_year,i_pr_type,i_reserve,dc_cost_id,
             dc_budget_type_id,bg_expense_id,i_sys,i_enable,i_finish,i_last,d_create,d_update)
            OUTPUT INSERTED.bg_reserve_overlap_id
            VALUES (?,?,?,?,0,?,?,2,?,?,?,?,1,0,0,GETDATE(),GETDATE())",
            array($code,$decimal,$contract['sp_tor_id'],$id,$year,$contract['i_pr_type1'] ?: 1,
                $doc ? $doc['dc_cost_id'] : $contract['dc_cost2_id'],
                $contract['dc_expense_budget_type_id'],$contract['po_expense_id'],$system));
        if (!$reserveId) throw new RuntimeException('Cannot insert reservation');
    }
    $link = $slot === 1 ? ',bg_reserve_overlap_id=?' : '';
    $params = array($session['user_id'],$session['dc_cost_id']);
    if ($slot === 1) $params[] = $reserveId;
    if ($saveSelection) {
        $link .= $slot === 1 ? ',c_overlap=?,i_yyyy_overlap=?,bg_budget_dtl_overlap_id=?' : ',c_overlap2=?,i_yyyy_overlap2=?';
        $params[] = $code;
        $params[] = $year;
        if ($slot === 1) $params[] = $selectedDocument['id'];
    }
    $params[] = $id;
    $db->QueryParam("UPDATE dbo.sp_tor_contract SET i_overlap=2,dc_user_update_id=?,dc_user_update_cost_id=?,d_update=GETDATE(){$link}
        WHERE sp_tor_contract_id=?",$params);
    return array('success'=>true,'msg'=>'บันทึกจองใบกันเรียบร้อยแล้ว','bg_reserve_overlap_id'=>(int)$reserveId,'slot'=>$slot,'code'=>$code,'amount'=>$decimal);
}
