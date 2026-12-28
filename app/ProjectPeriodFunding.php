<?php
// Only completed current-year checking reservations release overlap capacity.
// Checking/payment primary-key joins count each reservation once.
function projectPeriodAnnualPaidApply($periodAlias, $system) {
    return "OUTER APPLY (SELECT ISNULL(SUM(CASE WHEN paidContract.i_booking_bg=2 AND (r.i_finish=1 OR paidWork.i_status_last>=11)
            THEN CAST(r.f_amt AS decimal(28,2)) ELSE 0 END),0) AS amount,
        ISNULL(SUM(CASE WHEN r.i_finish=1 OR paidWork.i_status_last>=11
            THEN CAST(r.f_amt AS decimal(28,2)) ELSE 0 END),0) AS disbursed_amount,
        ISNULL(SUM(CAST(r.f_amt AS decimal(28,2))),0) AS reserved_amount
        FROM ".DB_NMU_EIS."bg_reserve_money r
        INNER JOIN dbo.sp_check_period_hdr paidCheck ON paidCheck.sp_check_period_hdr_id=r.chk_id
        INNER JOIN dbo.sp_tor_contract paidContract ON paidContract.sp_tor_contract_id={$periodAlias}.sp_tor_contract_id
            AND paidContract.sp_tor_id=r.pr_id
        LEFT JOIN ".DB_NMU_EIS."po_working_hdr paidWork
            ON paidWork.po_working_hdr_id=paidCheck.po_working_hdr_id AND paidWork.i_enable=1
        WHERE paidCheck.sp_tor_hdr_period_id={$periodAlias}.sp_tor_hdr_period_id AND paidCheck.i_enabled=1
            AND paidCheck.sp_tor_contract_id={$periodAlias}.sp_tor_contract_id
            AND r.po_id={$periodAlias}.sp_tor_contract_id AND r.i_sys=".(int)$system."
            AND r.i_enable=1 AND r.i_reserve=3 AND r.f_amt>0) annualPaid";
}

function projectPeriodOverlapApply($periodAlias, $system) {
    return "OUTER APPLY (SELECT STUFF((SELECT DISTINCT ', '+r.c_code_overlap
        FROM ".DB_NMU_EIS."bg_reserve_overlap r
        INNER JOIN dbo.sp_check_period_hdr overlapCheck ON overlapCheck.sp_check_period_hdr_id=r.chk_id
        WHERE overlapCheck.sp_tor_hdr_period_id={$periodAlias}.sp_tor_hdr_period_id AND overlapCheck.i_enabled=1
            AND overlapCheck.sp_tor_contract_id={$periodAlias}.sp_tor_contract_id
            AND r.po_id={$periodAlias}.sp_tor_contract_id AND r.i_sys=".(int)$system."
            AND r.i_enable=1 AND r.i_reserve=3
            AND EXISTS (SELECT 1 FROM dbo.sp_tor_contract sourceContract
                WHERE sourceContract.sp_tor_contract_id={$periodAlias}.sp_tor_contract_id AND sourceContract.sp_tor_id=r.pr_id)
        FOR XML PATH(''),TYPE).value('.','nvarchar(max)'),1,2,'') AS codes) periodOverlap";
}

function projectPeriodFundingSource($row) {
    if (!empty($row['i_project_advance_pay'])) return 'เงินทดรองจ่าย';
    $reserved = projectOverlapCents($row['period_annual_reserved'] ?? '0') ?? 0;
    $paid = projectOverlapCents($row['period_annual_disbursed'] ?? $row['period_annual_paid'] ?? '0') ?? 0;
    $amount = projectOverlapCents($row['f_total_amt'] ?? '0') ?? 0;
    $sources = array();
    if ($reserved > 0 || (int)($row['bg_reserve_money_id'] ?? 0) > 0) {
        $sources[] = $paid > 0 ? 'เงินจองปีปัจจุบัน (เบิกแล้ว '.number_format($paid/100,2).' บาท)' : 'เงินจองปีปัจจุบัน';
    }
    if (!empty($row['period_overlap_codes'])) $sources[] = 'กันเหลื่อม: '.$row['period_overlap_codes'];
    elseif (in_array((int)($row['contract_booking_bg'] ?? 0),array(2,3),true) && $amount > $reserved) $sources[] = 'กันเหลื่อมตามสัญญา (ยังไม่ระบุใบที่ใช้ในงวด)';
    if (!$sources) $sources[] = 'เงินปีปัจจุบัน (ยังไม่พบรายการจองของงวด)';
    return implode(' + ',$sources);
}

function projectPeriodFundingUsedExpression($periodAlias) {
    return "CASE WHEN CAST({$periodAlias}.f_total_amt AS decimal(28,2))>annualPaid.amount
        THEN CAST({$periodAlias}.f_total_amt AS decimal(28,2))-annualPaid.amount ELSE 0 END";
}

// Return cents. The contract is already locked by the period save path.
function projectPeriodFundingLimit($db, $contractId, $system, $locking = false) {
    $hint = $locking ? 'WITH (UPDLOCK,HOLDLOCK)' : '';
    $stmt = $db->QueryParam("SELECT
        CONVERT(varchar(40),CAST(c.f_total_amt AS decimal(28,2))) AS contract_amt,
        CONVERT(varchar(40),CAST(CASE WHEN ISNULL(c.parent_id,0)=0 THEN c.f_total_amt
            WHEN c.i_booking_bg=1 THEN c.f_total_amt
            WHEN c.i_booking_bg=2
            THEN CASE WHEN ov.reservation_count>0 THEN ov.amount ELSE docs.amount END
            WHEN c.i_booking_bg=3 THEN annual.amount + CASE WHEN ov.reservation_count>0 THEN ov.amount ELSE docs.amount END
            ELSE annual.amount END AS decimal(28,2))) AS funding_amt
        FROM dbo.sp_tor_contract c {$hint}
        OUTER APPLY (SELECT COUNT(*) AS reservation_count,ISNULL(SUM(CAST(r.f_amt AS decimal(28,2))),0) AS amount
            FROM ".DB_NMU_EIS."bg_reserve_overlap r {$hint}
            WHERE r.po_id=c.sp_tor_contract_id AND r.pr_id=c.sp_tor_id
                AND r.i_sys=? AND r.i_enable=1 AND r.i_reserve=2
                AND r.c_code_overlap IN (c.c_overlap,c.c_overlap2)) ov
        OUTER APPLY (SELECT ISNULL(SUM(CAST(o.f_total AS decimal(28,2))),0) AS amount
            FROM ".DB_NMU_EIS."vw_bg_budget_overlap o
            WHERE o.c_code_ref IN (NULLIF(c.c_overlap,''),NULLIF(c.c_overlap2,''))) docs
        OUTER APPLY (SELECT ISNULL(SUM(CAST(r.f_amt AS decimal(28,2))),0) AS amount
            FROM ".DB_NMU_EIS."bg_reserve_money r {$hint}
            WHERE r.po_id=c.sp_tor_contract_id AND r.pr_id=c.sp_tor_id
                AND r.i_sys=? AND r.i_enable=1 AND r.i_reserve=2) annual
        WHERE c.sp_tor_contract_id=? AND c.i_enabled=1", array($system,$system,(int)$contractId));
    $row = $stmt ? $db->Fetch($stmt) : false;
    if ($stmt) $db->FreeSTMT($stmt);
    if (!$row) return null;
    $contract = projectOverlapCents($row['contract_amt']);
    $funding = projectOverlapCents($row['funding_amt']);
    if ($contract === null || $funding === null) return null;
    return max(0,min($contract,$funding));
}
