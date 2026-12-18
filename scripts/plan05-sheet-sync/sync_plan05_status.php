<?php
/**
 * ซิงก์สถานะแผน 05 จากระบบ EIS ไปคอลัมน์ "ฝ่ายพัสดุรับเรื่อง" ของชีต Google (ผ่าน Apps Script Web App)
 *
 * ใช้:  php scripts/plan05-sheet-sync/sync_plan05_status.php            (ดูผลต่างเฉยๆ ไม่เขียนชีต)
 *       php scripts/plan05-sheet-sync/sync_plan05_status.php --apply    (เขียนชีตเฉพาะแถวที่ต่าง รันครั้งเดียว)
 *       php scripts/plan05-sheet-sync/sync_plan05_status.php --watch-api (เหมือน --watch แต่ถาม bi/api/List_Plan05Fingerprint ทุก watch_interval วินาที ไม่ต้องต่อฐานข้อมูล)
 *       php scripts/plan05-sheet-sync/sync_plan05_status.php --watch    (เฝ้าดูต่อเนื่อง เกือบเรียลไทม์ เขียนชีตทันทีที่มีการจอง/ยกเลิก)
 *
 * โหมด --watch: ทุก ~5 วินาทีตรวจลายนิ้วมือ (checksum) ของ PR/การจองเงินที่ผูกแผน 05 ด้วยคิวรีเบามาก
 * เมื่อลายนิ้วมือเปลี่ยน (มีคนจอง/ยกเลิกจอง/ผูกแผน) จึงค่อยเทียบสถานะเต็มและเขียนชีต (หน่วงรวมราว 10 วินาที)
 * และทุก 10 นาทีเทียบเต็มหนึ่งรอบเพื่อเก็บตก  ต้องมี ext sqlsrv และตั้งค่า "db" ในไฟล์ตั้งค่า
 *
 * ตั้งค่า: storage/secrets/plan05-sheet-sync.json (ไม่อยู่ใน git) หรือ env
 *   { "web_app_url": "https://script.google.com/macros/s/.../exec", "secret": "...",
 *     "api_url": "https://eis.nmu.ac.th/supplies/bi/api/List_Budget_Procurement_ByAsset",
 *     "year_th": 2570, "year_en": 2027, "verify_ssl": true,
 *     "db": { "server": ".", "user": "sa", "password": "..." }, "watch_interval": 5 }
 *   env: PLAN05_SHEET_URL, PLAN05_SHEET_SECRET, PLAN05_API_URL
 *
 * กติกา (ตั้งใจแคบ เพื่อไม่ทับสิ่งที่คนกรอกเอง) เขียนชีตเฉพาะ 2 กรณี และเฉพาะเมื่อค่าในชีตเป็น "ได้รับเรื่อง"/"ยังไม่ได้รับเรื่อง":
 *   1) ระบบมี PR ใช้งานอยู่ + จองเงินแล้ว (สถานะ 1)            แต่ชีตเป็น "ยังไม่ได้รับเรื่อง"  -> เขียน "ได้รับเรื่องแล้ว"
 *   2) ระบบมี PR ใช้งานอยู่ + ไม่มีการจองเงิน (สถานะ 2)         แต่ชีตเป็น "ได้รับเรื่องแล้ว"    -> เขียน "ยังไม่ได้รับเรื่อง"
 * แผนที่ชีตเป็น "อยู่ระหว่างดำเนินการ"/ยกเลิก หรือไม่มี PR ไม่แตะเลย  ใช้เฉพาะแผน 05 (06 ไม่เกี่ยว)
 */
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }

