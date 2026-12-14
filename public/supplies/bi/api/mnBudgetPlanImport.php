<?php
// นำเข้าไฟล์แผนงบประมาณ (Excel ทะเบียนคุมการใช้จ่ายงปม. เช่น "แผน 06 Final ... .xlsx") -> NMU_ERP..sp_plan_budget
// เพื่อให้แดชบอร์ด Budget_Procurement_Summary ตรงกับ Excel (คอลัมน์ Excel ดู dc/scriptBaseUpdate/sp_plan_budget_excel_import.sql)
//
// mode: UPLOAD  = อัปโหลดไฟล์ .xlsx (multipart "file") -> คืนรายชื่อชีต + ชีตที่แนะนำ
//       PREVIEW = อ่านชีตที่เลือก (sheet=ลำดับชีต, year=ปี พ.ศ.) -> สรุปยอด + เทียบกับฐานข้อมูล (ยังไม่แก้ข้อมูล)
//       APPLY   = นำเข้าจริง (สำรอง sp_plan_budget ของปีนั้นก่อน, transaction เดียว)
//       LOG     = ประวัติการนำเข้า
// สิทธิ์: ผู้ดูแลระบบ (user_id 1 / i_type_user 2) และ "จัดสรรงบประมาณพัสดุ" (user_id 60104) เท่านั้น
include("../../conf/config.php");
include("../../lib/database/DatabaseServer.php");

header('Content-Type: application/json; charset=utf-8');
@set_time_limit(300);
@ini_set('memory_limit', '1024M');

function jout($arr) {
    echo json_encode($arr, JSON_UNESCAPED_UNICODE | JSON_PARTIAL_OUTPUT_ON_ERROR);
    exit;
}

$uid = intval($_SESSION['user_id'] ?? 0);
if ($uid <= 0) {
    http_response_code(401);
    jout(['success' => false, 'msg' => 'Session expired']);
}
$allowed = ($uid === 1) || (intval($_SESSION['i_type_user'] ?? 0) === 2) || ($uid === 60104);
if (!$allowed) {
    jout(['success' => false, 'msg' => 'เฉพาะผู้ดูแลระบบและฝ่ายจัดสรรงบประมาณพัสดุเท่านั้นที่นำเข้าไฟล์แผนได้']);
}

$db = new DatabaseServer();
$mode = $_REQUEST['mode'] ?? '';
$tmpDir = rtrim(sys_get_temp_dir(), '/\\');
$tmpFile = $tmpDir . DIRECTORY_SEPARATOR . 'plan_import_' . $uid . '.xlsx';
$tmpMeta = $tmpDir . DIRECTORY_SEPARATOR . 'plan_import_' . $uid . '.json';

/* ---------------- xlsx reader (ZipArchive + SimpleXML) ---------------- */
function x_read($zip, $name) {
    $s = $zip->getFromName($name);
    return $s === false ? null : $s;
}

function x_sheets($zip) {
    $wb = x_read($zip, 'xl/workbook.xml');
    $rels = x_read($zip, 'xl/_rels/workbook.xml.rels');
    if ($wb === null || $rels === null) {
        return [];
    }
    $map = [];
    $rx = simplexml_load_string($rels);
    foreach ($rx->Relationship as $r) {
        $map[(string) $r['Id']] = (string) $r['Target'];
    }
    $x = simplexml_load_string($wb);
    $x->registerXPathNamespace('m', 'http://schemas.openxmlformats.org/spreadsheetml/2006/main');
    $out = [];
    $i = 0;
    foreach ($x->sheets->sheet as $sh) {
        $a = $sh->attributes('http://schemas.openxmlformats.org/officeDocument/2006/relationships');
        $target = $map[(string) $a['id']] ?? '';
        $target = ltrim(preg_replace('#^/?(xl/)?#', '', $target), '/');
        $out[] = [
            'index' => $i,
            'name' => (string) $sh['name'],
            'hidden' => ((string) $sh['state'] !== '' && (string) $sh['state'] !== 'visible'),
            'path' => 'xl/' . $target,
        ];
        $i++;
    }
    return $out;
}

