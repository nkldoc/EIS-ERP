<?php
// Administrative corrections of the current PR menu; existing workflow documents stay intact.
function prMenuTransferId($value, $allowZero=false) {
    $id=filter_var($value,FILTER_VALIDATE_INT);
    if ($id===false || $id<($allowZero?0:1)) throw new InvalidArgumentException('รหัสข้อมูลไม่ถูกต้อง');
    return $id;
}
function prMenuTransferWhere($input) {
    $where='t.i_enabled=1 AND t.i_is_notor=0';$params=array();
    foreach (array('department'=>'dc_department_id','employee'=>'sp_emp_id','status'=>'tor_status_id') as $key=>$column) {
        if (isset($input[$key]) && $input[$key]!=='') {
            $id=prMenuTransferId($input[$key],true);
            $where.=' AND ISNULL(t.'.$column.',0)=?';$params[]=$id;
        }
    }
    $q=trim((string)($input['q'] ?? ''));
    if (strlen($q)>600) throw new InvalidArgumentException('คำค้นยาวเกินไป');
    if ($q!=='') {
        $literal=str_replace(array('[','%','_'),array('[[]','[%]','[_]'),$q);
        $where.=' AND (t.c_code LIKE ? OR t.c_name LIKE ?)';
        $params[]='%'.$literal.'%';$params[]='%'.$literal.'%';
    }
    return array($where,$params);
}
function prMenuTransferSelect($locked=false) {
    return "SELECT TOP (2001) t.tor_id AS id,t.c_code,t.c_name,t.i_pr_year,t.i_enabled,t.i_is_notor,
        t.dc_department_id,t.sp_emp_id,t.tor_status_id,CONVERT(varchar(23),t.d_update,121) AS updated_at,
        d.c_name AS department_name,e.c_name AS employee_name,s.c_code AS menu_code,s.c_name AS menu_name
        FROM dbo.sp_tor t".($locked?' WITH (UPDLOCK,HOLDLOCK)':'')."
        LEFT JOIN dbo.sp_department d ON d.dc_department_id=t.dc_department_id
        LEFT JOIN dbo.sp_emp e ON e.sp_emp_id=t.sp_emp_id
        LEFT JOIN dbo.sp_status_hdr s ON s.sp_status_hdr_id=t.tor_status_id";
}
function prMenuTransferFingerprint($row) {
    $state=array();
    foreach (array('id','c_code','c_name','i_pr_year','i_enabled','i_is_notor','dc_department_id','sp_emp_id','tor_status_id','updated_at') as $field) $state[$field]=$row[$field] ?? null;
    return hash('sha256',json_encode($state,JSON_UNESCAPED_UNICODE));
}
function prMenuTransferPreview($data) {
    if (count($data)>2000) throw new InvalidArgumentException('พบมากกว่า 2,000 PR กรุณาระบุเงื่อนไขค้นหาเพิ่มเติม');
    $preview=array('created_at'=>time(),'token'=>bin2hex(random_bytes(32)),'rows'=>array());
    foreach ($data as $row) $preview['rows'][(int)$row['id']]=prMenuTransferFingerprint($row);
    return $preview;
}
function prMenuTransferSelection($input,$preview) {
    if (!$preview || time()-(int)$preview['created_at']>900
        || !hash_equals($preview['token'],(string)($input['token'] ?? ''))) throw new InvalidArgumentException('ผลค้นหาหมดอายุ กรุณาค้นหาใหม่');
    if (($input['selection'] ?? '')==='all') $ids=array_keys($preview['rows']);
    elseif (($input['selection'] ?? '')==='custom') {
        $raw=json_decode((string)($input['ids'] ?? ''),true);
        if (!is_array($raw) || count($raw)>2000) throw new InvalidArgumentException('รายการ PR ไม่ถูกต้อง');
        $ids=array();foreach ($raw as $id) $ids[]=prMenuTransferId($id);
        $ids=array_values(array_unique($ids));
    } else throw new InvalidArgumentException('เลือกรูปแบบการเลือก PR');
    if (!$ids) throw new InvalidArgumentException('กรุณาเลือก PR อย่างน้อยหนึ่งรายการ');
    foreach ($ids as $id) if (!isset($preview['rows'][$id])) throw new InvalidArgumentException('PR อยู่นอกผลค้นหา กรุณาค้นหาใหม่');
    sort($ids,SORT_NUMERIC);return $ids;
}
function prMenuTransferValidateRows($data,$ids,$preview) {
    if (count($data)!==count($ids)) throw new InvalidArgumentException('ไม่พบ PR บางรายการ กรุณาค้นหาใหม่');
    foreach ($data as $row) {
        if (!isset($preview['rows'][(int)$row['id']]) || !hash_equals($preview['rows'][(int)$row['id']],prMenuTransferFingerprint($row)))
            throw new InvalidArgumentException('PR มีการเปลี่ยนแปลงหลังค้นหา กรุณาค้นหาและเลือกรายการใหม่');
        if ((int)$row['i_enabled']!==1 || (int)$row['i_is_notor']!==0) throw new InvalidArgumentException('ย้ายได้เฉพาะ PR ที่ใช้งานและไม่ใช่รายการ no-TOR');
    }
}
function prMenuTransferSave($query,$data,$target,$clearDepartment,$userId,$costId,$reason,$batch) {
    $changed=0;$unchanged=0;
    $remark='PR menu transfer '.$batch.'; '.$reason;
    foreach ($data as $row) {
        $statusChanged=(int)($row['tor_status_id'] ?? 0)!==$target;
        $departmentChanged=$clearDepartment && $row['dc_department_id']!==null;
        if (!$statusChanged && !$departmentChanged) {$unchanged++;continue;}
        $query('UPDATE dbo.sp_tor SET tor_status_id=?,'.($clearDepartment?'dc_department_id=NULL,':'').'dc_user_update_id=?,dc_user_update_cost_id=?,d_update=GETDATE() WHERE tor_id=?',array($target,$userId,$costId,$row['id']));
        // Record the status for every affected PR, including workline-only corrections.
        $query('INSERT INTO NMU_ERPLOG..sys_log_change (table_name,row_id,row_field,field_name,old_value,new_value,user_id,date_create,remarks) VALUES(?,?,?,?,?,?,?,GETDATE(),?)',array('sp_tor',$row['id'],'tor_id','tor_status_id',$row['tor_status_id'],$target,$userId,$remark));
        if ($departmentChanged) $query('INSERT INTO NMU_ERPLOG..sys_log_change (table_name,row_id,row_field,field_name,old_value,new_value,user_id,date_create,remarks) VALUES(?,?,?,?,?,?,?,GETDATE(),?)',array('sp_tor',$row['id'],'tor_id','dc_department_id',$row['dc_department_id'],null,$userId,$remark));
        $changed++;
    }
    return array('changed'=>$changed,'unchanged'=>$unchanged,'batch'=>$batch);
}
