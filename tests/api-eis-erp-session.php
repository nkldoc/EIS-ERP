<?php
// Offline: session metadata only, no database or ERP requests.
require __DIR__ . '/../public/api-eis/procure/classes/ErpSimulatorSession.php';
function sessionCheck($condition) { if (!$condition) throw new RuntimeException('Session metadata assertion failed'); }
$session = ['cookie'=>'private-cookie', 'expires'=>2800, 'db'=>'ERPDB1', 'login'=>'test-user'];
$view = erpSimulatorSessionStatus($session,1000);
sessionCheck($view['authenticated'] === true && $view['expires_at'] === 2800 && $view['server_time'] === 1000);
sessionCheck($view['db'] === 'ERPDB1' && $view['login'] === 'test-user');
sessionCheck(!array_key_exists('cookie',$view) && strpos(json_encode($view),'private-cookie') === false);
foreach ([null,[],['expires'=>2800],$session] as $value) {
    $expired = erpSimulatorSessionStatus($value,2800);
    sessionCheck($expired['authenticated'] === false && $expired['expires_at'] === null && $expired['login'] === null);
}
echo "PASS: active, missing and expired ERP session metadata; cookies stay private.\n";
