<?php
// PR lifecycle and active budget reservations change atomically with an audit record.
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
    // Supplies PR reservations use i_sys=1, including legacy/orphan links.
    foreach (array('bg_reserve_money','bg_reserve_overlap') as $table) {
        $pk = $table.'_id';
        $found = $rows('SELECT ['.$pk.'] AS id,i_enable AS i_enabled,f_amt,i_reserve FROM NMU_EIS.dbo.['.$table.'] WITH (UPDLOCK,HOLDLOCK)
            WHERE pr_id=? AND i_sys=1 AND i_enable=1 ORDER BY ['.$pk.']',array($id));
        $result[] = array('table'=>$table,'sql_table'=>'NMU_EIS.dbo.['.$table.']','flag'=>'i_enable',
            'pk'=>$pk,'label'=>$table==='bg_reserve_money' ? 'จองเงิน' : 'จองใช้ใบกัน','rows'=>$found,'reservation'=>true);
    }
    if (!$result[0]['rows']) throw new InvalidArgumentException('ไม่พบ PR');
    return $result;
}
function prLifecycleFingerprint($targets) { return hash('sha256', json_encode($targets)); }
function prLifecycleSave($query, $targets, $state, $reason, $userId, $costId) {
    foreach ($targets as $target) foreach ($target['rows'] as $row) {
        // Also release orphan reservations left active on a previously cancelled PR.
        $targetState = !empty($target['reservation']) ? 2 : $state;
        if ((int)$row['i_enabled'] === $targetState) continue;
        $flag = $target['flag'] ?? 'i_enabled';
        if (!empty($target['reservation'])) {
            $query('UPDATE '.$target['sql_table'].' SET i_enable=?,d_update=GETDATE() WHERE ['.$target['pk'].']=? AND i_enable=1',array($targetState,$row['id']));
        } else {
            $query('UPDATE dbo.['.$target['table'].'] SET i_enabled=?,dc_user_update_id=?,dc_user_update_cost_id=?,d_update=GETDATE() WHERE ['.$target['pk'].']=?',array($state,$userId,$costId,$row['id']));
        }
        $query('INSERT INTO NMU_ERPLOG..sys_log_change (table_name,row_id,row_field,field_name,old_value,new_value,user_id,date_create,remarks) VALUES(?,?,?,?,?,?,?,GETDATE(),?)',array($target['table'],$row['id'],$target['pk'],$flag,$row['i_enabled'],$targetState,$userId,'PR lifecycle: '.$reason));
    }
}
