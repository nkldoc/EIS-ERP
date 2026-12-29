<?php
// Add transfer provenance only to PRs already returned by the permission-filtered list.
function prMenuReturnEncode($value) {
    return htmlspecialchars((string)$value,ENT_QUOTES | ENT_SUBSTITUTE,'UTF-8');
}
function prMenuReturnHtml($row,$history) {
    $source=trim((string)($history['source_code'] ?? ''));
    if ($source==='') $source=$history['old_value']===null?'ยังไม่บันทึก':'สถานะ '.$history['old_value'];
    $sourceLabel=$source.' '.($history['source_name'] ?? '');
    $targetLabel=trim(($history['target_code'] ?? '').' '.($history['target_name'] ?? ''));
    $tooltip="PR ที่ย้าย/ย้อนสถานะเมนู\nจาก: ".trim($sourceLabel)."\nไป: ".$targetLabel
        ."\nวันที่: ".($history['moved_at'] ?? '')
        ."\nผู้ทำรายการ: ".(($history['actor_name'] ?? '') ?: 'User ID '.$history['user_id'])
        ."\nรายละเอียด: ".($history['remarks'] ?? '');
    $correction=(int)($row['sp_tor_delete'] ?? 0)===1;
    if ($correction) $tooltip.="\nส่งแก้ไข: ".($row['tor_delete_comment'] ?? '');
    $html='<span class="pr-menu-transfer-code" data-pr-menu-transfer="1" title="'.prMenuReturnEncode($tooltip).'">';
    $html.='<b style="color:'.($correction?'#F43217':'#7c3aed').'">'.prMenuReturnEncode($row['c_code']).'</b>';
    if ($correction) $html.=' <b style="color:#F43217">(แก้ไข)</b>';
    if ((int)$row['tor_status_id']>0) $html.='<img id="img-'.(int)$row['id'].'" src="../images/icons/database_start.png" alt="" />';
    $html.='<span style="display:block;color:#7c3aed;font-size:10px;font-weight:bold;line-height:14px">[ย้ายจาก '.prMenuReturnEncode($source).']</span></span>';
    return $html;
}
function prMenuReturnDecorate($db,$data) {
    if (!is_array($data) || !$data) return $data;
    $ids=array();
    foreach ($data as $row) {
        if (isset($row['c_codeStatus'],$row['tor_status_id']) && (int)($row['id'] ?? 0)>0) $ids[(int)$row['id']]=(int)$row['id'];
    }
    if (!$ids) return $data;
    $history=array();
    foreach (array_chunk(array_values($ids),1000) as $chunk) {
        $sql="SELECT t.tor_id AS id,moved.old_value,moved.new_value,
            CONVERT(varchar(23),moved.date_create,121) AS moved_at,moved.remarks,moved.user_id,
            src.c_code AS source_code,src.c_name AS source_name,dst.c_code AS target_code,dst.c_name AS target_name,
            u.c_full_name AS actor_name
            FROM dbo.sp_tor t
            CROSS APPLY (SELECT TOP 1 CONVERT(nvarchar(4000),l.old_value) AS old_value,
                CONVERT(nvarchar(4000),l.new_value) AS new_value,l.date_create,l.remarks,l.user_id
                FROM NMU_ERPLOG..sys_log_change l
                WHERE l.table_name='sp_tor' AND l.row_id=CONVERT(varchar(30),t.tor_id) AND l.field_name='tor_status_id'
                  AND ISNULL(CONVERT(nvarchar(4000),l.old_value),'')<>ISNULL(CONVERT(nvarchar(4000),l.new_value),'')
                ORDER BY l.date_create DESC,CONVERT(nvarchar(4000),l.old_value),CONVERT(nvarchar(4000),l.new_value)) moved
            LEFT JOIN dbo.sp_status_hdr src ON CONVERT(varchar(30),src.sp_status_hdr_id)=moved.old_value
            LEFT JOIN dbo.sp_status_hdr dst ON dst.sp_status_hdr_id=t.tor_status_id
            LEFT JOIN dbo.dc_user u ON u.dc_user_id=moved.user_id
            WHERE t.tor_id IN (".implode(',',array_fill(0,count($chunk),'?')).")
              AND moved.new_value=CONVERT(varchar(30),t.tor_status_id)
              AND (moved.remarks LIKE 'PR menu transfer %' OR moved.remarks LIKE 'Admin status correction %')
              AND (t.d_tor_status_date IS NULL OR t.d_tor_status_date<=moved.date_create)";
        // History is optional presentation data. A log DB outage must not break the work list.
        $stmt=@sqlsrv_query($db->conn,$sql,$chunk,array('QueryTimeout'=>10));
        if ($stmt===false) {
            $logDir=dirname(__DIR__,5).'/storage/logs';
            if (is_dir($logDir) && is_writable($logDir)) {
                @error_log(date('c').' PR menu history SQL: '.json_encode(sqlsrv_errors()).PHP_EOL,3,$logDir.'/pr-menu-return-history.log');
            }
            return $data;
        }
        while ($entry=sqlsrv_fetch_array($stmt,SQLSRV_FETCH_ASSOC)) $history[(int)$entry['id']]=$entry;
        sqlsrv_free_stmt($stmt);
    }
    foreach ($data as &$row) {
        $id=(int)($row['id'] ?? 0);
        if (!isset($history[$id]) || !isset($row['c_codeStatus'],$row['tor_status_id'])) continue;
        $entry=$history[$id];
        // The list and its metadata query may straddle another user's update.
        if ((string)$row['tor_status_id']!==(string)$entry['new_value']) continue;
        $row['c_codeStatus']=prMenuReturnHtml($row,$entry);
    }
    unset($row);return $data;
}
