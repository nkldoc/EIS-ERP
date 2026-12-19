<?php
declare(strict_types=1);

require_once __DIR__ . '/../public/supplies/conf/presence/PresenceEnvironment.php';
$files = [
    __DIR__ . '/../public/supplies/conf/presence/presence.config.php',
    __DIR__ . '/../public/procure/conf/presence/presence.config.php',
];
$checks = 0;
function checkProfile(bool $condition, string $message): void {
    global $checks;
    if (!$condition) throw new RuntimeException($message);
    $checks++;
}
putenv('EIS_PRESENCE_CONFIG');
putenv('EIS_APP_ENV');
try {
    foreach ($files as $file) {
        foreach (['eis.nmu.ac.th', 'doc-eis.nmu.ac.th', '10.10.10.2'] as $host) {
            $_SERVER['HTTP_HOST'] = $host;
            $config = PresenceEnvironment::config($file);
            checkProfile($config['directory'] === '//NMU-EIS-DOC/EIS-Presence$', 'Production share mismatch');
            checkProfile($config['websocket_url'] === 'wss://doc-eis.nmu.ac.th/eis-docs/presence', 'Production URL mismatch');
        }
        foreach (['dev-eis.nmu.ac.th', 'localhost:8080', '127.0.0.1'] as $host) {
            $_SERVER['HTTP_HOST'] = $host;
            $config = PresenceEnvironment::config($file);
            checkProfile(strpos($config['directory'], '//') !== 0, 'Dev must not use production share');
            checkProfile($config['websocket_url'] === 'wss://dev-eis.nmu.ac.th:4003/presence', 'Dev URL mismatch');
        }
        putenv('EIS_APP_ENV=production');
        $_SERVER['HTTP_HOST'] = 'dev-eis.nmu.ac.th';
        checkProfile(PresenceEnvironment::config($file)['directory'] === '//NMU-EIS-DOC/EIS-Presence$', 'Explicit production override ignored');
        putenv('EIS_APP_ENV=dev');
        $_SERVER['HTTP_HOST'] = 'eis.nmu.ac.th';
        checkProfile(PresenceEnvironment::config($file)['websocket_url'] === 'wss://dev-eis.nmu.ac.th:4003/presence', 'Explicit dev override ignored');
        putenv('EIS_APP_ENV');
    }
    putenv('EIS_APP_ENV=invalid');
    $rejected = false;
    try { PresenceEnvironment::config($files[0]); }
    catch (RuntimeException $e) { $rejected = true; }
    checkProfile($rejected, 'Invalid environment must be rejected');
    echo "PASS: {$checks} environment profile checks\n";
} finally {
    putenv('EIS_APP_ENV');
    putenv('EIS_PRESENCE_CONFIG');
}