$apply = in_array('--apply', $argv, true);
$watch = in_array('--watch', $argv, true);
$watchApi = in_array('--watch-api', $argv, true); // เหมือน --watch แต่ถามลายนิ้วมือผ่าน API (ไม่ต้องต่อฐานข้อมูลตรง)
if ($watchApi) { $watch = true; }
$root = dirname(__DIR__, 2);
$cfg = array();
$cfgFile = $root . '/storage/secrets/plan05-sheet-sync.json';
foreach ($argv as $a) { if (strpos($a, '--config=') === 0) { $cfgFile = substr($a, 9); } } // เช่น --config=storage/secrets/plan06-sheet-sync.json สำหรับชีตแผน 06
if (is_file($cfgFile)) {
    $cfg = json_decode((string) file_get_contents($cfgFile), true) ?: array();
}
$cfg += array('year_th' => 2570, 'year_en' => 2027, 'verify_ssl' => true, 'watch_interval' => 5, 'plan_prefix' => '05-', 'not_received_text' => 'ยังไม่ได้เรื่อง');
$planPrefix = ($cfg['plan_prefix'] === '06-') ? '06-' : '05-'; // 05- เดิม / 06- ชีตแผน 06
$planNo = substr($planPrefix, 0, 2);
$webApp = getenv('PLAN05_SHEET_URL') ?: ($cfg['web_app_url'] ?? '');
$secret = getenv('PLAN05_SHEET_SECRET') ?: ($cfg['secret'] ?? '');
$apiUrl = getenv('PLAN05_API_URL') ?: ($cfg['api_url'] ?? '');
if ($webApp === '' || $secret === '' || $apiUrl === '') {
    fwrite(STDERR, "ตั้งค่าไม่ครบ (web_app_url / secret / api_url) ดูหัวไฟล์\n");
    exit(2);
}
$verify = (bool) $cfg['verify_ssl'];

function http_json($url, $payload = null, $verify = true)
{
    $ch = curl_init($url);
    $opt = array(
        CURLOPT_RETURNTRANSFER => true, CURLOPT_FOLLOWLOCATION => true, CURLOPT_MAXREDIRS => 5,
        CURLOPT_TIMEOUT => 60, CURLOPT_SSL_VERIFYPEER => $verify, CURLOPT_SSL_VERIFYHOST => $verify ? 2 : 0,
    );
    if ($payload !== null) {
        $opt[CURLOPT_POST] = true;
        $opt[CURLOPT_HTTPHEADER] = array('Content-Type: application/json');
        $opt[CURLOPT_POSTFIELDS] = json_encode($payload, JSON_UNESCAPED_UNICODE);
    }
    curl_setopt_array($ch, $opt);
    $body = curl_exec($ch);
    $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $err = curl_error($ch);
    curl_close($ch);
    if ($body === false || $code >= 400) {
        throw new RuntimeException("HTTP $code $err : $url");
    }
    $j = json_decode($body, true);
    if (!is_array($j)) {
        throw new RuntimeException('ตอบกลับไม่ใช่ JSON: ' . substr((string) $body, 0, 200));
    }
    return $j;
}

function logline($root, $msg)
{
    global $planNo;
    $dir = $root . '/storage/logs';
    if (!is_dir($dir)) { @mkdir($dir, 0777, true); }
    @file_put_contents($dir . '/plan' . ($planNo ?: '05') . '-sheet-sync.log', date('Y-m-d H:i:s') . ' ' . $msg . PHP_EOL, FILE_APPEND);
}

