<?php
// Offline endpoint regression: php -n tests/checking-matching-period-test.php
class DatabaseServer {
    public static $params;
    public static $query;
    public static $budgetType = 2;
    private $index = 0;
    public function GetDataBySQL($sql, $params) {
        if ($params !== array(12)) throw new RuntimeException('Source ID must be bound');
        return array('c_code'=>'  TEST001/2567/2570 ', 'i_period'=>31, 'i_type_bg'=>self::$budgetType);
    }
    public function QueryParam($sql, $params) {
        self::$query = $sql;
        self::$params = $params;
        return true;
    }
    public function Fetch($stmt) {
        if ($this->index++ >= 2) return false;
        return array('contract_code'=>'TEST001/'.(2566+$this->index), 'i_period'=>31);
    }
}
foreach (array('supplies', 'procure') as $workspace) {
    $source = file_get_contents(__DIR__.'/../public/'.$workspace.'/sp/tor/api/checkingMatchingPeriod.php');
    $source = preg_replace('/^<\?php\s*|^require_once[^;]+;\s*/m', '', $source);
    $endpointCode = $source;
    foreach (array(0,1,2,3,4,5) as $budgetType) {
    DatabaseServer::$budgetType = $budgetType;
    $continuing = in_array($budgetType, array(2,3), true);
    $_GET = array('sp_check_period_hdr_id'=>12);
    $_SESSION = array('user_id'=>1);
    http_response_code(200);
    ob_start();
    eval($endpointCode);
    $result = json_decode(ob_get_clean(), true);
    if (!$result['success'] || count($result['data']) !== 2 ||
        DatabaseServer::$params !== array($continuing ? 'TEST001' : 'TEST001/2567/2570',31)) {
        throw new RuntimeException('Contract prefix / installment lookup failed');
    }
    if (strpos(DatabaseServer::$query, "CHARINDEX('/')") !== false ||
        (strpos(DatabaseServer::$query, "CHARINDEX('/', c.c_code + '/')") !== false) !== $continuing ||
        (!$continuing && strpos(DatabaseServer::$query, 'LTRIM(RTRIM(c.c_code))=?') === false) ||
        strpos(DatabaseServer::$query, 'AND p.i_period=?') === false) {
        throw new RuntimeException('Exact prefix and period predicates required');
    }
    $_SESSION = array();
    ob_start();
    eval($endpointCode);
    $result = json_decode(ob_get_clean(), true);
    if ($result['success'] || http_response_code() !== 401) throw new RuntimeException('Login required');
    }
}
echo "PASS: continuing projects match across years; other contracts retain full code/year; both endpoints require login\n";