function x_strings($zip) {
    $s = x_read($zip, 'xl/sharedStrings.xml');
    $out = [];
    if ($s === null) {
        return $out;
    }
    $x = simplexml_load_string($s, 'SimpleXMLElement', LIBXML_PARSEHUGE | LIBXML_COMPACT);
    foreach ($x->si as $si) {
        if (isset($si->t)) {
            $out[] = (string) $si->t;
        } else {
            $t = '';
            foreach ($si->r as $r) {
                $t .= (string) $r->t;
            }
            $out[] = $t;
        }
    }
    return $out;
}

// คืน [เลขแถว => [คอลัมน์ => ค่า]] เฉพาะคอลัมน์ A..T
function x_rows($zip, $sheetPath, $sst) {
    $s = x_read($zip, $sheetPath);
    if ($s === null) {
        return [];
    }
    $x = simplexml_load_string($s, 'SimpleXMLElement', LIBXML_PARSEHUGE | LIBXML_COMPACT);
    $rows = [];
    foreach ($x->sheetData->row as $row) {
        $rn = intval($row['r']);
        $cells = [];
        foreach ($row->c as $c) {
            $ref = (string) $c['r'];
            $col = preg_replace('/\d+/', '', $ref);
            if (strlen($col) > 1 || $col < 'A' || $col > 'T') {
                continue;
            }
            $t = (string) $c['t'];
            $val = null;
            if ($t === 's') {
                $val = $sst[intval($c->v)] ?? null;
            } elseif ($t === 'inlineStr') {
                $val = (string) $c->is->t;
            } elseif ($t === 'e') {
                $val = null; // #NAME? ฯลฯ
            } elseif ($t === 'str') {
                $val = (string) $c->v;
            } elseif (isset($c->v) && (string) $c->v !== '') {
                $val = (float) $c->v;
            }
            if ($val !== null && $val !== '') {
                $cells[$col] = $val;
            }
        }
        if ($cells) {
            $rows[$rn] = $cells;
        }
    }
    return $rows;
}

function n_or_null($v) {
    return ($v === null || $v === '' || !is_numeric($v)) ? null : round((float) $v, 2);
}

// ยอด "รวมทั้งสิ้น" ให้ตรงกับที่ Excel คำนวณ: ค่าแคชของแถวรวมในไฟล์อาจต่างจากที่ Excel แสดง (เช่น 365,080,851.00 vs 365,080,850.99)
// จึงอ่านสูตรของแถวรวมทั้งสิ้น (เช่น SUM(D25+D38+...)) เพื่อรู้ว่ารวมแถวกลุ่มไหนบ้าง แล้วบวกค่าของแถวเหล่านั้นเอง
function x_grand($zip, $sheetPath, $rows) {
    $grandRow = null;
    foreach ($rows as $rn => $c) {
        if (isset($c['C']) && trim((string) $c['C']) === 'รวมทั้งสิ้น') {
            $grandRow = $rn;
            break;
        }
    }
    if ($grandRow === null) {
        return null;
    }
    $xml = x_read($zip, $sheetPath);
    $subRows = [];
    if ($xml !== null && preg_match('~<c r="D' . $grandRow . '"[^>]*>\s*<f[^>]*>([^<]*)</f>~', $xml, $m)) {
        $f = html_entity_decode($m[1]);
        if (preg_match_all('/D(\d+)/', $f, $mm)) {
            $subRows = array_values(array_unique(array_map('intval', $mm[1])));
        }
    }
    $out = [];
    if (count($subRows) >= 5) {
        foreach (['d', 'i', 'l', 'm', 'n', 'o', 'p'] as $k) {
            $col = strtoupper($k);
            $t = 0.0;
            foreach ($subRows as $r) {
                if (isset($rows[$r][$col]) && is_numeric($rows[$r][$col])) {
                    $t += (float) $rows[$r][$col];
                }
            }
            $out[$k] = round($t, 2);
        }
        $out['source'] = 'formula';
        return $out;
    }
    return null;
}

