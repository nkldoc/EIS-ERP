<?php
// Run: php -n tests/procure-dashboard-session-test.php (no DB / Java bridge).
function verifySession($condition, $message) {
    if (!$condition) { throw new RuntimeException($message); }
}
function dashboardIdentity($source, $identity) {
    $_SESSION = $identity;
    $start = strpos($source, '$ss_emp_id =');
    $end = strpos($source, 'function shareSession()', $start);
    if ($end === false) { $end = strpos($source, '?>', $start); }
    $block = substr($source, $start, $end - $start);
    $block = str_replace('exit;', 'throw new LogicException("anonymous");', $block);
    $anonymous = false;
    ob_start();
    try { eval($block); } catch (LogicException $e) { $anonymous = true; }
    $output = ob_get_clean();
    return [$anonymous, $output, $user_id ?? null, $user_name ?? null,
        $dc_cost_id ?? null, $sp_emp_id ?? null, $cfg ?? null];
}
foreach (['dashBoardStatus.php'] as $file) {
    $source = file_get_contents(__DIR__ . '/../public/procure/sp/' . $file);
    verifySession(strpos($source, 'procure_java_session(') === false, 'Retired session function: ' . $file);
    verifySession(strpos($source, 'java_values(') === false, 'Java identity read: ' . $file);
    foreach ([0, 1, 2, 3, 4] as $role) {
        $result = dashboardIdentity($source, ['user_id' => 123, 'user_name' => 'ผู้ทดสอบ',
            'dc_cost_id' => 38, 'sp_emp_id' => 456, 'i_type_emp' => $role]);
        verifySession(!$result[0] && $result[2] === 123 && $result[3] === 'ผู้ทดสอบ'
            && $result[4] === 38 && $result[5] === 456, 'PHP identity must be used');
        verifySession($result[6]['file'] === ($role === 0 ? 'newTor_1' : 'newTor'), 'Role landing page');
        verifySession($result[6]['i_is_graph'] === ($role !== 4), 'Role graph visibility');
    }
    $result = dashboardIdentity($source, ['user_id' => 123]);
    verifySession(!$result[0] && $result[6]['file'] === 'newTor_1', 'Missing role defaults to unit');
    $result = dashboardIdentity($source, []);
    verifySession($result[0] && strpos($result[1], '/procure/access/signin.php') !== false,
        'Anonymous session must return to procure sign-in');
}
$redirectSource = file_get_contents(__DIR__ . '/../public/procure/sp/dashBoard.php');
function checkLegacyDashboard($source, $session) {
    $_SESSION = $session;
    $source = preg_replace('/^<\?php/', '', $source);
    $source = preg_replace('/require_once[^;]+;/', '', $source);
    $source = str_replace('header(', '$destination = (', $source);
    $source = str_replace('exit;', 'return $destination;', $source);
    return eval($source);
}
verifySession(checkLegacyDashboard($redirectSource, ['user_id' => 123])
    === 'Location: /procure/sp/tor_all.php?st=pro0001', 'Legacy dashboard opens PR progress');
verifySession(checkLegacyDashboard($redirectSource, [])
    === 'Location: /procure/access/signin.php', 'Anonymous legacy link requires sign-in');
echo "Procure dashboard PHP session checks passed\n";
