<?php
declare(strict_types=1);

$root = sys_get_temp_dir() . '/integration-secrets-test-' . bin2hex(random_bytes(8));
mkdir($root);
mkdir($root . '/app');
copy(__DIR__ . '/../app/IntegrationSecrets.php', $root . '/app/IntegrationSecrets.php');
$originalEnvironmentKey = getenv('GEMINI_API_KEY');
putenv('GEMINI_API_KEY');
require $root . '/app/IntegrationSecrets.php';

$checks = 0;
function checkSecret(bool $condition, string $message): void
{
    global $checks;
    if (!$condition) throw new RuntimeException($message);
    $checks++;
}

$secretPath = $root . '/storage/security/integration-secrets.json';
try {
    checkSecret(IntegrationSecrets::get('GEMINI_API_KEY') === '', 'missing key should be empty');
    IntegrationSecrets::set('EXISTING_SECRET', 'preserve-this-value');
    IntegrationSecrets::set('GEMINI_API_KEY', 'test-gemini-api-key-0123456789');
    checkSecret(IntegrationSecrets::get('GEMINI_API_KEY') === 'test-gemini-api-key-0123456789', 'saved key should be readable by the server');
    checkSecret(IntegrationSecrets::get('EXISTING_SECRET') === 'preserve-this-value', 'saving a key must preserve other integration secrets');
    checkSecret(IntegrationSecrets::isManagedByEnvironment('GEMINI_API_KEY') === false, 'file keys are not environment managed');

    putenv('GEMINI_API_KEY=environment-managed-test-key');
    checkSecret(IntegrationSecrets::isManagedByEnvironment('GEMINI_API_KEY'), 'environment key should take precedence');
    checkSecret(IntegrationSecrets::get('GEMINI_API_KEY') === 'environment-managed-test-key', 'environment key should be returned');
    $blocked = false;
    try {
        IntegrationSecrets::set('GEMINI_API_KEY', 'test-gemini-api-key-0123456789');
    } catch (RuntimeException $error) {
        $blocked = true;
    }
    checkSecret($blocked, 'environment-managed keys must not be overwritten from the UI');
    echo 'PASS: ' . $checks . " integration secret checks\n";
} finally {
    if ($originalEnvironmentKey === false) {
        putenv('GEMINI_API_KEY');
    } else {
        putenv('GEMINI_API_KEY=' . $originalEnvironmentKey);
    }
    foreach ([$secretPath, $secretPath . '.lock'] as $file) {
        if (is_file($file)) unlink($file);
    }
    if (is_file($root . '/app/IntegrationSecrets.php')) unlink($root . '/app/IntegrationSecrets.php');
    foreach ([$root . '/storage/security', $root . '/storage', $root . '/app', $root] as $directory) {
        if (is_dir($directory)) rmdir($directory);
    }
}
