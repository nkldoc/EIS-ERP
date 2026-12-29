const assert = require('node:assert/strict');
const fs = require('node:fs');
const vm = require('node:vm');
const source = fs.readFileSync('public/supplies/sp/tor/regTor.js', 'utf8');
const helper = source.slice(source.indexOf('Ext.loadPrExpenseYear ='), source.indexOf('winADD ='));
let year = 2570, value = '29', disabled = false, rows = [], alerts = 0;
const requests = [];
const store = {
  loadData(result) { rows = result.data; },
  findExact(key, val) { return rows.findIndex(row => row[key] === val); },
};
const expense = {
  getValue: () => value, getStore: () => store,
  clearValue() { value = ''; }, setValue(v) { value = v; },
  disable() { disabled = true; }, enable() { disabled = false; },
};
const Ext = {
  getCmp: id => id === 'i_yearID' ? {getValue: () => year} : expense,
  Ajax: {request: r => requests.push(r)}, decode: JSON.parse, isArray: Array.isArray,
  Msg: {alert() { alerts++; }},
};
vm.runInNewContext(helper, {Ext});
const reply = (index, data, success = true) => requests[index].callback({}, success, {responseText: JSON.stringify(data)});
Ext.loadPrExpenseYear();
assert.equal(requests[0].params.type, 'project_expense_year');
assert.equal(requests[0].params.i_year, 2027);
assert.equal(requests[0].params.selected_id, '29');
assert(disabled);
reply(0, {data: [{id: '29', c_name: 'MRI 7 ปี (2566-2572)'}]});
assert.equal(rows[0].c_name, 'MRI 7 ปี (2566-2572)');
assert.equal(value, '29');
assert(!disabled);
year = 2026;
Ext.loadPrExpenseYear();
year = 2027;
Ext.loadPrExpenseYear();
reply(1, {data: [{id: '29', c_name: 'stale name'}]});
assert.equal(rows[0].c_name, 'MRI 7 ปี (2566-2572)');
assert(disabled, 'A stale response must not unlock a pending lookup');
reply(2, {data: [{id: '29', c_name: 'current name'}]});
assert.equal(value, '29');
Ext.loadPrExpenseYear();
requests[3].callback({}, false, {responseText: '<html>Error</html>'});
assert.equal(alerts, 1);
assert(!disabled);
assert.equal(value, '29', 'Lookup failure must retain the saved selection');
Ext.loadPrExpenseYear();
reply(4, {data: []});
assert.equal(value, '', 'Unavailable selections must not display an unrelated label');
assert.equal((source.match(/Ext\.loadPrExpenseYear\(\);/g) || []).length, 3,
  'Load names on add, edit and fiscal-year selection');
console.log('PASS: PR uses contract fiscal-year lookup, retains IDs, ignores stale replies and handles failures');
