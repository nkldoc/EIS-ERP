<?php
// Offline only. No database, network, environment credentials or live key access.
declare(strict_types=1);
$testDir = sys_get_temp_dir() . '/eis-api-security-' . bin2hex(random_bytes(8));
define('EIS_API_SECURITY_TEST_DIR', $testDir);
$previousSecret = getenv('EIS_API_JWT_SECRET');
putenv('EIS_API_JWT_SECRET');
require_once __DIR__ . '/../public/api-eis/procure/classes/ApiSecurity.php';
require_once __DIR__ . '/../public/api-eis/procure/AuthMiddleware.php';
use Firebase\JWT\JWT;
function check($condition, $message) { if (!$condition) throw new RuntimeException($message); }
class SecurityTestAuth extends Auth {
    public static $row = ['id'=>3,'name'=>'tester','email'=>'','role'=>'user','is_active'=>1,'token_version'=>2,'token_lifetime'=>null];
    protected function fetchUser($id) { return (int)$id === 3 ? self::$row : false; }
}
try {
    $key = ApiSecurity::secret();
    check(strlen($key) === 128, 'Generated key length');
    check(ApiSecurity::secret() === $key, 'Signing key must persist');
    $jwt = new JwtHandler(3600);
    $token = $jwt->jwtEncodeData('ignored-legacy-path', ['user_id'=>3,'token_version'=>2]);
    check(isset($jwt->jwtDecodeData($token)['data']), 'Valid signed token rejected');
    $base = ['iss'=>'nmu-procure-api','aud'=>'nmu-procure-api','iat'=>time(),'exp'=>time()+3600,'data'=>['user_id'=>3,'token_version'=>2]];
    foreach (['exp','iat','iss','aud','data'] as $missing) {
        $claims = $base; unset($claims[$missing]);
        check(!isset($jwt->jwtDecodeData(JWT::encode($claims, $key, 'HS256'))['data']), 'Missing claim accepted: ' . $missing);
    }
    $badClaims = [];
    $claims = $base; $claims['aud'] = 'other-api'; $badClaims[] = $claims;
    $claims = $base; $claims['iss'] = 'other-issuer'; $badClaims[] = $claims;
    $claims = $base; $claims['exp'] = time()-1; $claims['iat'] = time()-3600; $badClaims[] = $claims;
    $claims = $base; $claims['exp'] = time()+2592001; $badClaims[] = $claims;
    $claims = $base; unset($claims['data']['token_version']); $badClaims[] = $claims;
    $claims = $base; $claims['data']['user_id'] = ['3']; $badClaims[] = $claims;
    foreach ($badClaims as $claims) check(!isset($jwt->jwtDecodeData(JWT::encode($claims, $key, 'HS256'))['data']), 'Invalid claims accepted');
    check(!isset($jwt->jwtDecodeData(JWT::encode($base, bin2hex(random_bytes(64)), 'HS256'))['data']), 'Wrong signing key accepted');
    check(!isset($jwt->jwtDecodeData(JWT::encode($base, $key, 'HS512'))['data']), 'Wrong algorithm accepted');
    check(!isset($jwt->jwtDecodeData(str_repeat('x', 8193))['data']), 'Oversized token accepted');
    $auth = new SecurityTestAuth(null, ['Authorization'=>'Bearer ' . $token]);
    check($auth->isValid()['success'] === 1, 'Valid user rejected');
    SecurityTestAuth::$row['token_version'] = 3;
    check($auth->isValid()['success'] === 0, 'Revoked token accepted');
    SecurityTestAuth::$row['token_version'] = 2; SecurityTestAuth::$row['is_active'] = 0;
    check($auth->isValid()['success'] === 0, 'Disabled user accepted');
    check((new SecurityTestAuth(null, []))->isValid()['success'] === 0, 'Missing bearer accepted');
    check(ApiSecurity::allow('login','account@example.test',2,300,1000), 'First attempt rejected');
    check(ApiSecurity::allow('login','account@example.test',2,300,1001), 'Second attempt rejected');
    check(!ApiSecurity::allow('login','account@example.test',2,300,1002), 'Limit not enforced');
    check(ApiSecurity::allow('login','other@example.test',2,300,1002), 'Unrelated account blocked');
    check(ApiSecurity::allow('login','account@example.test',2,300,1300), 'Window did not reset');
    foreach (glob($testDir . '/rate-*.json') as $file) check(strpos(file_get_contents($file), '@example.test') === false, 'Limiter retained identifier');
    putenv('EIS_API_JWT_SECRET=short');
    $rejected = false; try { ApiSecurity::secret(); } catch (RuntimeException $e) { $rejected = true; }
    check($rejected, 'Weak configured signing key accepted');
    echo "PASS: private key persistence, strict JWT claims/signature/algorithm, revocation, disabled accounts, request throttling and weak-key rejection.\n";
} finally {
    if ($previousSecret === false) putenv('EIS_API_JWT_SECRET'); else putenv('EIS_API_JWT_SECRET=' . $previousSecret);
    foreach (glob($testDir . '/*') ?: [] as $file) unlink($file);
    if (is_dir($testDir)) rmdir($testDir);
}
