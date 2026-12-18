/**
 * ซิงก์สถานะ "สถานะการดำเนินงาน" ของแผน 06 จากระบบ EIS ลงชีต Google (ใช้คู่กับ sync_plan05_status.php --config=...plan06...)
 * กติกาเดียวกับแผน 05 (Plan05SheetSync.gs) ต่างที่โครงชีต: หัวคอลัมน์ "รหัสหน่วยงาน" (รหัสแผน เช่น 06-OPH-000-001-2570)
 * กับ "สถานะการดำเนินงาน" อยู่คนละแถวหัว จึงหาแต่ละหัวแยกกัน แล้วเริ่มอ่านข้อมูลต่อจากแถวหัวล่างสุด
 *
 * ติดตั้ง: เปิดชีต > ส่วนขยาย > Apps Script > วางโค้ดนี้ > Project Settings > Script properties
 *   เพิ่ม SYNC_SECRET = รหัสลับ (ตั้งเอง ยาวอย่างน้อย 16 ตัว) แล้ว Deploy > New deployment > Web app
 *   Execute as: Me / Who has access: Anyone แล้วนำ URL ที่ลงท้าย /exec ไปใส่ฝั่ง EIS
 *
 * ความปลอดภัย: ทุกคำขอต้องมี secret ตรงกับ SYNC_SECRET ไม่งั้นปฏิเสธ
 * ฝั่ง EIS ส่งเฉพาะรหัสแผนกับสถานะ และการเขียนจะสำเร็จเมื่อค่าปัจจุบันในชีตตรงกับที่ฝั่ง EIS อ่านไว้เท่านั้น
 * (กันทับสิ่งที่คนเพิ่งแก้ในชีต)
 */
var SHEET_GID = 0;                          // แท็บ "ชีต1" (gid=0) ถ้าแท็บอื่นให้แก้เลขนี้
var PLAN_PREFIX = '06-';
var HEADER_CODE = 'รหัสหน่วยงาน';
var HEADER_STATUS = 'สถานะการดำเนินงาน';
var MAX_HEADER_SCAN = 10;

function targetSheet_() {
  var sheets = SpreadsheetApp.getActiveSpreadsheet().getSheets();
  for (var i = 0; i < sheets.length; i++) {
    if (sheets[i].getSheetId() === SHEET_GID) return sheets[i];
  }
  throw new Error('ไม่พบแท็บ gid=' + SHEET_GID);
}

// หาหัวคอลัมน์แต่ละอันแยกกัน (ไม่ต้องอยู่แถวเดียวกัน) แล้วเริ่มอ่านข้อมูลต่อจากแถวหัวที่อยู่ล่างสุด
function layout_(sh) {
  var scan = Math.min(MAX_HEADER_SCAN, sh.getLastRow());
  var width = sh.getLastColumn();
  var vals = sh.getRange(1, 1, scan, width).getValues();
  var codeCol = -1, codeRow = -1, statusCol = -1, statusRow = -1;
  for (var r = 0; r < vals.length; r++) {
    for (var c = 0; c < vals[r].length; c++) {
      var h = String(vals[r][c]).replace(/\s+/g, ' ').trim();
      if (codeCol < 0 && h === HEADER_CODE) { codeCol = c + 1; codeRow = r + 1; }
      if (statusCol < 0 && h === HEADER_STATUS) { statusCol = c + 1; statusRow = r + 1; }
    }
  }
  if (codeCol < 0 || statusCol < 0) throw new Error('ไม่พบหัวคอลัมน์ ' + HEADER_CODE + ' / ' + HEADER_STATUS);
  return { headerRow: Math.max(codeRow, statusRow), codeCol: codeCol, statusCol: statusCol };
}

function json_(obj) {
  return ContentService.createTextOutput(JSON.stringify(obj)).setMimeType(ContentService.MimeType.JSON);
}

function authorized_(secret) {
  var expected = PropertiesService.getScriptProperties().getProperty('SYNC_SECRET');
  return !!expected && expected.length >= 16 && secret === expected;
}

function readRows_(sh, lay) {
  var last = sh.getLastRow();
  if (last <= lay.headerRow) return [];
  var n = last - lay.headerRow;
  var codes = sh.getRange(lay.headerRow + 1, lay.codeCol, n, 1).getValues();
  var stats = sh.getRange(lay.headerRow + 1, lay.statusCol, n, 1).getValues();
  var out = [];
  for (var i = 0; i < n; i++) {
    var code = String(codes[i][0]).trim();
    if (code.indexOf(PLAN_PREFIX) === 0) out.push({ row: lay.headerRow + 1 + i, plan_code: code, status: String(stats[i][0]).trim() });
  }
  return out;
}

// ทุกคำขอเป็น POST (secret ไม่อยู่ใน URL): {secret, action: 'read'|'write', updates:[{plan_code, expect, value}]}
function doPost(e) {
  try {
    var body = JSON.parse((e.postData && e.postData.contents) || '{}');
    if (!authorized_(body.secret)) return json_({ ok: false, error: 'unauthorized' });
    var sh = targetSheet_();
    var lay = layout_(sh);
    if (body.action === 'read') return json_({ ok: true, rows: readRows_(sh, lay) });
    if (body.action !== 'write') return json_({ ok: false, error: 'bad action' });

    var lock = LockService.getScriptLock();
    lock.waitLock(20000);
    try {
      var rows = readRows_(sh, lay);
      var byCode = {};
      rows.forEach(function (r) { byCode[r.plan_code] = r; });
      var results = [];
      (body.updates || []).forEach(function (u) {
        var r = byCode[u.plan_code];
        if (!r) { results.push({ plan_code: u.plan_code, result: 'not_found' }); return; }
        var cell = sh.getRange(r.row, lay.statusCol);
        var cur = String(cell.getValue()).trim();
        if (cur !== String(u.expect).trim()) { results.push({ plan_code: u.plan_code, result: 'changed', current: cur }); return; }
        cell.setValue(String(u.value));
        results.push({ plan_code: u.plan_code, result: 'updated', from: cur, to: String(u.value) });
      });
      SpreadsheetApp.flush();
      return json_({ ok: true, results: results });
    } finally {
      lock.releaseLock();
    }
  } catch (err) {
    return json_({ ok: false, error: String(err) });
  }
}
