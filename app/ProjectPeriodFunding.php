<?php
// Return cents. The contract is already locked by the period save path.
function projectPeriodFundingLimit($db, $contractId, $system, $locking = false) {
    $hint = $locking ? 'WITH (UPDLOCK,HOLDLOCK)' : '';
    $stmt = $db->QueryParam("SELECT
        CONVERT(varchar(40),CAST(c.f_total_amt AS decimal(28,2))) AS contract_amt,
        CONVERT(varchar(40),CAST(CASE WHEN ISNULL(c.parent_id,0)=0 THEN c.f_total_amt
            WHEN c.i_booking_bg=2
            THEN CASE WHEN ov.reservation_count>0 THEN ov.amount ELSE docs.amount END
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
