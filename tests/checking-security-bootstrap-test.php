<?php
// Run: php -n tests/checking-security-bootstrap-test.php
// Exercise checking startup without a server-specific config or database.
declare(strict_types=1);
$page = dirname(__DIR__) . '/public/supplies/sp/checking.php';
$source = file_get_contents($page);
$end = strpos($source, '$adminDetailCheckId =');
if ($end === false) throw new RuntimeException('Checking startup was not found');
$startup = substr($source, 0, $end);
// The local config deliberately does not load WorkspaceSecurity in this test.
// Keep the page's own security dependency; omit unrelated DB/UI dependencies.
$startup = preg_replace_callback('/^require_once[^\r\n]+;/m', static function ($match) {
    return strpos($match[0], '/app/WorkspaceSecurity.php') !== false ? $match[0] : '';
}, $startup);
$startup = str_replace('__DIR__', var_export(dirname($page), true), $startup);
$_SESSION = ['user_id'=>123];
eval('?>' . $startup);
if (!class_exists('WorkspaceSecurity', false)) throw new RuntimeException('Checking must load its own security dependency');
if (!preg_match('/Ext\.checkingAdminCsrf\s*=\s*<\?=\s*(.*?)\s*\?>;/', $source, $match)) {
    throw new RuntimeException('Checking CSRF template was not found');
}
$encoded = eval('return ' . $match[1] . ';');
$token = json_decode($encoded, true);
if (!is_string($token) || strlen($token) !== 64 || !WorkspaceSecurity::validCsrf($token)) {
    throw new RuntimeException('Checking CSRF template did not render a valid token');
}
if (WorkspaceSecurity::validCsrf('invalid')) throw new RuntimeException('Invalid CSRF token accepted');
echo "PASS: checking loads WorkspaceSecurity without config support and renders a valid CSRF token\n";
