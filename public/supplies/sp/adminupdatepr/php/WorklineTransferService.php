<?php
// Move the workline of employees and their PRs; employee ownership stays intact.
function worklineTransferInput($input) {
    $mode = worklineTransferMode($input);
    $source = filter_var($input['source'] ?? null, FILTER_VALIDATE_INT);
    $target = filter_var($input['target'] ?? null, FILTER_VALIDATE_INT);
    if ($mode === 'unassigned') {
        if (!$target || $target < 1) throw new InvalidArgumentException('เลือกสายงานปลายทาง');
        return array(0,$target);
    }
    if (!$source || !$target || $source < 1 || $target < 1 || $source === $target) {
        throw new InvalidArgumentException('เลือกสายงานต้นทางและปลายทางที่แตกต่างกัน');
    }
    return array($source, $target);
}
function worklineTransferMode($input) {
    $mode=$input['mode'] ?? 'all';
    if (!in_array($mode,array('all','unassigned'),true)) throw new InvalidArgumentException('รูปแบบการย้ายไม่ถูกต้อง');
    return $mode;
}
function worklineTransferSnapshot($rows, $source, $target, $mode='all') {
    $lines = $rows('SELECT dc_department_id AS id,c_name,i_seq FROM dbo.sp_department WITH (UPDLOCK,HOLDLOCK) WHERE dc_department_id IN (?,?) ORDER BY dc_department_id', array($source,$target));
    if (count($lines) !== ($mode==='unassigned'?1:2)) throw new InvalidArgumentException('ไม่พบสายงานต้นทางหรือปลายทาง');
    $employees = $mode==='unassigned'?array():$rows('SELECT sp_emp_id AS id,c_name,emp_code,dc_department_id,i_parent,i_enable,CONVERT(varchar(23),d_update,121) AS updated_at FROM dbo.sp_emp WITH (UPDLOCK,HOLDLOCK) WHERE dc_department_id=? ORDER BY sp_emp_id', array($source));
    // Include PRs in the source workline and all PRs owned by its employees.
    $condition=$mode==='unassigned'?'ISNULL(t.dc_department_id,0)=0':'t.dc_department_id=? OR t.sp_emp_id IN (SELECT sp_emp_id FROM dbo.sp_emp WITH (UPDLOCK,HOLDLOCK) WHERE dc_department_id=?)';
    $prs = $rows('SELECT t.tor_id AS id,t.c_code,t.c_name,t.dc_department_id,t.sp_emp_id,t.i_enabled,t.i_pr_year,CONVERT(varchar(23),t.d_update,121) AS updated_at,e.c_name AS employee_name FROM dbo.sp_tor t WITH (UPDLOCK,HOLDLOCK) LEFT JOIN dbo.sp_emp e ON e.sp_emp_id=t.sp_emp_id WHERE '.$condition.' ORDER BY t.tor_id', $mode==='unassigned'?array():array($source,$source));
    if (!$employees && !$prs) throw new InvalidArgumentException('สายงานต้นทางไม่มีพนักงานหรือ PR ให้ย้าย');
    return array('source'=>$source,'target'=>$target,'mode'=>$mode,'lines'=>$lines,'employees'=>$employees,'prs'=>$prs);
}
function worklineTransferFingerprint($snapshot) {
    return hash('sha256', json_encode($snapshot, JSON_UNESCAPED_UNICODE));
}
function worklineTransferSave($query, $snapshot, $userId, $costId) {
    $changed = array('employees'=>0,'prs'=>0);
    $definitions = array(array('employees','sp_emp','sp_emp_id'),array('prs','sp_tor','tor_id'));
    foreach ($definitions as $definition) {
        list($group,$table,$key) = $definition;
        foreach ($snapshot[$group] as $row) {
            if ((int)$row['dc_department_id'] === $snapshot['target']) continue;
            $query('UPDATE dbo.['.$table.'] SET dc_department_id=?,dc_user_update_id=?,dc_user_update_cost_id=?,d_update=GETDATE() WHERE ['.$key.']=?', array($snapshot['target'],$userId,$costId,$row['id']));
            $query('INSERT INTO NMU_ERPLOG..sys_log_change (table_name,row_id,row_field,field_name,old_value,new_value,user_id,date_create,remarks) VALUES(?,?,?,?,?,?,?,GETDATE(),?)',array($table,$row['id'],$key,'dc_department_id',$row['dc_department_id'],$snapshot['target'],$userId,'Workline transfer '.$snapshot['source'].' -> '.$snapshot['target'].'; employee ownership preserved'));
            $changed[$group]++;
        }
    }
    return $changed;
}
