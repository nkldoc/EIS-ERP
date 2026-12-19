<?php
declare(strict_types=1);

// Isolated configuration only: no database, production storage or signing keys.
require_once __DIR__ . '/../public/supplies/conf/presence/Presence.php';
$configFile = tempnam(sys_get_temp_dir(), 'presence-ui-');
if ($configFile === false) throw new RuntimeException('Cannot create fixture');
$checks = 0;
function checkPresenceUi(bool $condition, string $message): void {
    global $checks;
    if (!$condition) throw new RuntimeException($message);
    $checks++;
}
try {
    putenv('EIS_PRESENCE_CONFIG=' . $configFile);
    putenv('EIS_DOCS_PRESENCE_DIR');
    putenv('EIS_PRESENCE_WS_URL');
    putenv('EIS_APP_ENV=production');
    $_SERVER['HTTP_HOST'] = 'eis.nmu.ac.th';
    file_put_contents($configFile, '<?php return [];');
    checkPresenceUi(!Presence::enabled(), 'Unconfigured backend must stay disabled');
    $script = Presence::script('SUPPLIES');
    checkPresenceUi(strpos($script, '/supplies/assets/js/presence-chat.js') !== false, 'Production launcher must render without storage config');
    checkPresenceUi(strpos($script, '/supplies/access/presence-token.php') !== false, 'Keep authenticated token endpoint');

    $missing = sys_get_temp_dir() . '/presence-missing-' . bin2hex(random_bytes(8));
    file_put_contents($configFile, '<?php return ' . var_export(['directory'=>$missing], true) . ';');
    checkPresenceUi(!Presence::enabled(), 'Missing storage must not enable backend');
    checkPresenceUi(Presence::script('SUPPLIES') !== '', 'Storage outage must not hide launcher');
    $denied = false;
    try { Presence::token('SUPPLIES', 'fixture', 'Fixture', '', ''); }
    catch (RuntimeException $e) { $denied = true; }
    checkPresenceUi($denied, 'UI visibility must not bypass token readiness');

    // Explicit environment selects production even with an alias hostname.
    $_SERVER['HTTP_HOST'] = 'dev-eis.nmu.ac.th';
    checkPresenceUi(strpos(Presence::script('SUPPLIES'), 'https://doc-eis.nmu.ac.th') !== false, 'Production environment must use production hub fallback');
    file_put_contents($configFile, '<?php return ["enabled"=>false];');
    checkPresenceUi(Presence::script('SUPPLIES') === '', 'Explicit disable must hide launcher');

    file_put_contents($configFile, '<?php return [];');
    putenv('EIS_APP_ENV=dev');
    checkPresenceUi(strpos(Presence::script('SUPPLIES'), 'https://dev-eis.nmu.ac.th:4003') !== false, 'Dev fallback must remain separate');
    echo "PASS: {$checks} Supplies production Messenger checks\n";
} finally {
    unlink($configFile);
    foreach (['EIS_PRESENCE_CONFIG','EIS_DOCS_PRESENCE_DIR','EIS_PRESENCE_WS_URL','EIS_APP_ENV'] as $name) putenv($name);
}
