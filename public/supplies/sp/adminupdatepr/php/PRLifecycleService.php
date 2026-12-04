<?php
// Dedicated PR lifecycle: only status flags change; document numbers and workflow stay intact.
function prLifecycleTargets($rows, $id) {
    $contracts = 'SELECT sp_tor_contract_id FROM dbo.sp_tor_contract WHERE sp_tor_id=?';
    $managed = 'SELECT sp_mn_contract_hdr_id FROM dbo.sp_mn_contract_hdr WHERE sp_contract_id IN ('.$contracts.')';
    $periodWhere = 'sp_tor_contract_id IN ('.$contracts.') OR sp_mn_contract_hdr_id IN ('.$managed.')';
    $periods = 'SELECT sp_tor_hdr_period_id FROM dbo.sp_tor_hdr_period WHERE '.$periodWhere;
    $checks = 'sp_tor_contract_id IN ('.$contracts.') OR sp_tor_hdr_period_id IN ('.$periods.')
        OR sp_mn_contract_hdr_id IN ('.$managed.')';
    $definitions = array(
        array('sp_tor','tor_id','tor_id=?',array($id),'PR'),
        array('sp_tor_contract','sp_tor_contract_id','sp_tor_id=?',array($id),'สัญญา'),
        array('sp_mn_contract_hdr','sp_mn_contract_hdr_id','sp_contract_id IN ('.$contracts.')',array($id),'บริหารสัญญา'),
        array('sp_tor_hdr_period','sp_tor_hdr_period_id',$periodWhere,array($id,$id),'งวด'),
        array('sp_check_period_hdr','sp_check_period_hdr_id',$checks,array($id,$id,$id,$id),'ตรวจรับ')
    );
    $result = array();
    foreach ($definitions as $definition) {
        list($table,$pk,$where,$params,$label) = $definition;
        $found = $rows('SELECT ['.$pk.'] AS id,i_enabled FROM dbo.['.$table.'] WITH (UPDLOCK,HOLDLOCK) WHERE '.$where.' ORDER BY ['.$pk.']', $params);
        $result[] = array('table'=>$table,'pk'=>$pk,'label'=>$label,'rows'=>$found);
    }
    if (!$result[0]['rows']) throw new InvalidArgumentException('ไม่พบ PR');
    return $result;
}
function prLifecycleFingerprint($targets) { return hash('sha256', json_encode($targets)); }
function prLifecycleSave($query, $targets, $state, $reason, $userId, $costId) {
    foreach ($targets as $target) foreach ($target['rows'] as $row) {
        if ((int)$row['i_enabled'] === $state) continue;
        $query('UPDATE dbo.['.$target['table'].'] SET i_enabled=?,dc_user_update_id=?,dc_user_update_cost_id=?,d_update=GETDATE() WHERE ['.$target['pk'].']=?',array($state,$userId,$costId,$row['id']));
        $query('INSERT INTO NMU_ERPLOG..sys_log_change (table_name,row_id,row_field,field_name,old_value,new_value,user_id,date_create,remarks) VALUES(?,?,?,?,?,?,?,GETDATE(),?)',array($target['table'],$row['id'],$target['pk'],'i_enabled',$row['i_enabled'],$state,$userId,'PR lifecycle: '.$reason));
    }
}