// เทียบสถานะระบบกับชีต แล้วเขียนเฉพาะแถวที่ต่าง (ถ้า $apply) คืนจำนวนแถวที่ต่าง
function sync_once($apply, $webApp, $secret, $apiUrl, $cfg, $verify, $root, $quiet = false, &$sheetCache = null, $useCache = false)
{
    global $planPrefix, $planNo;
    $say = function ($s) use ($quiet) { if (!$quiet) { echo $s; } };
    // 1) สถานะจากระบบ (ใช้ API เดียวกับแดชบอร์ด เพื่อให้ตัวเลขตรงกัน)
    $sys = http_json($apiUrl . '?fn=List_ByAsset&year_th=' . intval($cfg['year_th']) . '&year_en=' . intval($cfg['year_en']) . '&plan_prefix=' . $planPrefix, null, $verify);
    $plans = array();
    foreach (($sys['data'] ?? array()) as $r) {
        $code = (string) ($r['plan_code'] ?? '');
        if (strpos($code, $planPrefix) !== 0) { continue; }
        // แผนที่แตกหลายแหล่งเงินมีหลายแถว สถานะเหมือนกัน เก็บแถวแรก
        if (!isset($plans[$code])) { $plans[$code] = $r; }
    }

    // 2) ค่าในชีต
    if ($useCache && is_array($sheetCache)) {
        $sheet = array('ok' => true, 'rows' => $sheetCache); // ใช้ค่าที่จำไว้ (ตอนเขียน ชีตตรวจ expect ซ้ำเสมอ)
    } else {
        $sheet = http_json($webApp, array('secret' => $secret, 'action' => 'read'), $verify);
        if (empty($sheet['ok'])) { throw new RuntimeException('อ่านชีตไม่สำเร็จ: ' . ($sheet['error'] ?? '?')); }
        $sheetCache = $sheet['rows'];
    }
    $sheetRows = array();
    $notReceivedSpelling = null;
    foreach ($sheet['rows'] as $r) {
        $sheetRows[$r['plan_code']] = $r['status'];
        if ($notReceivedSpelling === null && preg_match('/^ยังไม่ได้(รับ)?เรื่อง/u', $r['status'])) {
            $notReceivedSpelling = $r['status']; // ใช้ตัวสะกดเดียวกับที่ชีตใช้อยู่ (ชีตเดิมพิมพ์ "ยังไม่ได้เรื่อง")
        }
    }
    if ($notReceivedSpelling === null) { $notReceivedSpelling = $cfg['not_received_text']; }
    $received = 'ได้รับเรื่องแล้ว';

    // 3) เทียบ
    $updates = array();
    foreach ($plans as $code => $r) {
        if (!isset($sheetRows[$code])) { continue; }
        $cur = $sheetRows[$code];
        $st = intval($r['status'] ?? 0);
        $hasPr = intval($r['has_pr'] ?? 0) === 1;
        $hasRsv = intval($r['has_reserve'] ?? 0) === 1;
        $curReceived = (mb_strpos($cur, 'ได้รับเรื่อง') === 0);
        $curNot = (preg_match('/^ยังไม่ได้(รับ)?เรื่อง/u', $cur) === 1);
        if ($st === 1 && $hasPr && $hasRsv && $curNot) {
            $updates[] = array('plan_code' => $code, 'expect' => $cur, 'value' => $received);
        } elseif ($st === 2 && $hasPr && !$hasRsv && $curReceived) {
            $updates[] = array('plan_code' => $code, 'expect' => $cur, 'value' => $notReceivedSpelling);
        }
    }

    $say('แผน ' . $planNo . ' ในระบบ ' . count($plans) . ' แผน / ในชีต ' . count($sheetRows) . " แถว\n");
    if (!$updates) {
        $say("ชีตตรงกับระบบแล้ว ไม่มีอะไรต้องแก้\n");
        return 0;
    }
    foreach ($updates as $u) {
        $say(($apply ? 'แก้ ' : 'จะแก้ ') . $u['plan_code'] . ': "' . $u['expect'] . '" -> "' . $u['value'] . "\"\n");
    }
    if (!$apply) {
        $say("(โหมดดูผล ยังไม่เขียนชีต ใส่ --apply เพื่อเขียนจริง)\n");
        return count($updates);
    }
    $res = http_json($webApp, array('secret' => $secret, 'action' => 'write', 'updates' => $updates), $verify);
    if (empty($res['ok'])) { throw new RuntimeException('เขียนชีตไม่สำเร็จ: ' . ($res['error'] ?? '?')); }
    foreach ($res['results'] as $x) {
        if ($x['result'] === 'changed' || $x['result'] === 'not_found') { $sheetCache = null; }
        if ($x['result'] === 'updated' && is_array($sheetCache)) {
            foreach ($sheetCache as $i => $cr) {
                if ($cr['plan_code'] === $x['plan_code']) { $sheetCache[$i]['status'] = $x['to']; }
            }
        }
        $say('  ' . $x['plan_code'] . ' => ' . $x['result'] . (isset($x['current']) ? ' (ชีตเป็น "' . $x['current'] . '")' : '') . "\n");
        logline($root, $x['plan_code'] . ' ' . $x['result'] . ' ' . json_encode($x, JSON_UNESCAPED_UNICODE));
    }
    return count($updates);
}

// ลายนิ้วมือของข้อมูลที่ทำให้สถานะแผน 05 เปลี่ยน (PR ที่ผูกแผน 05 + การจองเงินของ PR นั้น) คิวรีเบา
function plan05_fingerprint($conn)
{
    $sql = "SELECT COUNT(*) AS n, CHECKSUM_AGG(CHECKSUM(t.tor_id, t.i_enabled, t.plan_code, m.bg_reserve_money_id, m.i_enable, m.i_reserve, m.i_last, m.f_amt)) AS h
            FROM NMU_ERP.dbo.sp_tor t
            LEFT JOIN NMU_EIS.dbo.bg_reserve_money m ON m.pr_id = t.tor_id AND m.i_sys = 1
            WHERE t.plan_code LIKE '%05-%'
               OR EXISTS (SELECT 1 FROM NMU_ERP.dbo.sp_tor_plan p WHERE p.tor_id = t.tor_id AND p.plan_code LIKE '05-%')";
    $st = sqlsrv_query($conn, $sql);
    if ($st === false) { throw new RuntimeException('คิวรีลายนิ้วมือไม่สำเร็จ: ' . json_encode(sqlsrv_errors(), JSON_UNESCAPED_UNICODE)); }
    $row = sqlsrv_fetch_array($st, SQLSRV_FETCH_ASSOC);
    return ($row['n'] ?? 0) . ':' . ($row['h'] ?? 0);
}

