<?php
// Only continuing-project main/sub PRs may enable actual-amount contracts.
function prNoneFixValue($prType, $value, $contractType = 0) {
    return (in_array(intval($prType), array(2, 3), true) || intval($contractType) === 3)
        && in_array($value, array(1, '1', true, 'true', 'on'), true) ? 1 : 0;
}
function prNoneFixEligibilitySql($alias) {
    return "(ISNULL({$alias}.i_type_bg,0) IN (2,3) OR ISNULL({$alias}.i_type_contract,0)=3 OR EXISTS
        (SELECT 1 FROM dbo.sp_tor_contract eligible WHERE eligible.sp_tor_id={$alias}.tor_id AND eligible.i_enabled=1 AND eligible.i_is_po=1))";
}
function prLoadNoneFix($db,$prId,$contractId=0) {
    $eligible=prNoneFixEligibilitySql('t');
    $stmt=$db->QueryParam("SELECT t.tor_id,t.i_type_bg,ISNULL(t.i_none_fix,0) AS i_none_fix,
        CASE WHEN {$eligible} THEN 1 ELSE 0 END AS can_update
        FROM dbo.sp_tor t WHERE t.i_enabled=1 AND t.tor_id=COALESCE(NULLIF(?,0),
            (SELECT c.sp_tor_id FROM dbo.sp_tor_contract c WHERE c.sp_tor_contract_id=? AND c.i_enabled=1))
        AND (?=0 OR EXISTS(SELECT 1 FROM dbo.sp_tor_contract checked
            WHERE checked.sp_tor_contract_id=? AND checked.sp_tor_id=t.tor_id AND checked.i_enabled=1))",
        array(intval($prId),intval($contractId),intval($contractId),intval($contractId)));
    $row=$stmt?$db->Fetch($stmt):false;
    return $row ?: false;
}
function prSaveNoneFix($db, $prId, $value) {
    $flag=prNoneFixValue(2,$value);
    $eligible=prNoneFixEligibilitySql('t');
    $stmt=$db->QueryParam("UPDATE t SET i_none_fix=CASE WHEN {$eligible} AND ?=1 THEN 1 ELSE 0 END
        FROM dbo.sp_tor t WHERE t.tor_id=?",array($flag,intval($prId)));
    if ($stmt) $stmt=prRestoreNoneFixFromParent($db,$prId);
    return $stmt ? prSyncNoneFixChildren($db,$prId) : false;
}
function prRestoreNoneFixFromParent($db,$prId) {
    return $db->QueryParam("UPDATE target SET i_none_fix=ISNULL(mother.i_none_fix,0)
        FROM dbo.sp_tor target
        INNER JOIN dbo.sp_tor_contract child ON child.sp_tor_id=target.tor_id AND child.i_enabled=1
        INNER JOIN dbo.sp_tor_contract parent ON parent.sp_tor_contract_id=child.parent_id
        INNER JOIN dbo.sp_tor mother ON mother.tor_id=parent.sp_tor_id
        WHERE target.tor_id=? AND target.tor_id<>mother.tor_id",array(intval($prId)));
}
function prSyncNoneFixChildren($db, $parentPrId) {
    // The contract parent_id links annual child contracts to their project contract.
    return $db->QueryParam(";WITH contracts AS (
        SELECT c.sp_tor_contract_id,c.sp_tor_id,0 AS depth
        FROM dbo.sp_tor_contract c WHERE c.sp_tor_id=?
        UNION ALL
        SELECT child.sp_tor_contract_id,child.sp_tor_id,parent.depth+1
        FROM dbo.sp_tor_contract child INNER JOIN contracts parent ON child.parent_id=parent.sp_tor_contract_id
    ) UPDATE target SET i_none_fix=CASE WHEN mother.i_none_fix=1 THEN 1 ELSE 0 END
      FROM dbo.sp_tor target INNER JOIN (SELECT DISTINCT sp_tor_id FROM contracts WHERE depth>0) children ON children.sp_tor_id=target.tor_id
      INNER JOIN dbo.sp_tor mother ON mother.tor_id=?
      WHERE target.tor_id<>mother.tor_id OPTION(MAXRECURSION 100)",array(intval($parentPrId),intval($parentPrId)));
}
