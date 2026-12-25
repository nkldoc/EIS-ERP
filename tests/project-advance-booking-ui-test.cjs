const assert = require('node:assert/strict');
const fs = require('node:fs');
const vm = require('node:vm');
const source = fs.readFileSync('public/procure/sp/tor/project.js', 'utf8');
const start = source.indexOf('renderer: function', source.indexOf('id: "hdrProjectBooking"'));
const end = source.indexOf('\n                    },', start);
const config = vm.runInNewContext('({' + source.slice(start, end) + '})');
const render = data => config.renderer(null, null, {get: key => data[key]});
assert.equal(render({no: 9999, i_project_advance_pay: true}), '');
const advanceText = render({no: 1, i_project_advance_pay: true, i_booking_bg: 1});
assert(!advanceText.includes('<button'));
assert(render({no: 1, i_project_advance_pay: false, i_booking_bg: 1}).includes('<button'));
assert(!render({no: 1, i_project_advance_pay: false, i_booking_bg: 1, bg_reserve_money1_id: 12}).includes('<button'));
const marker = 'getIndexById("hdrProjectBooking")) {';
const guardStart = source.indexOf(marker) + marker.length;
const guardEnd = source.indexOf('Ext.selectRow.set', guardStart);
for (const advance of [true, false]) {
  const blocked = vm.runInNewContext('(function () {' + source.slice(guardStart, guardEnd) + 'return false;})()', {
    record: {get: () => advance}
  });
  assert.equal(blocked, advance ? undefined : false);
}
const sql = fs.readFileSync('public/procure/sp/tor/api/List_Project.php', 'utf8');
assert(sql.includes('AND NOT EXISTS (SELECT 1 FROM dbo.sp_tor_hdr_period p'));
assert(sql.includes('p.i_enabled=1 AND ISNULL(p.i_project_advance_pay,0)<>1'));
console.log('PASS: advance-only contracts skip booking; ordinary, mixed and empty contracts retain booking');
