<?php
// กฎแหล่งเงินของงวด (ใช้ร่วม: periodFundSuggest.php)
// ใบกันของสัญญาหาแบบเดียวกับ sp/api/All_PoWorkingImpHdr.php: bg_overlap_hdr.c_code = c_overlap (เลือกใบที่ใช้งานอยู่/ล่าสุด)

function periodFundOverlap($db, $code)
{
    $code = trim((string)$code);
    if ($code === '') return 0;
    return intval($db->GetDataBySQL(
        "SELECT TOP 1 dc_expense_budget_type_id FROM " . DB_NMU_EIS . "bg_overlap_hdr
          WHERE c_code = ? AND dc_expense_budget_type_id IS NOT NULL
          ORDER BY CASE WHEN i_enable = 1 THEN 0 ELSE 1 END, bg_overlap_hdr_id DESC",
        array($code)
    ));
}

function periodFundInfo($db, $contractId)
{
    if ($contractId <= 0) return null;
    $stmt = $db->QueryParam(
        "SELECT c.sp_tor_id, c.c_overlap, c.c_overlap2,
                t.dc_expense_budget_type_id AS f1, t.dc_expense_budget_type2_id AS f2, t.dc_expense_budget_type3_id AS f3
           FROM dbo.sp_tor_contract c
           JOIN dbo.sp_tor t ON t.tor_id = c.sp_tor_id
          WHERE c.sp_tor_contract_id = ?",
        array($contractId)
    );
    $row = $stmt ? $db->Fetch($stmt) : null;
    if (!$row) return null;

    $ov1 = periodFundOverlap($db, $row['c_overlap']);
    $ov2 = periodFundOverlap($db, $row['c_overlap2']);
    // มีใบกัน -> เลือกได้เฉพาะแหล่งเงินของใบกัน (ใบที่ 1-2) / ไม่มีใบกัน -> เลือกได้เฉพาะแหล่งเงินของหัว PR (1-3)
    $src = ($ov1 > 0 || $ov2 > 0) ? array($ov1, $ov2) : array(intval($row['f1']), intval($row['f2']), intval($row['f3']));
    $ids = array();
    foreach ($src as $id) {
        if ($id > 0 && !in_array($id, $ids, true)) $ids[] = $id;
    }

    $allowed = array();
    foreach ($ids as $id) {
        $allowed[] = array(
            'id' => (string)$id,
            'c_name' => (string)$db->GetDataBySQL("SELECT TOP 1 c_name FROM " . DB_CENTER . "dc_expense_budget_type WHERE dc_expense_budget_type_id = ?", array($id)),
        );
    }

    if ($ov1 > 0 || $ov2 > 0) {
        $suggested = $ov1 > 0 ? $ov1 : $ov2;
        $source = 'overlap';
    } else {
        $suggested = intval($row['f1']);
        $source = 'pr';
    }
    return array(
        'suggested_id' => $suggested > 0 ? (string)$suggested : '',
        'source' => $suggested > 0 ? $source : '',
        'overlap_code' => trim((string)($ov1 > 0 ? $row['c_overlap'] : ($ov2 > 0 ? $row['c_overlap2'] : ''))),
        'allowed' => $allowed,
    );
}
