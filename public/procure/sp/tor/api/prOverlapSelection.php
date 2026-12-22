<?php
// Shared by the PR selector and save validation. Never trust client balances or scope.
function prOverlapIsAdmin($session) {
    return (int)($session['user_id'] ?? 0) === 1 || (int)($session['dc_center_user'] ?? 0) === 1;
}
function prOverlapHasLegacyCost($session) {
    return ((int)($session['user_id'] ?? 0) === 61629 || (int)($session['dc_center_user'] ?? 0) === 61587) && (int)($session['dc_cost_id'] ?? 0) === 135;
}
function prOverlapDepartmentDocuments($session) {
    // Construction's current unit may use this specified document of its former
    // unit. Keep the original budget owner; do not expose all former-unit funds.
    return (int)($session['dc_cost_id'] ?? 0) === 97
        ? array('65-30102-03-1-0013' => 81) : array();
}
function prOverlapQuery($session, $id = 0, $ownPrId = 0) {
    $where = "a.d_end_date >= CONVERT(date, GETDATE())";
    $params = array();
    if (!prOverlapIsAdmin($session)) {
        $where .= " AND a.dc_cost_id = ?";
        $params[] = (int)($session['dc_cost_id'] ?? 0);
        if (prOverlapHasLegacyCost($session)) {
            $where = str_replace('a.dc_cost_id = ?', 'a.dc_cost_id IN (?, ?)', $where);
            $params[] = 80;
        }
        $sharedDocuments = prOverlapDepartmentDocuments($session);
        if ($sharedDocuments) {
            $scope = 'a.dc_cost_id = ?';
            foreach ($sharedDocuments as $code => $costId) {
                $scope .= ' OR (a.dc_cost_id = ? AND a.c_code_ref = ?)';
                $params[] = $costId;
                $params[] = $code;
            }
            $where = str_replace('a.dc_cost_id = ?', '(' . $scope . ')', $where);
        }
    }
    if ($id > 0) { $where .= " AND a.bg_budget_dtl_overlap_id = ?"; $params[] = $id; }
    // Display availability for an existing PR without subtracting its own active
    // PR-stage reservation. Do not credit later PO/checking stages or other systems.
    $ownReservationFilter = '';
    if ((int)$ownPrId > 0) {
        $ownReservationFilter = " AND NOT (ISNULL(p.pr_id,0)=? AND ISNULL(p.i_sys,0)=? AND EXISTS (
            SELECT 1 FROM dbo.sp_tor ownPr WHERE ownPr.tor_id=p.pr_id AND ownPr.i_enabled=1
            AND (?=1 OR ownPr.dc_cost2_id=?)))";
        $params = array_merge(array((int)$ownPrId, (int)I_SYS, prOverlapIsAdmin($session) ? 1 : 0,
            (int)($session['dc_cost_id'] ?? 0)), $params);
    }
    $sql = "SELECT a.bg_budget_dtl_overlap_id AS id, a.c_code_ref, a.i_year, a.dc_cost_id,
        ISNULL(a.f_total,0)
        - ISNULL((SELECT SUM(ISNULL(p.f_amt,0)) FROM " . DB_NMU_EIS . "bg_reserve_overlap p
            WHERE p.c_code_overlap=a.c_code_ref AND p.i_year=a.i_year AND p.i_reserve=1 AND p.i_enable=1{$ownReservationFilter}
            AND NOT EXISTS (SELECT 1 FROM " . DB_NMU_EIS . "bg_reserve_overlap nextStep
                WHERE nextStep.pr_id=p.pr_id AND nextStep.i_sys=p.i_sys AND nextStep.i_enable=1
                AND nextStep.c_code_overlap=p.c_code_overlap AND nextStep.i_reserve IN (2,3))),0)
        - ISNULL((SELECT SUM(ISNULL(r.f_amt,0)) FROM " . DB_NMU_EIS . "vw_bg_reserve_overlap r
            WHERE r.c_code_overlap=a.c_code_ref AND (r.i_reserve=2 OR (r.i_reserve=3 AND ISNULL(r.i_finish,0)=0))),0)
        - ISNULL((SELECT SUM(ISNULL(d.f_total,0)-ISNULL(ret.f_return,0))
            FROM " . DB_NMU_EIS . "po_working_hdr h
            INNER JOIN " . DB_NMU_EIS . "po_working_dtl d ON d.po_working_hdr_id=h.po_working_hdr_id
            LEFT JOIN (SELECT po_working_hdr_id,SUM(ISNULL(f_return,0)) AS f_return
                FROM " . DB_NMU_EIS . "po_return WHERE i_enable=1 GROUP BY po_working_hdr_id) ret
                ON ret.po_working_hdr_id=h.po_working_hdr_id
            WHERE h.i_enable=1 AND d.c_booking=a.c_code_ref),0) AS f_remain
        FROM " . DB_NMU_EIS . "vw_bg_budget_overlap a WHERE " . $where . " ORDER BY a.i_year DESC,a.c_code_ref";
    return array($sql,$params);
}
function prOverlapValidate($row, $owner, $admin = false, $session = array()) {
    // The former unit's documents remain available to this user's current unit.
    $legacyOwner = $row && prOverlapHasLegacyCost($session) && (int)$owner === 135 && (int)$row['dc_cost_id'] === 80;
    $sharedDocuments = prOverlapDepartmentDocuments($session);
    $sharedOwner = $row && (int)$owner === (int)($session['dc_cost_id'] ?? 0)
        && isset($sharedDocuments[(string)($row['c_code_ref'] ?? '')])
        && (int)$row['dc_cost_id'] === $sharedDocuments[$row['c_code_ref']];
    if (!$row || (!$admin && !$legacyOwner && !$sharedOwner && (int)$row['dc_cost_id'] !== (int)$owner)) {
        throw new DomainException('กรุณาเลือกใบกันภายใต้หน่วยงานเจ้าของเรื่อง');
    }
    if (!isset($row['f_remain']) || (float)$row['f_remain'] <= 0) {
        throw new DomainException('ใบกันมียอดเงินคงเหลือเป็นศูนย์ ไม่สามารถบันทึกได้');
    }
    return $row;
}
