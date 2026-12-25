<?php
require_once __DIR__ . '/projectOverlap.php';
require_once dirname(__DIR__,5) . '/app/ProjectPeriodFunding.php';

// Called inside the save transaction. Lock the contract first to serialize its period saves.
function projectPeriodBudgetError($db, $request) {
    $contractId = intval($request['sp_tor_contract_id'] ?? 0);
    $periodId = intval($request['sp_tor_hdr_period_id'] ?? 0);
    $editing = $periodId > 0 && ($request['copy_contract_dtl'] ?? '') === 'save';
    $amount = projectOverlapCents($request['f_total_amt'] ?? '');
    if ($amount === null || $amount < 0) return 'กรุณาระบุวงเงินในงวดให้ถูกต้อง';
    $stmt = $db->QueryParam('SELECT CONVERT(varchar(40),CAST(f_total_amt AS decimal(28,2))) AS f_total_amt FROM dbo.sp_tor_contract WITH (UPDLOCK,HOLDLOCK)
        WHERE sp_tor_contract_id=? AND i_enabled=1', array($contractId));
    $contract = $stmt ? $db->Fetch($stmt) : false;
    if (!$contract) return 'ไม่พบสัญญาย่อยที่ใช้งาน';
    $editedPaid = 0;
    if ($editing) {
        $paidApply = projectPeriodAnnualPaidApply('p',3);
        $stmt = $db->QueryParam("SELECT p.sp_tor_hdr_period_id,
            CONVERT(varchar(40),annualPaid.amount) AS annual_paid FROM dbo.sp_tor_hdr_period p WITH (UPDLOCK,HOLDLOCK)
            {$paidApply} WHERE p.sp_tor_hdr_period_id=? AND p.sp_tor_contract_id=? AND p.i_enabled=1", array($periodId,$contractId));
        $editingRow = $stmt ? $db->Fetch($stmt) : false;
        if (!$editingRow) return 'ไม่พบงวดที่แก้ไขในสัญญานี้';
        $editedPaid = projectOverlapCents($editingRow['annual_paid'] ?? '0');
        if ($editedPaid === null) return 'ตรวจสอบยอดเบิกปีปัจจุบันไม่สำเร็จ';
    }
    // Advance-funded periods still require a valid amount and an existing contract/period.
    if ((string)($request['i_project_advance_pay'] ?? '0') === '1') return null;
    $fundingLimit = projectPeriodFundingLimit($db,$contractId,3,true);
    // Normalize each saved monetary amount before summing: FLOAT sums can carry
    // fractional-cent artifacts or be returned in scientific notation by sqlsrv.
    $paidApply = projectPeriodAnnualPaidApply('p',3);
    $usedExpression = projectPeriodFundingUsedExpression('p');
    $stmt = $db->QueryParam("SELECT CONVERT(varchar(40),CAST(ISNULL(SUM({$usedExpression}),0) AS decimal(28,2))) AS used FROM dbo.sp_tor_hdr_period p WITH (UPDLOCK,HOLDLOCK)
        {$paidApply} WHERE p.sp_tor_contract_id=? AND p.i_enabled=1 AND p.sp_tor_hdr_period_id<>?", array($contractId,$editing?$periodId:0));
    $row = $stmt ? $db->Fetch($stmt) : false;
    $limit = $fundingLimit;
    $used = $row ? projectOverlapCents($row['used']) : null;
    if ($limit === null || $used === null) return 'ตรวจสอบวงเงินไม่สำเร็จ กรุณาลองใหม่';
    if ($used + max(0,$amount-$editedPaid) > $limit) return 'วงเงินงวดรวมเกินยอดใบกันหรือยอดจองเงิน บันทึกได้อีกไม่เกิน ' . number_format(($used>$limit?0:max(0,$limit-$used+$editedPaid))/100,2) . ' บาท';
    return null;
}
