<?php
function medsupApiInboxOwner($suppliesDb, $userId)
{
    $record = $suppliesDb->GetDataBySQL(
        "SELECT u.c_user_name, u.c_full_name, e.c_email
         FROM dbo.dc_user u LEFT JOIN dbo.dc_emp e ON e.dc_emp_id=u.dc_emp_id
         WHERE u.dc_user_id=? AND u.i_enable=1 AND u.i_delete=2",
        array(intval($userId))
    );
    if (!is_array($record)) return null;
    foreach (array($record['c_email'] ?? '', $record['c_user_name'] ?? '') as $candidate) {
        $email = strtolower(trim((string)$candidate));
        if (filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return array('email'=>$email, 'name'=>trim((string)($record['c_full_name'] ?? '')) ?: $email);
        }
    }
    return null;
}

// A matching old receipt alone does not prove that this Request was imported.
function medsupApiInboxImportedIds($mysql, $db, $owner)
{
    $hasReferences = $db->GetDataBySQL("SELECT CASE WHEN
        COL_LENGTH('NMU_ERP.dbo.sp_tor_period_bill','c_ref_pr_id') IS NOT NULL AND
        COL_LENGTH('NMU_ERP.dbo.sp_tor_period_bill','c_ref_po_id') IS NOT NULL AND
        COL_LENGTH('NMU_ERP.dbo.sp_tor_period_bill_receive','c_ref_chk_id') IS NOT NULL
        THEN 1 ELSE 0 END", array());
    if (!$hasReferences) return array();
    $email = medsupApiInboxEmailExpression();
    $sql = "SELECT q.id,q.request_id,q.payload FROM sp_erp_confirmation q JOIN sp_api_incoming_log l ON l.request_id=q.request_id
        WHERE q.confirmed_at IS NULL AND l.status_code=200 AND l.method='POST'
        AND l.uri IN ('/api-eis/procure/incoming/irV1','/procure/incoming/irV1')";
    $params = array();
    if (empty($owner['is_admin'])) {$sql .= " AND $email=?"; $params[]=$owner['email'];}
    $stmt=$mysql->prepare($sql); $stmt->execute($params);
    $ids=array();
    foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
        $requestId = (string)($row['request_id'] ?? '');
        if (!preg_match('/^[a-f0-9]{32}$/D', $requestId)) continue;
        $item=json_decode($row['payload'],true);
        if (!is_array($item)) continue;
        $values=array();
        foreach (array('pr_id','po_id','chk_id','c_arrive_code','c_doc_ref') as $key) {
            $value=$item[$key] ?? '';
            $values[]=is_scalar($value) ? trim((string)$value) : '';
        }
        if (in_array('', $values, true)) continue;
        $values[] = 'irV1-' . $requestId . '.json';
        $found=$db->GetDataBySQL("SELECT TOP 1 r.sp_tor_period_bill_receive_id
            FROM NMU_ERP.dbo.sp_tor_period_bill_receive r
            JOIN NMU_ERP.dbo.sp_tor_period_bill b ON b.sp_tor_period_bill_id=r.sp_tor_period_bill_id
            JOIN NMU_ERP.dbo.sp_tor_period_bill_import i ON i.sp_tor_period_bill_import_id=b.sp_tor_period_bill_import_id
            WHERE r.i_enabled=1 AND b.i_enabled=1 AND b.c_ref_pr_id=? AND b.c_ref_po_id=?
            AND r.c_ref_chk_id=? AND r.c_erp_stock_code=? AND r.c_receive_code=?
            AND i.i_enabled=1 AND i.c_file_name=?",$values);
        if ($found) $ids[]=intval($row['id']);
    }
    return $ids;
}

function medsupApiInboxImportedExpression($owner)
{
    $ids=array_map('intval', $owner['imported_ids'] ?? array());
    return "(q.confirmed_at IS NOT NULL" . ($ids ? ' OR q.id IN ('.implode(',', $ids).')' : '') . ')';
}

// Bridge to the persisted irV1 inbox. Uses the supplies session and MySQL connector.
function medsupApiInbox($suppliesDb, $mode)
{
    $isAdmin = intval($_SESSION['user_id'] ?? 0) === 1 || intval($_SESSION['i_type_user'] ?? 0) === 2;
    $allowed = $suppliesDb->GetDataBySQL(
        "SELECT COUNT(*) FROM dc_menu m WHERE m.i_enable=1 AND m.i_delete=2
         AND m.c_filelocation LIKE ? AND (?=2 OR EXISTS
         (SELECT 1 FROM dc_user_menu u WHERE u.dc_menu_id=m.dc_menu_id AND u.dc_user_id=?))",
        array('%ST00097%', $isAdmin ? 2 : intval($_SESSION['i_type_user'] ?? 0), intval($_SESSION['user_id']))
    );
    if (!$allowed) {
        imp_json(array('success'=>false, 'msg'=>'ไม่มีสิทธิ์นำเข้าสัญญาเวชภัณฑ์'));
    }
    // Resolve ownership from the logged-in user's record, never a client-supplied email.
    $owner = medsupApiInboxOwner($suppliesDb, $_SESSION['user_id']);
    if (!$owner && !$isAdmin) {
        imp_json(array('success'=>false, 'msg'=>'ไม่พบอีเมลผู้ใช้ กรุณาตรวจสอบอีเมลในทะเบียนผู้ใช้ก่อนรับรายการ API'));
    }
    if (!$owner) $owner = array('email'=>'', 'name'=>(string)($_SESSION['user_name'] ?? 'Admin'));
    $owner['is_admin'] = $isAdmin;
    require_once __DIR__ . '/../../_conf/mysql_connect.php';
    if (empty($_SESSION['medsup_api_inbox_csrf'])) $_SESSION['medsup_api_inbox_csrf'] = bin2hex(random_bytes(32));
    if ($mode === 'API_STATUS' && (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST'
        || !hash_equals($_SESSION['medsup_api_inbox_csrf'], (string)($_POST['csrf_token'] ?? '')))) {
        imp_json(array('success'=>false, 'msg'=>'กรุณาเปิดรายการ API ใหม่ก่อนเปลี่ยนสถานะ'));
    }
    try {
        if ($mode === 'API_STATUS' && !$isAdmin && isset($_POST['responsible_email'])
            && strtolower(trim((string)$_POST['responsible_email'])) !== $owner['email']) {
            throw new InvalidArgumentException('ปรับสถานะได้เฉพาะรายการที่คุณเป็นผู้รับผิดชอบ');
        }
        $mysql = spMysqlConnect();
        $owner['imported_ids'] = medsupApiInboxImportedIds($mysql, $suppliesDb, $owner);
        $result = $mode === 'API_STATUS'
            ? medsupApiInboxChangeStatus($mysql, $owner, $_POST, intval($_SESSION['user_id']))
            : medsupApiInboxFetch($mysql, $owner, $mode, $_REQUEST);
        $result['csrf_token'] = $_SESSION['medsup_api_inbox_csrf'];
        if ($isAdmin && $mode === 'API_LIST' && !empty($result['data'])) {
            $emails = array_values(array_unique(array_filter(array_column($result['data'], 'responsible_email'))));
            $names = array();
            if ($emails) {
                $marks = implode(',', array_fill(0, count($emails), '?'));
                $stmt = $suppliesDb->QueryParam("SELECT LOWER(LTRIM(RTRIM(COALESCE(NULLIF(LTRIM(RTRIM(e.c_email)),''),u.c_user_name)))) AS email,
                    u.c_full_name FROM dbo.dc_user u LEFT JOIN dbo.dc_emp e ON e.dc_emp_id=u.dc_emp_id
                    WHERE u.i_enable=1 AND u.i_delete=2 AND
                    LOWER(LTRIM(RTRIM(COALESCE(NULLIF(LTRIM(RTRIM(e.c_email)),''),u.c_user_name)))) IN ($marks)", $emails);
                while ($row = $suppliesDb->Fetch($stmt)) $names[$row['email']] = $row['c_full_name'];
            }
            foreach ($result['data'] as &$row) $row['responsible_name'] = $names[$row['responsible_email']] ?? ($row['responsible_email'] ?: 'ไม่ระบุผู้รับผิดชอบ');
            unset($row);
        }
    } catch (InvalidArgumentException $e) {
        imp_json(array('success'=>false, 'msg'=>$e->getMessage()));
    } catch (Throwable $e) {
        error_log('medsup API inbox: ' . get_class($e));
        imp_json(array('success'=>false, 'msg'=>'อ่านหรือบันทึกคิว irV1 ไม่สำเร็จ กรุณาตรวจฐานข้อมูล API และติดตั้ง migration สถานะรายการ API'));
    }
    imp_json($result);
}


// Resolve both current and legacy sender fields for already persisted queue rows.
function medsupApiInboxEmailExpression()
{
    $payload = "CASE WHEN JSON_VALID(q.payload) THEN q.payload ELSE '{}' END";
    $primary = "LOWER(TRIM(JSON_UNQUOTE(JSON_EXTRACT($payload, '$.responsible_email'))))";
    $legacy = "LOWER(TRIM(JSON_UNQUOTE(JSON_EXTRACT($payload, '$.c_user_full_name'))))";
    return "COALESCE(NULLIF($primary,''),CASE WHEN $legacy LIKE '%_@_%._%' THEN $legacy ELSE NULL END)";
}

function medsupApiInboxFetch($mysql, $owner, $mode, $request)
{
        $emailExpression = medsupApiInboxEmailExpression();
        // Legacy ownerless rows are saved under '' by the admin status action.
        // Match that same partition on reads; SQL NULL never equals an empty string.
        $statusJoin = " LEFT JOIN sp_erp_api_import_status s ON s.request_id=q.request_id AND s.owner_email=COALESCE($emailExpression,'') ";
        $admin = !empty($owner['is_admin']);
        $imported = medsupApiInboxImportedExpression($owner);
        // Use the saved route, not a URL provided by the browser. Both deployed prefixes are supported.
        $filter = "l.status_code=200 AND l.method='POST'
            AND l.uri IN ('/api-eis/procure/incoming/irV1','/procure/incoming/irV1')";
        $scopeParams = array();
        if (!$admin) {
            $filter .= " AND $emailExpression=?";
            $scopeParams[] = $owner['email'];
        }
        if ($mode === 'API_LIST') {
            $status = (string)($request['status_filter'] ?? '1');
            if (!in_array($status, array('0','1','all'), true)) {
                throw new InvalidArgumentException('ตัวกรองสถานะไม่ถูกต้อง');
            }
            $params = $scopeParams;
            if ($status !== 'all') {
                $filter .= " AND NOT $imported AND COALESCE(s.is_active,1)=?";
                $params[] = intval($status);
            }
            $page = max(1, min(100000, intval($request['page'] ?? 1)));
            $offset = ($page - 1) * 25;
            $countExpression = $admin ? "COUNT(DISTINCT q.request_id,COALESCE($emailExpression,''))" : 'COUNT(DISTINCT q.request_id)';
            $count = $mysql->prepare("SELECT $countExpression
                FROM sp_erp_confirmation q JOIN sp_api_incoming_log l ON l.request_id=q.request_id $statusJoin
                WHERE $filter");
            $count->execute($params);
            $total = intval($count->fetchColumn());
            $list = $mysql->prepare("SELECT q.request_id, l.received_at, l.username, COUNT(*) AS row_count, MIN($imported) AS is_imported,
                    COALESCE($emailExpression,'') AS responsible_email,
                    COALESCE(s.is_active,1) AS is_active, s.reason AS status_reason,
                    s.changed_name AS status_changed_name,s.changed_at AS status_changed_at
                FROM sp_erp_confirmation q JOIN sp_api_incoming_log l ON l.request_id=q.request_id $statusJoin
                WHERE $filter GROUP BY q.request_id,l.received_at,l.username,$emailExpression,s.is_active,s.reason,s.changed_name,s.changed_at
                ORDER BY l.received_at DESC,q.request_id DESC,responsible_email LIMIT 25 OFFSET $offset");
            $list->execute($params);
            $rows = $list->fetchAll(PDO::FETCH_ASSOC);
            foreach ($rows as &$row) {
                $email = $admin ? (string)($row['responsible_email'] ?? '') : $owner['email'];
                $row['responsible_name'] = $admin ? $email : $owner['name'];
                $row['responsible_email'] = $email;
                $row['can_manage_status'] = empty($row['is_imported']) && ($admin || ($email !== '' && $email === $owner['email'])) ? 1 : 0;
            }
            unset($row);
            return array('success'=>true, 'data'=>$rows, 'total'=>$total, 'page'=>$page, 'is_admin'=>$admin);
        }
        $requestId = (string)($request['request_id'] ?? '');
        if (!preg_match('/^[a-f0-9]{32}$/D', $requestId)) {
            return array('success'=>false, 'msg'=>'เลข Request ไม่ถูกต้อง');
        }
        if ($admin) {
            if (!isset($request['responsible_email']) || !is_string($request['responsible_email'])) {
                return array('success'=>false, 'msg'=>'กรุณาเลือกผู้รับผิดชอบจากรายการ API');
            }
            $filter .= " AND COALESCE($emailExpression,'')=?";
            $scopeParams[] = strtolower(trim($request['responsible_email']));
        }
        $stmt = $mysql->prepare("SELECT q.payload FROM sp_erp_confirmation q
            JOIN sp_api_incoming_log l ON l.request_id=q.request_id $statusJoin
            WHERE $filter AND q.confirmed_at IS NULL AND NOT $imported AND q.request_id=? AND COALESCE(s.is_active,1)=1 ORDER BY q.item_index LIMIT 1001");
        $stmt->execute(array_merge($scopeParams, array($requestId)));
        $items = array();
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $item = json_decode($row['payload']);
            if (!is_object($item) || !count(get_object_vars($item))) {
                throw new RuntimeException('Invalid irV1 item');
            }
            $items[] = $item;
        }
        if (!$items || count($items) > 1000) {
            return array('success'=>false, 'msg'=>'ไม่พบรายการรอรับ หรือจำนวนรายการเกินกำหนด กรุณาโหลดใหม่');
        }
        return array('success'=>true, 'data'=>$items, 'request_id'=>$requestId);
}

function medsupApiInboxChangeStatus($mysql, $owner, $input, $userId)
{
    // The selected partition may differ from the actor only for a session-authorized admin.
    $targetEmail = $owner['email'];
    if (!empty($owner['is_admin'])) {
        if (!isset($input['responsible_email']) || !is_string($input['responsible_email'])) {
            throw new InvalidArgumentException('กรุณาเลือกผู้รับผิดชอบจากรายการ API');
        }
        $targetEmail = strtolower(trim($input['responsible_email']));
    } elseif (isset($input['responsible_email'])
        && strtolower(trim((string)$input['responsible_email'])) !== $targetEmail) {
        throw new InvalidArgumentException('ปรับสถานะได้เฉพาะรายการที่คุณเป็นผู้รับผิดชอบ');
    }
    $requestId = (string)($input['request_id'] ?? '');
    $active = (string)($input['is_active'] ?? '');
    $expected = (string)($input['expected_is_active'] ?? '');
    $reason = trim((string)($input['reason'] ?? ''));
    if (!preg_match('/^[a-f0-9]{32}$/D', $requestId)
        || !in_array($active, array('0','1'), true) || !in_array($expected, array('0','1'), true)) {
        throw new InvalidArgumentException('รายการหรือสถานะไม่ถูกต้อง กรุณาโหลดรายการใหม่');
    }
    if ($reason === '' || preg_match_all('/./us', $reason) > 1000) {
        throw new InvalidArgumentException('กรุณาระบุเหตุผล 1–1,000 ตัวอักษร');
    }
    $mysql->beginTransaction();
    try {
        $emailExpression = medsupApiInboxEmailExpression();
        $imported = medsupApiInboxImportedExpression($owner);
        // Lock selected queue rows first, serializing updates even before a status row exists.
        $stmt = $mysql->prepare("SELECT q.id FROM sp_erp_confirmation q
            JOIN sp_api_incoming_log l ON l.request_id=q.request_id
            WHERE q.request_id=? AND q.confirmed_at IS NULL AND NOT $imported AND l.status_code=200 AND l.method='POST'
            AND l.uri IN ('/api-eis/procure/incoming/irV1','/procure/incoming/irV1')
            AND COALESCE($emailExpression,'')=? ORDER BY q.id FOR UPDATE");
        $stmt->execute(array($requestId, $targetEmail));
        if (!$stmt->fetchAll(PDO::FETCH_ASSOC)) throw new InvalidArgumentException('ไม่พบรายการรอรับของคุณ');
        $stmt = $mysql->prepare('SELECT is_active FROM sp_erp_api_import_status WHERE request_id=? AND owner_email=? FOR UPDATE');
        $stmt->execute(array($requestId, $targetEmail));
        $previous = $stmt->fetchColumn();
        $previous = $previous === false ? 1 : intval($previous);
        if ($previous !== intval($expected)) throw new InvalidArgumentException('สถานะถูกเปลี่ยนแล้ว กรุณาโหลดรายการใหม่');
        if ($previous === intval($active)) throw new InvalidArgumentException('กรุณาเลือกสถานะที่ต่างจากเดิม');
        $stmt = $mysql->prepare('INSERT INTO sp_erp_api_import_status
            (request_id,owner_email,is_active,reason,changed_by,changed_name,changed_at)
            VALUES (?,?,?,?,?,?,UTC_TIMESTAMP()) ON DUPLICATE KEY UPDATE
            is_active=VALUES(is_active),reason=VALUES(reason),changed_by=VALUES(changed_by),
            changed_name=VALUES(changed_name),changed_at=VALUES(changed_at)');
        $stmt->execute(array($requestId, $targetEmail, intval($active), $reason, $userId, $owner['name']));
        $stmt = $mysql->prepare('INSERT INTO sp_erp_api_import_status_audit
            (request_id,owner_email,old_is_active,new_is_active,reason,changed_by,changed_name,changed_at)
            VALUES (?,?,?,?,?,?,?,UTC_TIMESTAMP())');
        $stmt->execute(array($requestId, $targetEmail, $previous, intval($active), $reason, $userId, $owner['name']));
        $mysql->commit();
        return array('success'=>true, 'msg'=>'บันทึกสถานะรายการ API แล้ว');
    } catch (Throwable $e) {
        if ($mysql->inTransaction()) $mysql->rollBack();
        throw $e;
    }
}