// เลขแหล่งเงินในคอลัมน์ E ของ Excel -> dc_expense_budget_type_id (ค่าอื่น เช่น "1, 3" หรือช่องเพี้ยนเป็นวันที่ = null คงค่าเดิมในฐานข้อมูล)
function fund_id($v) {
    $map = [1 => 4, 2 => 5, 3 => 49, 4 => 8]; // อุดหนุน กทม., อุดหนุนรัฐบาล, เงินรายได้ส่วนงาน, เงินสะสมส่วนงาน
    return is_numeric($v) ? ($map[intval($v)] ?? null) : null;
}

// แถวย่อยของแผน (แผนเดียวซื้อหลาย PR): บวกยอด/เลข PR/เลขหนังสือเข้าแผน และจำยอดแยกตามแหล่งเงินของแต่ละแถว
function add_sub_row(&$plan, $c) {
    $fund = fund_id($c['E'] ?? null) ?? $plan['fund'];
    $has = false;
    foreach (['L' => 'approve', 'M' => 'remain', 'N' => 'remain_wip', 'O' => 'remain_notstart', 'P' => 'cancel'] as $col => $k) {
        $v = n_or_null($c[$col] ?? null);
        if ($v === null) {
            continue;
        }
        $plan[$k] = round(floatval($plan[$k] ?? 0) + $v, 2);
        if (abs($v) >= 0.005) {
            $has = true;
            $plan['by_fund'][(int) $fund][$k] = round(($plan['by_fund'][(int) $fund][$k] ?? 0) + $v, 2);
        }
    }
    $item = isset($c['C']) ? trim((string) $c['C']) : '';
    if ($item !== '' && preg_match_all('/PR\d{8,}/', (string) ($c['Q'] ?? ''), $mm)) {
        foreach ($mm[0] as $pr) {
            $plan['sub_items'][$pr] = $item;
        }
    }
    foreach (['Q' => 'pr', 'K' => 'doc'] as $col => $k) {
        $v = isset($c[$col]) ? trim((string) $c[$col]) : '';
        if ($v === '' || mb_strpos((string) $plan[$k], $v) !== false) {
            continue;
        }
        $plan[$k] = ((string) $plan[$k] === '') ? $v : $plan[$k] . ', ' . $v;
        if ($k === 'pr' && $has) {
            $plan['by_fund'][(int) $fund]['pr'][] = $v;
        }
    }
}

// แผนที่แถวย่อยใช้ตั้งแต่ 2 แหล่งเงิน -> JSON ยอดแยกต่อแหล่ง (budget = ผลรวมคอลัมน์ L-P ของแหล่งนั้น) นอกนั้น null
function fund_split_json($plan) {
    if (count($plan['by_fund']) < 2 || isset($plan['by_fund'][0])) {
        return null;
    }
    $out = [];
    $sum = 0.0;
    foreach ($plan['by_fund'] as $fund => $v) {
        $b = 0.0;
        foreach (['approve', 'remain', 'remain_wip', 'remain_notstart', 'cancel'] as $k) {
            $v[$k] = $v[$k] ?? 0;
            $b += $v[$k];
        }
        $v['budget'] = round($b, 2);
        $v['pr'] = implode(', ', $v['pr'] ?? []);
        $sum += $v['budget'];
        $out[$fund] = $v;
    }
    // ยอดแยกต้องรวมได้เท่างบแผนพอดี ไม่เท่าก็ไม่แยก
    return abs($sum - floatval($plan['budget'])) < 0.01 ? json_encode($out, JSON_UNESCAPED_UNICODE) : null;
}

function sub_items_json($plan) {
    return empty($plan['sub_items']) ? null : json_encode($plan['sub_items'], JSON_UNESCAPED_UNICODE);
}