if (!$watch) {
    try {
        $n = sync_once($apply, $webApp, $secret, $apiUrl, $cfg, $verify, $root);
        if ($apply && $n === 0) { logline($root, 'ok no-diff'); }
        exit(0);
    } catch (Throwable $e) {
        fwrite(STDERR, 'ผิดพลาด: ' . $e->getMessage() . "\n");
        logline($root, 'ERROR ' . $e->getMessage());
        exit(1);
    }
}

// ---- โหมดเฝ้าดู ----
if ($watchApi) {
    // ลายนิ้วมือจาก server ผ่าน API เบา (ค่าเริ่มต้น: โฟลเดอร์เดียวกับ api_url)
    $fpUrl = $cfg['fingerprint_url'] ?? (substr($apiUrl, 0, strrpos($apiUrl, '/') + 1) . 'List_Plan05Fingerprint') . '?plan_prefix=' . $planPrefix;
    $getFp = function () use ($fpUrl, $verify) {
        $j = http_json($fpUrl, null, $verify);
        if (empty($j['success']) || !isset($j['fp'])) { throw new RuntimeException('ลายนิ้วมือจาก API ไม่สำเร็จ: ' . $fpUrl); }
        return (string) $j['fp'];
    };
} else {
    if (!function_exists('sqlsrv_connect') || empty($cfg['db']['server'])) {
        fwrite(STDERR, "โหมด --watch ต้องมี ext sqlsrv และตั้งค่า db.server/user/password ในไฟล์ตั้งค่า\n");
        exit(2);
    }
    $conn = sqlsrv_connect($cfg['db']['server'], array(
        'UID' => $cfg['db']['user'] ?? '', 'PWD' => $cfg['db']['password'] ?? '',
        'CharacterSet' => 'UTF-8', 'TrustServerCertificate' => true, 'LoginTimeout' => 10,
    ));
    if ($conn === false) {
        fwrite(STDERR, 'เชื่อมฐานข้อมูลไม่ได้: ' . json_encode(sqlsrv_errors(), JSON_UNESCAPED_UNICODE) . "\n");
        exit(2);
    }
    $getFp = function () use ($conn) { return plan05_fingerprint($conn); };
}
$interval = max(1, intval($cfg['watch_interval']));
echo "เริ่มเฝ้าดู (ตรวจทุก {$interval} วินาที, เทียบเต็มทุก 10 นาที) กด Ctrl+C เพื่อหยุด\n";
logline($root, 'watch start');
$last = null;
$sheetCache = null;
$lastFull = 0;
$failStreak = 0;
while (true) {
    try {
        $fp = $getFp();
        $dueFull = (time() - $lastFull) >= 600;
        if ($fp !== $last || $dueFull) {
            $why = $last === null ? 'เริ่มต้น' : ($fp !== $last ? 'ข้อมูลเปลี่ยน' : 'เทียบตามรอบ');
            $t0 = microtime(true);
            $n = sync_once(true, $webApp, $secret, $apiUrl, $cfg, $verify, $root, true, $sheetCache, !$dueFull && $last !== null);
            $last = $fp;
            $lastFull = time();
            if ($n > 0 || $why === 'ข้อมูลเปลี่ยน') {
                echo date('H:i:s') . " $why: แก้ชีต $n แถว (" . round(microtime(true) - $t0, 1) . " วิ)\n";
            }
            logline($root, "sync $why updates=$n");
        }
        $failStreak = 0;
    } catch (Throwable $e) {
        $failStreak++;
        fwrite(STDERR, date('H:i:s') . ' ผิดพลาด: ' . $e->getMessage() . "\n");
        logline($root, 'ERROR ' . $e->getMessage());
        $last = null; // ลองเทียบเต็มใหม่รอบหน้า
        sleep(min(60, 5 * $failStreak));
    }
    sleep($interval);
}
