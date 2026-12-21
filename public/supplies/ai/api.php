<?php
declare(strict_types=1);

$repositoryRoot = dirname(__DIR__, 3);
require_once dirname(__DIR__) . '/conf/config.php';
require_once $repositoryRoot . '/app/IntegrationSecrets.php';
require_once $repositoryRoot . '/app/SuppliesAiKnowledge.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, private');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: strict-origin-when-cross-origin');

function suppliesAiRespond(int $status, array $payload): void
{
    http_response_code($status);
    echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
    exit;
}

if (empty($_SESSION['user_id'])) {
    suppliesAiRespond(401, ['error' => 'กรุณาเข้าสู่ระบบจัดซื้อก่อนใช้งาน']);
}

$isImpersonating = isset($_SESSION['impersonation_admin_center_id']) || isset($_SESSION['impersonation_admin']);
$isAdmin = !$isImpersonating && ((int)($_SESSION['user_id'] ?? 0) === 1 || (int)($_SESSION['i_type_user'] ?? 0) === 2);
try {
    $apiKey = IntegrationSecrets::get('GEMINI_API_KEY');
} catch (RuntimeException $error) {
    error_log('Supplies AI secret configuration is unavailable: ' . $error->getMessage());
    suppliesAiRespond(503, ['error' => 'ไฟล์ตั้งค่า AI อ่านไม่ได้ กรุณาติดต่อผู้ดูแลระบบ']);
}
$manualPath = $repositoryRoot . '/app/knowledge/supplies-production-user-manual.md';
$readinessMessage = $apiKey === ''
    ? 'ผู้ดูแลระบบยังไม่ได้ตั้งค่า Gemini API'
    : (!is_file($manualPath)
        ? 'ยังไม่ได้ติดตั้งคู่มือฐานความรู้'
        : (!function_exists('curl_init') ? 'เซิร์ฟเวอร์ยังไม่เปิดใช้งาน cURL' : ''));

$method = strtoupper((string)($_SERVER['REQUEST_METHOD'] ?? 'GET'));
if ($method === 'GET') {
    $_SESSION['supplies_ai_csrf'] ??= bin2hex(random_bytes(32));
    $payload = [
        'ready' => $readinessMessage === '',
        'message' => $readinessMessage,
        'csrf' => $_SESSION['supplies_ai_csrf'],
        'user' => ['name' => (string)($_SESSION['user_name'] ?? '')],
        'canManageKey' => $isAdmin,
    ];
    if ($isAdmin) {
        $payload['keyConfigured'] = $apiKey !== '';
        $payload['keyManagedByEnvironment'] = IntegrationSecrets::isManagedByEnvironment('GEMINI_API_KEY');
    }
    suppliesAiRespond(200, $payload);
}
if ($method !== 'POST') {
    header('Allow: GET, POST');
    suppliesAiRespond(405, ['error' => 'ไม่รองรับวิธีเรียกใช้งานนี้']);
}

