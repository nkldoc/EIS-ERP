<?php
// Isolated HTTP fixture. Never connects to SQL Server or external services.
$testRoot = getenv('EIS_WORKSPACE_SECURITY_TEST_ROOT');
if (!$testRoot || !is_dir($testRoot)) { http_response_code(404); exit; }
error_reporting(E_ALL);
ini_set('display_errors', '1');
require_once dirname(__DIR__, 2) . '/app/WorkspaceSecurity.php';
require_once dirname(__DIR__, 2) . '/app/SafeUpload.php';
require_once dirname(__DIR__, 2) . '/app/CheckingAdminSecurity.php';
$route = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
if ($route === '/config-guard' || $route === '/config-state') {
    if ($route === '/config-state') {
        session_save_path($testRoot . '/sessions'); session_name('EIS_PROCURE_SESSID'); session_start();
        $_SESSION = ['user_id'=>2, 'last_activity'=>time()-(int)($_GET['age'] ?? 0)];
        session_write_close(); echo json_encode(['success'=>true]); exit;
    }
    $_SERVER['SCRIPT_FILENAME'] = dirname(__DIR__, 2) . '/public/procure/cm/api/mn_CmImpBank.php';
    require dirname(__DIR__, 2) . '/public/procure/conf/config.php';
    echo json_encode(['success'=>true]); exit;
}
session_save_path($testRoot . '/sessions');
session_name('SECURITY_TEST'); session_start();
header('Content-Type: application/json');
if ($route === '/state') {
    $_SESSION = ['user_id'=>(int)($_GET['user'] ?? 0), 'dc_center_user'=>(int)($_GET['admin'] ?? 0), 'dc_cost_id'=>38];
    echo json_encode(['csrf'=>WorkspaceSecurity::csrfToken()]); exit;
}
if ($route === '/portal') {
    $id = bin2hex(random_bytes(16));
    file_put_contents($testRoot . '/portal/sess_' . $id, 'dc_user_id|i:42;i_permit_procure|i:' . (int)($_GET['permit'] ?? 1) . ';');
    echo json_encode(['portal'=>$id]); exit;
}
if ($route === '/identity') { echo json_encode(['user'=>$_SESSION['user_id'] ?? 0]); exit; }
if ($route === '/guard') {
    WorkspaceSecurity::guardProcure(dirname(__DIR__, 2) . '/public/procure/' . ($_GET['script'] ?? 'cm/api/mn_CmImpBank.php'), dirname(__DIR__, 2) . '/public/procure');
    echo json_encode(['success'=>true]); exit;
}
if ($route === '/admin') {
    CheckingAdminSecurity::guard((string)($_GET['mode'] ?? 'generateOnetimeOTP'));
    echo json_encode(['success'=>true]); exit;
}
if ($route === '/upload') {
    try {
        SafeUpload::validate($_FILES['file'] ?? [], (string)($_GET['type'] ?? 'pdf'), 100);
        if (isset($_POST['pr'])) SafeUpload::component($_POST['pr']);
        echo json_encode(['success'=>true]);
    } catch (InvalidArgumentException $e) { WorkspaceSecurity::deny(400, $e->getMessage()); }
    exit;
}
class DatabaseServer {
    public function QueryParam($sql, $params) {
        if (strpos($sql, 'UPDATE') === 0) return true;
        if (strpos($sql, 'a.dc_emp_id > 1') !== false) return new ArrayIterator([['dc_user_id'=>4,'c_user_name'=>'test','dc_emp_id'=>5,'c_full_name'=>'Test','c_password'=>'MUST_NOT_LEAK']]);
        if (strpos($sql, 'sp_sign_document') !== false) return new ArrayIterator($params[0] === 7 && $params[1] === 'PR123' ? [['document_id'=>7,'c_code'=>'PR123']] : []);
        if (strpos($sql, 'NMU_DATACENTER') !== false && strpos($sql, 'c_user_name=?') !== false) return new ArrayIterator($params === [42, 'user@example.test'] ? [['dc_user_id'=>42]] : []);
        if (stripos($sql, 'select a.dc_user_id') !== false) return new ArrayIterator($params[0] === 1234 ? [[
            'dc_user_id'=>1234,'c_user_name'=>'user@example.test','dc_cost_id'=>38,'dc_emp_id'=>5,'c_full_name'=>'Test User',
            'cost_name'=>'Test','cost_code'=>'38','dc_area_id'=>1,'i_type_user'=>1,'dc_cost_acc_id'=>0,'dc_center_user'=>42,
            'sp_emp_id'=>5,'dc_department_id'=>1,'dc_department_type_id'=>1,'i_seq'=>1,'i_level'=>1,
            'c_sp_emp'=>'Test','c_department_type'=>'Test','c_department'=>'Test','c_position'=>'Test'
        ]] : []);
        return new ArrayIterator([]);
    }
    public function Fetch($rows) {
        if (!$rows->valid()) return false;
        $row = $rows->current(); $rows->next(); return $row;
    }
}
class i_date { public function extDateBuddha($date) { return $date; } }
class apiUtil {}
define('STATUS_ENABLE', 1);
define('YEARBG', 2027);
define('DB_CENTER', 'NMU_DATACENTER.dbo.');
define('DOMAIN', ['en'=>'procure','th'=>'Test']);
define('__VPRODUCT_', 'test');
$endpoints = ['/users'=>'public/supplies/bi/api/All_empUserRight.php', '/supplies-upload'=>'public/supplies/upload/uploadFile.php', '/bank'=>'public/procure/cm/api/mn_CmImpBank.php', '/procure-login'=>'public/procure/access/login_1.php', '/procure-switch'=>'public/procure/access/login_1.php'];
if (!isset($endpoints[$route])) { http_response_code(404); exit; }
$file = dirname(__DIR__, 2) . '/' . $endpoints[$route];
$source = file_get_contents($file);
$_SERVER['SCRIPT_FILENAME'] = $route === '/procure-switch' ? dirname($file) . '/login_3.php' : $file;
// Use the real endpoint with only configuration/DB/date dependencies replaced.
$source = preg_replace('~^(?:require_once|include)\([^\n]*(?:config\.php|DatabaseServer\.php|apiUtil\.php|i_date\.class\.php)[^\n]*\);[^\n]*$~m', '', $source);
$source = preg_replace('~^require_once __DIR__[^\n]*(?:config\.php|DatabaseServer\.php)[^\n]*;[^\n]*$~m', '', $source);
$source = str_replace('__DIR__', var_export(dirname($file), true), $source);
$source = str_replace("'D:/Documents/'", var_export($testRoot . '/documents/', true), $source);
if ($route === '/bank') WorkspaceSecurity::requireLogin();
eval('?>' . $source);
