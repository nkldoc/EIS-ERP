const assert = require('node:assert/strict');
const fs = require('node:fs');
const vm = require('node:vm');
const source = fs.readFileSync(`public/${process.argv[2] === 'procure' ? 'procure' : 'supplies'}/sp/tor/project.js`, 'utf8');
const marker = 'getIndexById("hdrProjectEdit")) {';
const start = source.indexOf(marker) + marker.length;
const end = source.indexOf('} else if (columnIndex', start);
const handler = source.slice(start, end);
for (const admin of [true, false, undefined, '1']) {
  for (const status of [1, 2, 3]) {
    for (const overlap of [0, 1, 2, 3]) {
      let opened = 0, blocked = 0;
      const record = {get: key => ({i_contract_status: status, i_overlap: overlap}[key])};
      vm.runInNewContext(handler, {
        record,
        Ext: {projectIsAdmin: admin, MessageBox: {alert() { blocked++; }}},
        win_project(rec, mode) { assert.equal(rec, record); assert.equal(mode, 'EDIT'); opened++; }
      });
      const allowed = admin === true || (status <= 1 && overlap <= 1);
      assert.equal(opened, Number(allowed));
      assert.equal(blocked, Number(!allowed));
    }
  }
}
console.log('PASS: project edit access for admin, ordinary users, posted and reserved rows');