$csrf = (string)($_SERVER['HTTP_X_CSRF_TOKEN'] ?? '');
$expectedCsrf = (string)($_SESSION['supplies_ai_csrf'] ?? '');
if ($csrf === '' || $expectedCsrf === '' || !hash_equals($expectedCsrf, $csrf)) {
    suppliesAiRespond(403, ['error' => 'เซสชันหมดอายุหรือคำขอไม่ถูกต้อง กรุณาโหลดหน้าใหม่']);
}
if (stripos((string)($_SERVER['CONTENT_TYPE'] ?? ''), 'application/json') !== 0) {
    suppliesAiRespond(415, ['error' => 'รูปแบบคำขอไม่ถูกต้อง']);
}
$contentLength = (int)($_SERVER['CONTENT_LENGTH'] ?? 0);
if ($contentLength > 8192) {
    suppliesAiRespond(413, ['error' => 'คำถามยาวเกินกำหนด']);
}
$rawBody = file_get_contents('php://input', false, null, 0, 8193);
if ($rawBody === false || strlen($rawBody) > 8192) {
    suppliesAiRespond(413, ['error' => 'คำถามยาวเกินกำหนด']);
}
try {
    $body = json_decode($rawBody, true, 16, JSON_THROW_ON_ERROR);
} catch (JsonException $error) {
    suppliesAiRespond(400, ['error' => 'รูปแบบคำถามไม่ถูกต้อง']);
}
if (!is_array($body)) {
    suppliesAiRespond(400, ['error' => 'รูปแบบคำถามไม่ถูกต้อง']);
}
$action = is_string($body['action'] ?? null) ? $body['action'] : 'ask';
if ($action === 'save_key') {
    if (!$isAdmin) suppliesAiRespond(403, ['error' => 'เฉพาะผู้ดูแลระบบ Supplies เท่านั้นที่ตั้งค่า Gemini API key ได้']);
    if (IntegrationSecrets::isManagedByEnvironment('GEMINI_API_KEY')) {
        suppliesAiRespond(409, ['error' => 'Gemini API key ถูกกำหนดจาก environment ของเซิร์ฟเวอร์ จึงแก้ไขจากหน้านี้ไม่ได้']);
    }
    $newKey = is_string($body['apiKey'] ?? null) ? trim($body['apiKey']) : '';
    if (preg_match('/^[\x21-\x7E]{20,512}$/', $newKey) !== 1) {
        suppliesAiRespond(400, ['error' => 'กรุณากรอก Gemini API key ให้ถูกต้อง โดยไม่เว้นวรรคและไม่เกิน 512 ตัวอักษร']);
    }
    try {
        IntegrationSecrets::set('GEMINI_API_KEY', $newKey);
    } catch (InvalidArgumentException $error) {
        suppliesAiRespond(400, ['error' => 'รูปแบบ Gemini API key ไม่ถูกต้อง']);
    } catch (RuntimeException $error) {
        error_log('Supplies AI secret save failed: ' . $error->getMessage());
        suppliesAiRespond(500, ['error' => 'บันทึก key ไม่สำเร็จ กรุณาตรวจสิทธิ์เขียนโฟลเดอร์ storage/security']);
    }
    $savedKey = IntegrationSecrets::get('GEMINI_API_KEY');
    $saveReadinessMessage = $savedKey === ''
        ? 'บันทึก key แล้ว แต่ยังตั้งค่า key ไม่สำเร็จ กรุณาติดต่อผู้ดูแลระบบ'
        : (!is_file($manualPath)
            ? 'บันทึก key แล้ว แต่ยังไม่ได้ติดตั้งคู่มือฐานความรู้'
            : (!function_exists('curl_init') ? 'บันทึก key แล้ว แต่เซิร์ฟเวอร์ยังไม่เปิดใช้งาน cURL' : ''));
    suppliesAiRespond(200, [
        'saved' => $savedKey !== '',
        'ready' => $saveReadinessMessage === '',
        'message' => $saveReadinessMessage,
        'keyConfigured' => $savedKey !== '',
    ]);
}
if ($action !== 'ask') {
    suppliesAiRespond(400, ['error' => 'คำสั่งไม่ถูกต้อง']);
}
if ($readinessMessage !== '') {
    suppliesAiRespond(503, ['error' => $readinessMessage]);
}
$question = is_array($body) && is_string($body['question'] ?? null) ? trim($body['question']) : '';
if ($question === '' || preg_match('//u', $question) !== 1 || preg_match('/^.{0,2000}$/us', $question) !== 1) {
    suppliesAiRespond(400, ['error' => 'กรุณาระบุคำถามไม่เกิน 2,000 ตัวอักษร']);
}

$now = time();
$recentRequests = $_SESSION['supplies_ai_requests'] ?? [];
if (!is_array($recentRequests)) $recentRequests = [];
$recentRequests = array_values(array_filter($recentRequests, static function ($timestamp) use ($now): bool {
    return is_int($timestamp) && $timestamp > $now - 60;
}));
if (count($recentRequests) >= 6) {
    suppliesAiRespond(429, ['error' => 'ส่งคำถามบ่อยเกินไป กรุณารอสักครู่แล้วลองใหม่']);
}
$recentRequests[] = $now;
$_SESSION['supplies_ai_requests'] = $recentRequests;

try {
    $manual = SuppliesAiKnowledge::loadManual();
} catch (RuntimeException $error) {
    error_log('Supplies AI knowledge base is unavailable: ' . $error->getMessage());
    suppliesAiRespond(503, ['error' => 'ฐานความรู้ยังไม่พร้อมใช้งาน กรุณาติดต่อผู้ดูแลระบบ']);
}

