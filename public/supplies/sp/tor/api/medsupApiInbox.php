<?php
// Read-only bridge to the persisted irV1 inbox. Uses the supplies session and MySQL connector.
function medsupApiInbox($suppliesDb, $mode)
{
    $allowed = $suppliesDb->GetDataBySQL(
        "SELECT COUNT(*) FROM dc_menu m WHERE m.i_enable=1 AND m.i_delete=2
         AND m.c_filelocation LIKE ? AND (?=2 OR EXISTS
         (SELECT 1 FROM dc_user_menu u WHERE u.dc_menu_id=m.dc_menu_id AND u.dc_user_id=?))",
        array('%ST00097%', intval($_SESSION['i_type_user'] ?? 0), intval($_SESSION['user_id']))
    );
    if (!$allowed) {
        imp_json(array('success'=>false, 'msg'=>'ไม่มีสิทธิ์นำเข้าสัญญาเวชภัณฑ์'));
    }
    require_once __DIR__ . '/../../_conf/mysql_connect.php';
    try {
        $mysql = spMysqlConnect();
        // Use the saved route, not a URL provided by the browser. Both deployed prefixes are supported.
        $filter = "l.status_code=200 AND l.method='POST'
            AND l.uri IN ('/api-eis/procure/incoming/irV1','/procure/incoming/irV1')
            AND q.confirmed_at IS NULL";
        if ($mode === 'API_LIST') {
            $page = max(1, min(100000, intval($_REQUEST['page'] ?? 1)));
            $offset = ($page - 1) * 25;
            $total = intval($mysql->query("SELECT COUNT(DISTINCT q.request_id)
                FROM sp_erp_confirmation q JOIN sp_api_incoming_log l ON l.request_id=q.request_id
                WHERE $filter")->fetchColumn());
            $rows = $mysql->query("SELECT q.request_id, l.received_at, l.username, COUNT(*) AS row_count
                FROM sp_erp_confirmation q JOIN sp_api_incoming_log l ON l.request_id=q.request_id
                WHERE $filter GROUP BY q.request_id,l.received_at,l.username
                ORDER BY l.received_at DESC,q.request_id DESC LIMIT 25 OFFSET $offset")->fetchAll(PDO::FETCH_ASSOC);
            imp_json(array('success'=>true, 'data'=>$rows, 'total'=>$total, 'page'=>$page));
        }
        $requestId = (string)($_REQUEST['request_id'] ?? '');
        if (!preg_match('/^[a-f0-9]{32}$/D', $requestId)) {
            imp_json(array('success'=>false, 'msg'=>'เลข Request ไม่ถูกต้อง'));
        }
        $stmt = $mysql->prepare("SELECT q.payload FROM sp_erp_confirmation q
            JOIN sp_api_incoming_log l ON l.request_id=q.request_id
            WHERE $filter AND q.request_id=? ORDER BY q.item_index LIMIT 1001");
        $stmt->execute(array($requestId));
        $items = array();
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $item = json_decode($row['payload']);
            if (!is_object($item) || !count(get_object_vars($item))) {
                throw new RuntimeException('Invalid irV1 item');
            }
            $items[] = $item;
        }
        if (!$items || count($items) > 1000) {
            imp_json(array('success'=>false, 'msg'=>'ไม่พบรายการรอรับ หรือจำนวนรายการเกินกำหนด กรุณาโหลดใหม่'));
        }
        imp_json(array('success'=>true, 'data'=>$items, 'request_id'=>$requestId));
    } catch (Throwable $e) {
        error_log('medsup API inbox: ' . get_class($e));
        imp_json(array('success'=>false, 'msg'=>'อ่านคิว irV1 ไม่สำเร็จ กรุณาตรวจการเชื่อมต่อฐานข้อมูล API และตารางคิว'));
    }
}
