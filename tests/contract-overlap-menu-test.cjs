const assert = require('node:assert/strict');
const fs = require('node:fs');
const vm = require('node:vm');
for (const workspace of ['supplies', 'procure']) {
  const source = fs.readFileSync(`public/${workspace}/sp/tor/contract.js`, 'utf8');
  for (const [label, mode] of [['ยืนยันกันเหลื่อมที่ยังไม่ก่อหนี้', 1], ['ยืนยันกันเหลื่อมก่อหนี้แล้ว', 2]]) {
    const start = source.indexOf(`text: "${label}",`);
    assert(start >= 0);
    const end = source.indexOf('\n                                    },', start);
    const config = source.slice(start, end);
    for (const type of [1, '1', 4, '4', 0, 2, 3, null, undefined]) {
      let opened;
      const row = {data: {i_type_bg: type}};
      const item = vm.runInNewContext('({' + config + '})', {
        Ext: {selectRow: row}, win_request_edit_bg: (record, value) => {assert.equal(record, row); opened = value;}
      });
      assert.equal(item.hidden, ![1, 4].includes(Number(type)));
      if (!item.hidden) {item.handler(); assert.equal(opened, mode);}
    }
  }
}
console.log('PASS: confirmation menus remain available after carryover conversion in both workspaces');