$model = getenv('GEMINI_MODEL') ?: 'gemini-3.8-flash';
if (preg_match('/^[A-Za-z0-9._-]{1,80}$/', $model) !== 1) {
    error_log('Supplies AI has an invalid GEMINI_MODEL setting');
    suppliesAiRespond(503, ['error' => 'การตั้งค่าโมเดล AI ไม่ถูกต้อง กรุณาติดต่อผู้ดูแลระบบ']);
}
$requestBody = [
    'systemInstruction' => ['parts' => [['text' => SuppliesAiKnowledge::systemInstruction($manual)]]],
    'contents' => [['role' => 'user', 'parts' => [['text' => $question]]]],
    'generationConfig' => ['temperature' => 0.2, 'maxOutputTokens' => 2048],
];
$encodedRequest = json_encode($requestBody, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
if ($encodedRequest === false) {
    suppliesAiRespond(500, ['error' => 'ไม่สามารถเตรียมคำถามได้ กรุณาลองใหม่']);
}

$handle = curl_init('https://generativelanguage.googleapis.com/v1beta/models/' . rawurlencode($model) . ':generateContent');
if ($handle === false) {
    suppliesAiRespond(503, ['error' => 'ไม่สามารถเริ่มการเชื่อมต่อ AI ได้ กรุณาติดต่อผู้ดูแลระบบ']);
}
if (!curl_setopt_array($handle, [
    CURLOPT_POST => true,
    CURLOPT_POSTFIELDS => $encodedRequest,
    CURLOPT_HTTPHEADER => ['Content-Type: application/json', 'x-goog-api-key: ' . $apiKey],
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_CONNECTTIMEOUT => 10,
    CURLOPT_TIMEOUT => 45,
])) {
    $curlError = curl_error($handle);
    curl_close($handle);
    error_log('Supplies Gemini request setup failed: ' . $curlError);
    suppliesAiRespond(502, ['error' => 'ไม่สามารถเตรียมการเชื่อมต่อ AI ได้ กรุณาติดต่อผู้ดูแลระบบ']);
}
$responseBody = curl_exec($handle);
$curlError = curl_error($handle);
$httpStatus = (int)curl_getinfo($handle, CURLINFO_HTTP_CODE);
curl_close($handle);

if ($responseBody === false) {
    error_log('Supplies Gemini request failed: ' . $curlError);
    suppliesAiRespond(502, ['error' => 'เชื่อมต่อ Gemini ไม่สำเร็จ กรุณาลองใหม่ภายหลัง']);
}
if ($httpStatus < 200 || $httpStatus >= 300) {
    error_log('Supplies Gemini API returned HTTP ' . $httpStatus);
    if ($httpStatus === 401 || $httpStatus === 403) {
        suppliesAiRespond(503, ['error' => 'Gemini API key ใช้งานไม่ได้ กรุณาให้ผู้ดูแลตรวจการตั้งค่า']);
    }
    if ($httpStatus === 429) {
        suppliesAiRespond(429, ['error' => 'Gemini ใช้งานเกินโควตาชั่วคราว กรุณาลองใหม่ภายหลัง']);
    }
    suppliesAiRespond(502, ['error' => 'Gemini ไม่สามารถตอบคำถามนี้ได้ในขณะนี้']);
}
$decodedResponse = json_decode($responseBody, true);
if (!is_array($decodedResponse)) {
    error_log('Supplies Gemini API returned invalid JSON');
    suppliesAiRespond(502, ['error' => 'Gemini ส่งคำตอบกลับไม่ถูกต้อง กรุณาลองใหม่']);
}
$parts = $decodedResponse['candidates'][0]['content']['parts'] ?? [];
$answerParts = [];
if (is_array($parts)) {
    foreach ($parts as $part) {
        if (is_array($part) && is_string($part['text'] ?? null)) {
            $answerParts[] = $part['text'];
        }
    }
}
$answer = trim(implode("\n", $answerParts));
if ($answer === '') {
    $blocked = isset($decodedResponse['promptFeedback']['blockReason']);
    suppliesAiRespond($blocked ? 422 : 502, [
        'error' => $blocked
            ? 'คำถามนี้ไม่สามารถประมวลผลได้ กรุณาปรับคำถามแล้วลองใหม่'
            : 'Gemini ไม่ได้ส่งคำตอบกลับมา กรุณาลองใหม่',
    ]);
}

suppliesAiRespond(200, ['answer' => $answer]);
