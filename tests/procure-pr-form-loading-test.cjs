const fs = require('fs');
const vm = require('vm');
const assert = require('assert');
const source = fs.readFileSync('public/procure/sp/tor/regTorNew.js', 'utf8');
const start = source.indexOf('  var prFormLoading = false;');
const end = source.indexOf('    var statusx = status;', start);
assert(start >= 0 && end > start);
const pending = [];
const messages = [];
let opened = 0;
const store = () => ({ load: options => pending.push(options.callback) });
const Ext = {
  dc_cost: store(), torType: store(), torItems: store(), dc_expense_budget_type: store(), po_expense: store(), po_expense_expire: store(),
  selectRow: {}, isEmpty: value => value == null,
  each: (items, fn) => items.forEach(fn),
  Msg: {wait: () => messages.push('wait'), hide: () => messages.push('hide'), alert: () => messages.push('alert')},
};
const context = {Ext, openForm: () => opened++};
vm.runInNewContext(source.slice(start, end) + '    openForm();\n  };', context);
Ext.loadStore('edit');
assert.strictEqual(pending.length, 6);
Ext.loadStore('edit');
assert.strictEqual(pending.length, 6);
pending.splice(0, 5).forEach(callback => callback([], {}, true));
assert.strictEqual(opened, 0);
pending.shift()([], {}, true);
assert.strictEqual(opened, 1);
Ext.loadStore('edit');
pending.splice(0).forEach((callback, i) => callback([], {}, i !== 2));
assert.strictEqual(opened, 1);
assert.strictEqual(messages[messages.length - 1], 'alert');
Ext.loadStore('edit');
Ext.selectRow = {};
pending.splice(0).forEach(callback => callback([], {}, true));
assert.strictEqual(opened, 1);
console.log('PASS: PR form waits for all lookups, handles failures and ignores changed selection');
