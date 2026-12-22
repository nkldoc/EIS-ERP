<?php
// Shared by the selector and save path; amounts come from the budget ledger.
function projectOverlapRows($db, $contractId) {
    if (empty($_SESSION['user_id'])) return false;
    $admin = (int)($_SESSION['dc_center_user'] ?? 0) === 1;
    return $db->QueryParam("SELECT o.bg_budget_dtl_overlap_id AS id,o.c_code_ref,o.i_year,
        o.f_total AS amount,
        o.f_total-ISNULL(r.reserved,0)-ISNULL(w.working,0) AS remaining
        FROM " . DB_NMU_EIS . "vw_bg_budget_overlap o
        INNER JOIN dbo.sp_tor_contract c ON (c.dc_cost_id=o.dc_cost_id OR EXISTS (
            SELECT 1 FROM dbo.sp_tor_contract child
            WHERE child.parent_id=c.sp_tor_contract_id AND child.i_enabled=1
              AND child.c_overlap=o.c_code_ref))
        OUTER APPLY (SELECT SUM(ISNULL(r.f_amt,0)) AS reserved
            FROM " . DB_NMU_EIS . "vw_bg_reserve_overlap r
            WHERE r.c_code_overlap=o.c_code_ref AND
              (r.i_reserve=2 OR (r.i_reserve=3 AND ISNULL(r.i_finish,0)=0))) r
        OUTER APPLY (SELECT SUM(ISNULL(d.f_total,0)-ISNULL(ret.returned,0)) AS working
            FROM " . DB_NMU_EIS . "po_working_hdr h
            INNER JOIN " . DB_NMU_EIS . "po_working_dtl d ON d.po_working_hdr_id=h.po_working_hdr_id
            OUTER APPLY (SELECT SUM(f_return) AS returned FROM " . DB_NMU_EIS . "po_return
                WHERE i_enable=1 AND po_working_hdr_id=h.po_working_hdr_id) ret
            WHERE h.i_enable=1 AND d.c_booking=o.c_code_ref) w
        WHERE c.sp_tor_contract_id=? AND c.i_enabled=1 AND (?=1 OR c.dc_cost_id=?)
        ORDER BY o.i_year DESC,o.c_code_ref", array($contractId, $admin ? 1 : 0, (int)($_SESSION['dc_cost_id'] ?? 0)));
}
