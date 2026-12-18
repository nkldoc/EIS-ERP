// ทดสอบ scripts/plan05-sheet-sync/Plan06SheetSync.gs กับโครงชีตแผน 06 จริง:
// "สถานะการดำเนินงาน" อยู่แถวหัวบน (แถว 2) ส่วน "รหัสหน่วยงาน" อยู่แถวหัวล่าง (แถว 4) ข้อมูลเริ่มแถว 5
// รัน: node tests/plan06-sheet-sync-layout-test.cjs
const fs = require('fs');
const path = require('path');
const assert = require('assert');

const src = fs.readFileSync(path.join(__dirname, '..', 'scripts', 'plan05-sheet-sync', 'Plan06SheetSync.gs'), 'utf8');

function makeSheet(grid) {
  return {
    getLastRow: () => grid.length,
    getLastColumn: () => Math.max(...grid.map((r) => r.length)),
    getRange: (row, col, nr, nc) => ({
      getValues: () => {
        const out = [];
        for (let i = 0; i < (nr || 1); i++) {
          const r = [];
          for (let j = 0; j < (nc || 1); j++) r.push((grid[row - 1 + i] || [])[col - 1 + j] ?? '');
          out.push(r);
        }
        return out;
      },
    }),
  };
}

const ctx = {};
new Function('ctx', src + '\nctx.layout_ = layout_; ctx.readRows_ = readRows_;')(ctx);

const row = (obj) => { const r = Array(30).fill(''); Object.entries(obj).forEach(([k, v]) => { r[k] = v; }); return r; };
// คอลัมน์: A=0 ลำดับรวม, B=1 รหัสหน่วยงาน, J=9 สถานะการดำเนินงาน
const grid = [
  row({}),
  row({ 8: 'งบประมาณ', 9: 'สถานะการดำเนินงาน', 10: 'ขออนุมัติ' }),
  row({ 10: 'เลขที่หนังสือ (2)' }),
  row({ 0: 'ลำดับรวม', 1: 'รหัสหน่วยงาน', 2: 'รายการ', 3: 'งบประมาณ' }),
  row({ 0: '1. ภาควิชาจักษุวิทยา' }),
  row({ 0: 1, 1: '06-OPH-000-001-2570', 9: 'ได้รับเรื่องแล้ว' }),
  row({ 0: 2, 1: '06-OPH-000-002-2570', 9: 'ยังไม่ได้รับเรื่อง' }),
  row({ 2: 'รวม' }),
  row({ 0: '2. ภาควิชาพยาธิวิทยาคลินิก' }),
  row({ 0: 21, 1: '06-CLP-000-001-2570', 9: 'ได้รับเรื่องแล้ว' }),
  row({ 0: 99, 1: '05-ODE-000-001-2570', 9: 'ได้รับเรื่องแล้ว' }), // แผน 05 ต้องไม่ถูกอ่าน
];
const sh = makeSheet(grid);
const lay = ctx.layout_(sh);
assert.deepStrictEqual(lay, { headerRow: 4, codeCol: 2, statusCol: 10 }, 'layout');
const rows = ctx.readRows_(sh, lay);
assert.deepStrictEqual(rows.map((r) => r.plan_code), ['06-OPH-000-001-2570', '06-OPH-000-002-2570', '06-CLP-000-001-2570'], 'อ่านเฉพาะรหัส 06-');
assert.strictEqual(rows[1].status, 'ยังไม่ได้รับเรื่อง');
assert.strictEqual(rows[0].row, 6);

// ไม่มีหัวคอลัมน์ -> ต้อง error ไม่เขียนมั่ว
assert.throws(() => ctx.layout_(makeSheet([row({ 0: 'อะไรก็ไม่รู้' })])), /ไม่พบหัวคอลัมน์/);

console.log('plan06-sheet-sync-layout-test: ALL PASS');