// แปลงแถวของชีตเป็นรายการแผน (แถวที่มีรหัสแผน 05-/06-...-ปี รวมแถวย่อยข้างใต้)
function parse_plans($rows, $year) {
    $plans = [];
    $group = null;
    $seqMax = 0;
    $seqCount = 0;
    $grand = null;
    $current = null; // รหัสแผนที่กำลังรับแถวย่อย
    foreach ($rows as $rn => $c) {
        $b = isset($c['B']) ? trim((string) $c['B']) : '';
        // แถว "รวมทั้งสิ้น" (คอลัมน์ C) = ยอดรวมของ Excel รวมแถวที่มียอดแต่ไม่มีรหัสแผนด้วย
        if (isset($c['C']) && trim((string) $c['C']) === 'รวมทั้งสิ้น') {
            $current = null;
            $grand = [
                'd' => round((float) ($c['D'] ?? 0), 2), 'l' => round((float) ($c['L'] ?? 0), 2), 'm' => round((float) ($c['M'] ?? 0), 2),
                'n' => round((float) ($c['N'] ?? 0), 2), 'o' => round((float) ($c['O'] ?? 0), 2), 'p' => round((float) ($c['P'] ?? 0), 2),
            ];
            continue;
        }
        if ($b === '' || !preg_match('/^0[56]-[A-Za-z]+-[A-Za-z0-9]+-\d+-(\d{4})$/', $b, $m)) {
            // แถวย่อย = ไม่มีรหัสแผน ไม่มีลำดับ และไม่มีงบของตัวเอง (มีงบเอง = อีกรายการที่ยังไม่มีรหัส)
            $isSub = $b === '' && !isset($c['A']) && !isset($c['D']) && !(isset($c['C']) && trim((string) $c['C']) === 'รวม');
            if ($isSub && $current !== null) {
                add_sub_row($plans[$current], $c);
                continue;
            }
            $current = null;
            // แถวหัวกลุ่ม เช่น "1. ภาควิชาจักษุวิทยา"
            if ($b === '' && isset($c['A']) && is_string($c['A']) && !is_numeric($c['A']) && preg_match('/^\d+\./u', trim($c['A']))) {
                $group = trim($c['A']);
            }
            continue;
        }
        if (intval($m[1]) !== intval($year)) {
            $current = null;
            continue;
        }
        $current = $b;
        $seq = isset($c['A']) && is_numeric($c['A']) ? intval($c['A']) : null;
        if ($seq) {
            $seqMax = max($seqMax, $seq);
            $seqCount++;
        }
        $plans[$b] = [
            'row' => $rn,
            'seq' => $seq,
            'group' => $group,
            'name' => isset($c['C']) ? trim((string) $c['C']) : null,
            'budget' => n_or_null($c['D'] ?? null),
            'fund' => fund_id($c['E'] ?? null),
            'expense_type' => isset($c['G']) ? trim((string) $c['G']) : null,
            'expense_type_adj' => isset($c['H']) ? trim((string) $c['H']) : null,
            'status' => isset($c['J']) ? trim((string) $c['J']) : null,
            'doc' => isset($c['K']) ? trim((string) $c['K']) : null,
            'approve' => n_or_null($c['L'] ?? null),
            'remain' => n_or_null($c['M'] ?? null),
            'remain_wip' => n_or_null($c['N'] ?? null),
            'remain_notstart' => n_or_null($c['O'] ?? null),
            'cancel' => n_or_null($c['P'] ?? null),
            'pr' => isset($c['Q']) ? trim((string) $c['Q']) : null,
            'team' => isset($c['R']) ? (is_numeric($c['R']) ? (string) intval($c['R']) : trim((string) $c['R'])) : null,
            'officer' => isset($c['S']) ? trim((string) $c['S']) : null,
            'cur_status' => isset($c['T']) ? trim((string) $c['T']) : null,
            'by_fund' => [],
            'sub_items' => [],
        ];
        // ยอดบนแถวแผนเองนับเป็นของแหล่งเงินของแผน
        foreach (['approve', 'remain', 'remain_wip', 'remain_notstart', 'cancel'] as $k) {
            if (abs(floatval($plans[$b][$k])) >= 0.005) {
                $plans[$b]['by_fund'][(int) $plans[$b]['fund']][$k] = $plans[$b][$k];
                if ($plans[$b]['pr']) {
                    $plans[$b]['by_fund'][(int) $plans[$b]['fund']]['pr'] = [$plans[$b]['pr']];
                }
            }
        }
    }
    if ($grand !== null) {
        // คอลัมน์ I (งบประมาณที่ได้รับจัดสรร) = ผลรวมงบรายแผน (ค่าแคชในไฟล์ปัดเป็น .60 แต่ Excel แสดง .64)
        $sb = 0.0;
        foreach ($plans as $pp) {
            $sb += floatval($pp['budget'] ?? 0);
        }
        $grand['i'] = round($sb, 2);
    }
    return ['plans' => $plans, 'seq_max' => $seqMax, 'seq_count' => $seqCount, 'grand' => $grand];
}

