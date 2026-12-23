const assert = require('node:assert/strict');
const fs = require('node:fs');
const vm = require('node:vm');
const source = fs.readFileSync(`public/${process.argv[2] === 'procure' ? 'procure' : 'supplies'}/sp/tor/project.js`, 'utf8');
const requests = [];
let text = '';
const box = {};
const fields = {
  txt_project_remainID: box,
  po_expense_hdr_idID: {getValue: () => 12},
  i_yyyy_projectID: {getValue: () => 2027},
  dc_expense_budget_type_id1TxtID: {getValue: () => 1},
  i_pr_type2ID: {getValue: () => ({inputValue: 1})}
};
const Ext = {
  getCmp: id => fields[id], session: {IPAPIBG: '/budget'},
  selectRow: {get: () => 10}, decode: JSON.parse,
  setProjectRemainText: value => {text = value;},
  Ajax: {request: request => requests.push(request)}
};
const start = source.indexOf('Ext.resetProjectRemain = function');
const end = source.indexOf(process.argv[2] === 'procure' ? 'Ext.updateProjectOverlap = function' : 'Ext.setBookingBudgetTypeFromPlan = function', start);
vm.runInNewContext(source.slice(start, end), {Ext});
Ext.resetProjectRemain();
assert.equal(requests.length, 0);
Ext.showProjectRemain();
assert.equal(requests.length, 1);
Ext.resetProjectRemain();
requests[0].success({responseText: JSON.stringify({data: [{f_total_plan: 999}]})});
assert.equal(text, '', 'Ignore results after the conditions change');
Ext.showProjectRemain();
requests[1].success({responseText: JSON.stringify({data: [{f_total_plan: 0}]})});
assert.match(text, /0\.00/);
assert.equal((source.match(/Ext\.showProjectRemain\(\)/g) || []).length, 1,
  'Only the button requests the balance');
assert.match(source, /handler: function \(\) \{ Ext\.showProjectRemain\(\); \}/);
console.log('PASS: balances load on demand and stale responses are ignored');
