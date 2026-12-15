<?php
function suppliesPersonalItems($mode, $input, $userId, $isAdmin, $token, $query) {
    if (!in_array($mode, array('state','note_get','note_save','note_delete','favorite_save'), true)) throw new InvalidArgumentException('คำสั่งไม่ถูกต้อง');
    if (in_array($mode, array('note_save','note_delete','favorite_save'), true)
        && !hash_equals($token, (string)($input['csrf_token'] ?? ''))) throw new DomainException('ข้อมูลยืนยันไม่ถูกต้อง กรุณาเปิดหน้าจอใหม่');
    $parent = max(0, intval($input['parent_id'] ?? 0));
    if ($mode === 'state') {
        $notes = $query('SELECT note_id,title,CONVERT(varchar(10),note_date,23) AS note_date,CONVERT(varchar(19),updated_at,120) AS updated_at FROM dbo.supplies_user_note WHERE user_id=? ORDER BY note_date DESC,note_id DESC', array($userId));
        $favorites = $query('SELECT f.menu_id FROM dbo.supplies_user_favorite f WHERE f.user_id=? AND f.parent_id=? AND EXISTS (SELECT 1 FROM dbo.dc_menu m WHERE m.c_filelocation=f.menu_id AND m.i_enable=1 AND m.i_delete=2'.($isAdmin ? '' : ' AND EXISTS (SELECT 1 FROM dbo.dc_user_menu p WHERE p.dc_menu_id=m.dc_menu_id AND p.dc_user_id=?)').')', $isAdmin ? array($userId,$parent) : array($userId,$parent,$userId));
        return array('notes'=>$notes,'favorites'=>$favorites,'csrf_token'=>$token);
    }
    $id = max(0, intval($input['note_id'] ?? 0));
    if ($mode === 'note_get') {
        $rows = $query('SELECT note_id,title,CONVERT(varchar(10),note_date,23) AS note_date,body FROM dbo.supplies_user_note WHERE note_id=? AND user_id=?', array($id,$userId));
        if (!$rows) throw new OutOfBoundsException('ไม่พบรายการบันทึกของคุณ');
        return $rows[0];
    }
    if ($mode === 'note_delete') {
        $rows = $query('DELETE FROM dbo.supplies_user_note OUTPUT deleted.note_id WHERE note_id=? AND user_id=?', array($id,$userId));
        if (!$rows) throw new OutOfBoundsException('ไม่พบรายการบันทึกของคุณ');
        return array('note_id'=>$rows[0]['note_id']);
    }
    if ($mode === 'note_save') {
        $title = trim((string)($input['title'] ?? ''));
        $body = (string)($input['body'] ?? '');
        $dateText = (string)($input['note_date'] ?? '');
        $date = DateTimeImmutable::createFromFormat('!Y-m-d', $dateText);
        if ($title === '' || preg_match('/^.{1,200}$/us', $title)!==1) throw new InvalidArgumentException('กรุณาระบุชื่อรายการไม่เกิน 200 ตัวอักษร');
        if (strlen($body)>1000000) throw new InvalidArgumentException('ข้อความยาวเกินกำหนด');
        if (!$date || $date->format('Y-m-d')!==$dateText) throw new InvalidArgumentException('วันที่บันทึกไม่ถูกต้อง');
        if ($id) {
            $rows = $query('UPDATE dbo.supplies_user_note SET title=?,note_date=?,body=?,updated_at=SYSDATETIME() OUTPUT inserted.note_id WHERE note_id=? AND user_id=?', array($title,$dateText,$body,$id,$userId));
            if (!$rows) throw new OutOfBoundsException('ไม่พบรายการบันทึกของคุณ');
        } else {
            $rows = $query('INSERT INTO dbo.supplies_user_note(user_id,title,note_date,body) OUTPUT inserted.note_id VALUES(?,?,?,?)', array($userId,$title,$dateText,$body));
        }
        return array('note_id'=>$rows[0]['note_id']);
    }
    $menu = trim((string)($input['menu_id'] ?? ''));
    if ($menu==='' || strlen($menu)>400) throw new InvalidArgumentException('กรุณาเลือกเมนู');
    if ((string)($input['checked'] ?? '') === '1') {
        $access = $query('SELECT TOP 1 m.dc_menu_id FROM dbo.dc_menu m WHERE m.c_filelocation=? AND m.i_enable=1 AND m.i_delete=2'.($isAdmin ? '' : ' AND EXISTS (SELECT 1 FROM dbo.dc_user_menu p WHERE p.dc_menu_id=m.dc_menu_id AND p.dc_user_id=?)'), $isAdmin ? array($menu) : array($menu,$userId));
        if (!$access) throw new DomainException('คุณไม่มีสิทธิ์ใช้เมนูนี้');
        $query('SET XACT_ABORT ON; BEGIN TRAN; IF NOT EXISTS (SELECT 1 FROM dbo.supplies_user_favorite WITH (UPDLOCK,HOLDLOCK) WHERE user_id=? AND parent_id=? AND menu_id=?) INSERT INTO dbo.supplies_user_favorite(user_id,parent_id,menu_id) VALUES(?,?,?); COMMIT;', array($userId,$parent,$menu,$userId,$parent,$menu));
    } else {
        $query('DELETE FROM dbo.supplies_user_favorite WHERE user_id=? AND parent_id=? AND menu_id=?', array($userId,$parent,$menu));
    }
    return array();
}