function open_saved($tmpFile, $tmpMeta) {
    if (!is_file($tmpFile)) {
        jout(['success' => false, 'msg' => 'ยังไม่ได้อัปโหลดไฟล์ กรุณาอัปโหลดไฟล์ .xlsx ก่อน']);
    }
    $zip = new ZipArchive();
    if ($zip->open($tmpFile) !== true) {
        jout(['success' => false, 'msg' => 'เปิดไฟล์ไม่ได้ (ต้องเป็นไฟล์ .xlsx)']);
    }
    $meta = is_file($tmpMeta) ? json_decode(file_get_contents($tmpMeta), true) : [];
    return [$zip, $meta ?: []];
}

function load_plan_sheet($zip, $sheetIdx, $year) {
    $sheets = x_sheets($zip);
    if (!isset($sheets[$sheetIdx])) {
        jout(['success' => false, 'msg' => 'ไม่พบชีตที่เลือก']);
    }
    $sst = x_strings($zip);
    $rows = x_rows($zip, $sheets[$sheetIdx]['path'], $sst);
    $res = parse_plans($rows, $year);
    $g = x_grand($zip, $sheets[$sheetIdx]['path'], $rows);
    if ($g !== null) {
        $res['grand'] = $g;
    }
    $res['sheet'] = $sheets[$sheetIdx];
    return $res;
}

function db_plans($db, $year) {
    $out = [];
    $stmt = $db->QueryParam(
        "SELECT plan_code, i_seq, c_name, f_budget, c_status, c_doc_ref, f_approve_amt, f_remain, c_pr_code,
                f_remain_wip, f_remain_notstart, f_cancel_amt
           FROM NMU_ERP.dbo.sp_plan_budget WHERE i_enabled = 1 AND i_year = ? AND (plan_code LIKE '05-%' OR plan_code LIKE '06-%')",
        array($year)
    );
    while ($stmt && ($r = $db->Fetch($stmt))) {
        $out[$r['plan_code']] = $r;
    }
    return $out;
}

function sum_of($plans, $k) {
    $t = 0.0;
    foreach ($plans as $p) {
        $t += floatval($p[$k] ?? 0);
    }
    return round($t, 2);
}

function same_num($a, $b) {
    return abs(floatval($a) - floatval($b)) < 0.005;
}

/* ---------------- modes ---------------- */
if ($mode === 'LOG') {
    $rows = [];
    $stmt = $db->QueryParam("SELECT TOP 10 * FROM NMU_ERP.dbo.sp_plan_budget_import_log ORDER BY sp_plan_budget_import_log_id DESC", array());
    while ($stmt && ($r = $db->Fetch($stmt))) {
        $r['d_import'] = $r['d_import'] instanceof DateTime ? $r['d_import']->format('d/m/Y H:i') : $r['d_import'];
        $rows[] = $r;
    }
    jout(['success' => true, 'data' => $rows]);
}

