<?php
// Offline: fake statements verify ownership is bound in count/list/detail queries.
require __DIR__.'/../public/supplies/sp/tor/api/medsupApiInbox.php';
function check($ok, $message) {if (!$ok) throw new RuntimeException($message);}
class SuppliesOwnerFake {
    public $record;
    function GetDataBySQL($sql, $params) {
        check($params === array(7), 'Identity must come from session user ID');
        check(strpos($sql, 'u.i_enable=1 AND u.i_delete=2') !== false, 'Only active user identity');
        return $this->record;
    }
}
$supplies = new SuppliesOwnerFake();
$supplies->record = array('c_email'=>' Owner@NMU.AC.TH ', 'c_user_name'=>'other@example.org', 'c_full_name'=>'ผู้รับผิดชอบ');
$owner = medsupApiInboxOwner($supplies, 7);
check($owner === array('email'=>'owner@nmu.ac.th','name'=>'ผู้รับผิดชอบ'), 'Normalize employee email and display registered name');
$supplies->record['c_email'] = '';
check(medsupApiInboxOwner($supplies, 7)['email'] === 'other@example.org', 'Email login fallback');
$supplies->record = array('c_user_name'=>'administrator', 'c_email'=>'');
check(medsupApiInboxOwner($supplies, 7) === null, 'No email means no access, including admin');
class InboxStatementFake {
    public $sql, $params;
    function __construct($sql) {$this->sql=$sql;}
    function execute($params) {
        $this->params=$params;
        check(strpos($this->sql, "'$.responsible_email'" ) !== false, 'Every query filters row ownership');
        check(strpos($this->sql, 'LOWER(TRIM(') !== false, 'Case and whitespace normalization');
        check(strpos($this->sql, medsupApiInboxEmailExpression()) !== false, 'Count/list/detail use shared legacy-aware email resolution');
        check(strpos($this->sql, '$.c_user_full_name') !== false, 'Persisted legacy email is supported');
        check($params[0] === 'owner@nmu.ac.th', 'Owner email is server-bound');
        if (strpos($this->sql, 'SELECT q.payload') !== false) check(strpos($this->sql, "q.confirmed_at IS NULL") !== false, 'Only pending rows selectable');
    }
    function fetchColumn() {return 1;}
    function fetchAll($style) {
        if (strpos($this->sql, 'SELECT q.payload') !== false) {
            check(strpos($this->sql, 'COALESCE(s.is_active,1)=1') !== false, 'Inactive requests cannot be selected via direct API');
            // Simulates a request owned entirely by another user: inaccessible even by ID.
            if ($this->params[1] === str_repeat('b',32)) return array();
            return array(array('payload'=>json_encode(array('responsible_email'=>'owner@nmu.ac.th', 'pr_id'=>1))));
        }
        return array(array('request_id'=>str_repeat('a',32),'row_count'=>1));
    }
}
class InboxDbFake {
    public $statements = array();
    function prepare($sql) {$stmt = new InboxStatementFake($sql); $this->statements[]=$stmt; return $stmt;}
}
$mysql = new InboxDbFake();
$list = medsupApiInboxFetch($mysql, $owner, 'API_LIST', array('responsible_email'=>'attacker@example.org'));
check($list['total'] === 1 && $list['data'][0]['responsible_name'] === 'ผู้รับผิดชอบ', 'List shows resolved name');
check($list['data'][0]['responsible_email'] === $owner['email'], 'List shows owner email');
check($mysql->statements[0]->params === array($owner['email'], 1), 'Default is active');
foreach (array('0','1','all') as $filter) {
    $filteredDb = new InboxDbFake();
    medsupApiInboxFetch($filteredDb, $owner, 'API_LIST', array('status_filter'=>$filter));
    $params = $filter === 'all' ? array($owner['email']) : array($owner['email'], intval($filter));
    foreach ($filteredDb->statements as $stmt) {
        check($stmt->params === $params, 'Count and list use identical bound filters');
        check(strpos($stmt->sql, 'LEFT JOIN sp_erp_api_import_status') !== false, 'Count and list both join status');
        check((strpos($stmt->sql, 'COALESCE(s.is_active,1)=?') !== false) === ($filter !== 'all'), 'Filter active/inactive/all');
        check((strpos($stmt->sql, 'AND NOT (q.confirmed_at IS NOT NULL') !== false) === ($filter !== 'all'), 'Unchecked filter includes imported records');
    }
}
try {medsupApiInboxFetch($mysql, $owner, 'API_LIST', array('status_filter'=>'invalid')); throw new LogicException('Expected invalid filter rejection');}
catch (InvalidArgumentException $e) {}
$own = medsupApiInboxFetch($mysql, $owner, 'API_ROWS', array('request_id'=>str_repeat('a',32)));
check($own['success'] && count($own['data']) === 1, 'Fetch own rows');
$other = medsupApiInboxFetch($mysql, $owner, 'API_ROWS', array('request_id'=>str_repeat('b',32)));
check(!$other['success'], 'Other owner request denied');
check(!medsupApiInboxFetch($mysql, $owner, 'API_ROWS', array('request_id'=>'invalid'))['success'], 'Invalid ID denied');
echo "PASS: registered owner identity, normalized email, count/list/detail scope, name display and foreign request denial\n";
