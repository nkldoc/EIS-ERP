<?php
// Shared by the selector and save path; amounts come from the budget ledger.
function projectOverlapRows($db, $contractId, $childId = 0) {
    if (empty($_SESSION['user_id'])) return false;
    $admin = (int)($_SESSION['dc_center_user'] ?? 0) === 1;
    return $db->QueryParam("SELECT o.bg_budget_dtl_overlap_id AS id,o.c_code_ref,o.i_year,
        o.f_total AS amount,
        o.f_total-ISNULL(r.reserved,0)-ISNULL(w.working,0) AS remaining,
        ISNULL(own.reserved,0) AS own_reserved,
        o.f_total-ISNULL(r.reserved,0)-ISNULL(w.working,0)+ISNULL(own.reserved,0) AS available
        FROM " . DB_NMU_EIS . "vw_bg_budget_overlap o
        INNER JOIN dbo.sp_tor_contract c ON (EXISTS (SELECT 1 FROM dbo.sp_tor ownerPr WHERE ownerPr.tor_id=c.sp_tor_id AND ownerPr.dc_cost2_id=o.dc_cost_id) OR EXISTS (
            SELECT 1 FROM dbo.sp_tor_contract child
            WHERE child.parent_id=c.sp_tor_contract_id AND child.i_enabled=1
              AND (child.c_overlap=o.c_code_ref OR child.c_overlap2=o.c_code_ref)))
        OUTER APPLY (SELECT SUM(ISNULL(r.f_amt,0)) AS reserved
            FROM " . DB_NMU_EIS . "vw_bg_reserve_overlap r
            WHERE r.c_code_overlap=o.c_code_ref AND
              (r.i_reserve=2 OR (r.i_reserve=3 AND ISNULL(r.i_finish,0)=0))) r
        OUTER APPLY (SELECT SUM(ISNULL(b.f_amt,0)) AS reserved
            FROM " . DB_NMU_EIS . "vw_bg_reserve_overlap b
            INNER JOIN dbo.sp_tor_contract currentChild ON currentChild.sp_tor_contract_id=b.po_id
                AND currentChild.sp_tor_id=b.pr_id
            WHERE currentChild.sp_tor_contract_id=? AND currentChild.parent_id=c.sp_tor_contract_id
                AND currentChild.i_enabled=1 AND b.i_sys=3 AND b.i_reserve=2
                AND b.c_code_overlap=o.c_code_ref) own
        OUTER APPLY (SELECT SUM(ISNULL(d.f_total,0)-ISNULL(ret.returned,0)) AS working
            FROM " . DB_NMU_EIS . "po_working_hdr h
            INNER JOIN " . DB_NMU_EIS . "po_working_dtl d ON d.po_working_hdr_id=h.po_working_hdr_id
            OUTER APPLY (SELECT SUM(f_return) AS returned FROM " . DB_NMU_EIS . "po_return
                WHERE i_enable=1 AND po_working_hdr_id=h.po_working_hdr_id) ret
            WHERE h.i_enable=1 AND d.c_booking=o.c_code_ref) w
        WHERE c.sp_tor_contract_id=? AND c.i_enabled=1 AND (?=1 OR c.dc_cost_id=?)
        ORDER BY o.i_year DESC,o.c_code_ref", array((int)$childId, $contractId, $admin ? 1 : 0, (int)($_SESSION['dc_cost_id'] ?? 0)));
}

// Keep saved references usable even when their budget ledger row is unavailable.
// New choices still have to belong to the scoped selector; never validate balances here.
function projectOverlapSelection($db, $rows, $parentId, $childId, $code) {
    if ($code === '') return null;
    foreach ($rows as $row) if ((string)$row['c_code_ref'] === $code) return $row;
    if (!$childId || empty($_SESSION['user_id'])) return null;
    $stmt = $db->QueryParam("SELECT CASE WHEN child.c_overlap=? THEN child.bg_budget_dtl_overlap_id ELSE NULL END AS id,
        CASE WHEN child.c_overlap=? THEN child.i_yyyy_overlap ELSE child.i_yyyy_overlap2 END AS i_year
        FROM dbo.sp_tor_contract child
        INNER JOIN dbo.sp_tor_contract parent ON parent.sp_tor_contract_id=child.parent_id
        WHERE child.sp_tor_contract_id=? AND parent.sp_tor_contract_id=?
        AND child.i_enabled=1 AND parent.i_enabled=1
        AND (?=1 OR parent.dc_cost_id=?) AND (child.c_overlap=? OR child.c_overlap2=?)",
        array($code, $code, (int)$childId, (int)$parentId, (int)($_SESSION['dc_center_user'] ?? 0) === 1 ? 1 : 0,
            (int)($_SESSION['dc_cost_id'] ?? 0), $code, $code));
    $saved = $stmt ? $db->Fetch($stmt) : null;
    return $saved ? array('id'=>$saved['id'], 'c_code_ref'=>$code, 'i_year'=>$saved['i_year']) : null;
}

function projectOverlapCents($value) {
    $value = str_replace(',', '', trim((string)$value));
    if (!preg_match('/^(-?)(\d{1,12})(?:\.(\d{1,2})0*)?$/D', $value, $m)) return null;
    $cents = (int)$m[2] * 100 + (int)str_pad($m[3] ?? '', 2, '0');
    return $m[1] === '-' ? -$cents : $cents;
}