if ($mode === 'UPLOAD') {
    if (empty($_FILES['file']) || $_FILES['file']['error'] !== UPLOAD_ERR_OK) {
        jout(['success' => false, 'msg' => 'อัปโหลดไม่สำเร็จ (ไฟล์ใหญ่เกินที่เซิร์ฟเวอร์รับได้หรือไม่ได้เลือกไฟล์) รหัส ' . intval($_FILES['file']['error'] ?? -1)]);
    }
    $orig = (string) $_FILES['file']['name'];
    if (!preg_match('/\.xlsx$/i', $orig)) {
        jout(['success' => false, 'msg' => 'รองรับเฉพาะไฟล์ .xlsx']);
    }
    if (!move_uploaded_file($_FILES['file']['tmp_name'], $tmpFile)) {
        jout(['success' => false, 'msg' => 'บันทึกไฟล์ชั่วคราวไม่สำเร็จ']);
    }
    $zip = new ZipArchive();
    if ($zip->open($tmpFile) !== true) {
        jout(['success' => false, 'msg' => 'เปิดไฟล์ไม่ได้ (ไฟล์เสียหรือไม่ใช่ .xlsx)']);
    }
    $sheets = x_sheets($zip);
    // ยอดรวม (แถว "รวมทั้งสิ้น") ของชีตที่ไม่ซ่อนและชื่อมีคำว่า "คุม" ไว้ให้ผู้ใช้เทียบกับ Excel ว่าจะใช้ชีตไหน
    $candidates = [];
    $sstAll = null;
    foreach ($sheets as $s) {
        if ($s['hidden'] || mb_strpos($s['name'], 'คุม') === false) {
            continue;
        }
        if ($sstAll === null) {
            $sstAll = x_strings($zip);
        }
        $rowsC = x_rows($zip, $s['path'], $sstAll);
        $pr = parse_plans($rowsC, intval($_REQUEST['year'] ?? 2570));
        $gC = x_grand($zip, $s['path'], $rowsC);
        if ($gC !== null) {
            $pr['grand'] = $gC;
        }
        $candidates[] = ['index' => $s['index'], 'name' => $s['name'], 'n_plans' => count($pr['plans']), 'seq_max' => $pr['seq_max'], 'grand' => $pr['grand']];
    }
    $zip->close();
    // ชีตที่แนะนำ: ชีตทะเบียนคุมหลัก "ใช้ไฟล์นี้ในการคุมการใช้จ่ายงปม..." (ผู้ใช้ยืนยันว่าชีตนี้ถูกต้อง)
    // ไม่พบก็ใช้ชีตที่ชื่อมี "คุมการใช้จ่าย" ที่ไม่ซ่อน แล้วค่อยชีต "(สำหรับ EIS)"
    $def = 0;
    foreach ($sheets as $s) {
        if (!$s['hidden'] && mb_strpos($s['name'], 'ใช้ไฟล์นี้ในการคุม') === 0) {
            $def = $s['index'];
            break;
        }
    }
    if ($def === 0) {
        foreach ($sheets as $s) {
            if (!$s['hidden'] && mb_strpos($s['name'], 'คุมการใช้จ่าย') !== false) {
                $def = $s['index'];
                break;
            }
        }
    }
    file_put_contents($tmpMeta, json_encode(['name' => $orig, 'time' => date('Y-m-d H:i:s')], JSON_UNESCAPED_UNICODE));
    jout(['success' => true, 'file' => $orig, 'sheets' => $sheets, 'default' => $def, 'candidates' => $candidates]);
}

if ($mode === 'PREVIEW' || $mode === 'APPLY') {
    list($zip, $meta) = open_saved($tmpFile, $tmpMeta);
    $year = intval($_REQUEST['year'] ?? 2570);
    $sheetIdx = intval($_REQUEST['sheet'] ?? 0);
    $res = load_plan_sheet($zip, $sheetIdx, $year);
    $zip->close();
    $plans = $res['plans'];
    if (count($plans) === 0) {
        jout(['success' => false, 'msg' => 'ไม่พบแถวรหัสแผนปี ' . $year . ' ในชีตนี้ (เลือกชีตอื่น หรือตรวจปี)']);
    }
    $dbp = db_plans($db, $year);

    // เทียบกับฐานข้อมูล
    $newCodes = [];
    $chg = ['status' => 0, 'approve' => 0, 'remain' => 0, 'doc' => 0, 'pr' => 0, 'budget' => 0, 'name' => 0, 'seq' => 0];
    $samples = [];
    foreach ($plans as $code => $p) {
        if (!isset($dbp[$code])) {
            $newCodes[] = $code;
            continue;
        }
        $d = $dbp[$code];
        $diff = [];
        if (trim((string) $d['c_status']) !== (string) $p['status']) { $chg['status']++; $diff[] = ['สถานะ', $d['c_status'], $p['status']]; }
        if (!same_num($d['f_approve_amt'], $p['approve'])) { $chg['approve']++; $diff[] = ['จำนวนเงินขออนุมัติ', $d['f_approve_amt'], $p['approve']]; }
        if (!same_num($d['f_remain'], $p['remain'])) { $chg['remain']++; $diff[] = ['คงเหลือหลังขออนุมัติ', $d['f_remain'], $p['remain']]; }
        if (trim((string) $d['c_doc_ref']) !== (string) $p['doc']) { $chg['doc']++; $diff[] = ['เลขที่หนังสือ', $d['c_doc_ref'], $p['doc']]; }
        if (trim((string) $d['c_pr_code']) !== (string) $p['pr']) { $chg['pr']++; $diff[] = ['เลข PR', $d['c_pr_code'], $p['pr']]; }
        if (!same_num($d['f_budget'], $p['budget'])) { $chg['budget']++; $diff[] = ['งบประมาณ', $d['f_budget'], $p['budget']]; }
        if (intval($d['i_seq']) !== intval($p['seq'])) { $chg['seq']++; }
        if ($diff && count($samples) < 25) {
            $samples[] = ['plan_code' => $code, 'diff' => $diff];
        }
    }
    $onlyDb = [];
    foreach ($dbp as $code => $d) {
        if (!isset($plans[$code]) && preg_match('/-' . $year . '$/', $code) && strpos($code, '06-') === 0) {
            $onlyDb[] = $code;
        }
    }
    $st = [];
    foreach ($plans as $p) {
        $k = $p['status'] === null || $p['status'] === '' ? '(ว่าง)' : $p['status'];
        $st[$k] = ($st[$k] ?? 0) + 1;
    }
    $dbPlan06 = array_filter($dbp, function ($d) use ($year) { return strpos($d['plan_code'], '06-') === 0 && preg_match('/-' . $year . '$/', $d['plan_code']); });
    $summary = [
        'file' => $meta['name'] ?? '',
        'sheet' => $res['sheet']['name'],
        'year' => $year,
        'n_plans' => count($plans),
        'grand' => $res['grand'],
        'seq_max' => $res['seq_max'],
        'seq_count' => $res['seq_count'],
        'status' => $st,
        'file_totals' => [
            'budget' => sum_of($plans, 'budget'), 'approve' => sum_of($plans, 'approve'), 'remain' => sum_of($plans, 'remain'),
            'remain_wip' => sum_of($plans, 'remain_wip'), 'remain_notstart' => sum_of($plans, 'remain_notstart'), 'cancel' => sum_of($plans, 'cancel'),
        ],
        'db_totals' => [
            'n_plans' => count($dbPlan06),
            'budget' => sum_of($dbPlan06, 'f_budget'), 'approve' => sum_of($dbPlan06, 'f_approve_amt'), 'remain' => sum_of($dbPlan06, 'f_remain'),
        ],
        'n_new' => count($newCodes),
        'new_codes' => array_slice($newCodes, 0, 30),
        'n_only_db' => count($onlyDb),
        'only_db' => array_slice($onlyDb, 0, 30),
        'changes' => $chg,
        'samples' => $samples,
    ];
    if ($mode === 'PREVIEW') {
        jout(['success' => true, 'summary' => $summary]);
    }

    /* ---- APPLY ---- */
    if (empty($_REQUEST['confirm'])) {
        jout(['success' => false, 'msg' => 'ต้องกดยืนยันการนำเข้า']);
    }
    $bak = 'bak_plan_budget_import_' . date('Ymd_His');
    $db->Query("SELECT * INTO NMU_ERP.dbo.[{$bak}] FROM NMU_ERP.dbo.sp_plan_budget WHERE i_year = " . intval($year));
    $db->BeginTran();
    $nUpd = 0;
    $nIns = 0;
    $ok = true;
    foreach ($plans as $code => $p) {
        $stmt = $db->QueryParam(
            "SET NOCOUNT ON; UPDATE NMU_ERP.dbo.sp_plan_budget
                SET i_seq = ?, c_name = ISNULL(?, c_name), f_budget = ISNULL(?, f_budget),
                    c_status = ?, c_doc_ref = ?, f_approve_amt = ?, f_remain = ?,
                    f_remain_wip = ?, f_remain_notstart = ?, f_cancel_amt = ?, c_pr_code = ?,
                    c_team = ?, c_officer = ?, c_cur_status = ?, d_import = GETDATE(), i_enabled = 1,
                    dc_expense_budget_type_id = ISNULL(?, dc_expense_budget_type_id),
                    c_expense_type = ISNULL(?, c_expense_type),
                    c_expense_type_adj = CASE WHEN ? IS NULL THEN c_expense_type_adj ELSE ? END,
                    c_fund_split = ?, c_sub_items = ?
              WHERE plan_code = ? AND i_year = ?;
             SELECT @@ROWCOUNT AS n;",
            array($p['seq'], $p['name'], $p['budget'], $p['status'], $p['doc'], $p['approve'], $p['remain'],
                $p['remain_wip'], $p['remain_notstart'], $p['cancel'], $p['pr'], $p['team'], $p['officer'], $p['cur_status'],
                $p['fund'], $p['expense_type'], $p['expense_type'], $p['expense_type_adj'], fund_split_json($p), sub_items_json($p),
                $code, $year)
        );
        $n = 0;
        if ($stmt) {
            $r = $db->Fetch($stmt);
            $n = intval($r["n"] ?? 0);
        }
        if ($n > 0) {
            $nUpd++;
            continue;
        }
        // ไม่มีในฐานข้อมูล -> เพิ่มใหม่
        $ins = $db->QueryParam(
            "INSERT INTO NMU_ERP.dbo.sp_plan_budget
                (plan_code, i_year, c_group_name, c_name, f_budget, dc_expense_budget_type_id, c_expense_type, c_expense_type_adj,
                 c_status, c_doc_ref, f_approve_amt, f_remain, c_pr_code, i_enabled, d_create,
                 i_seq, f_remain_wip, f_remain_notstart, f_cancel_amt, c_team, c_officer, c_cur_status, d_import, c_fund_split, c_sub_items)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 1, GETDATE(), ?, ?, ?, ?, ?, ?, ?, GETDATE(), ?, ?)",
            array($code, $year, $p['group'], $p['name'], $p['budget'], $p['fund'], $p['expense_type'], $p['expense_type_adj'],
                $p['status'], $p['doc'], $p['approve'], $p['remain'], $p['pr'],
                $p['seq'], $p['remain_wip'], $p['remain_notstart'], $p['cancel'], $p['team'], $p['officer'], $p['cur_status'], fund_split_json($p), sub_items_json($p))
        );
        if ($ins) {
            $nIns++;
        } else {
            $ok = false;
            break;
        }
    }
    if (!$ok) {
        $db->RollBackTran();
        jout(['success' => false, 'msg' => 'นำเข้าไม่สำเร็จ (ยกเลิกการเปลี่ยนแปลงทั้งหมดแล้ว) สำรองก่อนแก้: ' . $bak]);
    }
    $db->QueryParam(
        "INSERT INTO NMU_ERP.dbo.sp_plan_budget_import_log (i_year, c_file_name, c_sheet_name, n_rows, n_seq_max, n_updated, n_inserted, f_budget_total, f_approve_total, dc_user_id, c_remark,
                f_total_d, f_total_l, f_total_m, f_total_n, f_total_o, f_total_p, f_total_i)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)",
        array($year, $meta['name'] ?? '', $res['sheet']['name'], count($plans), $res['seq_max'], $nUpd, $nIns,
            $summary['file_totals']['budget'], $summary['file_totals']['approve'], $uid, 'สำรอง: ' . $bak,
            $res['grand']['d'] ?? null, $res['grand']['l'] ?? null, $res['grand']['m'] ?? null, $res['grand']['n'] ?? null, $res['grand']['o'] ?? null, $res['grand']['p'] ?? null, $res['grand']['i'] ?? null)
    );
    $db->CommitTran();
    jout(['success' => true, 'msg' => 'นำเข้าเรียบร้อย', 'updated' => $nUpd, 'inserted' => $nIns, 'backup' => $bak, 'summary' => $summary]);
}

jout(['success' => false, 'msg' => 'unknown mode']);
