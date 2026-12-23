const assert = require('node:assert/strict');
const fs = require('node:fs');
const vm = require('node:vm');
const source = fs.readFileSync(`public/${process.argv[2] === 'procure' ? 'procure' : 'supplies'}/sp/tor/project.js`, 'utf8');
const start = source.indexOf('Ext.loadProjectExpenseYear = function');
const end = source.indexOf('function win_project(', start);
let year = 2570, value = '12', disabled = false, rows = [], alerts = 0;
const requests = [];
const store = {removeAll() { rows = []; }, loadData(data) { rows = data.data; },
  findExact(key, val) { return rows.findIndex(row => row[key] === val); }};
const expense = {getValue: () => value, clearValue() { value = ''; },
  setValue(val) { value = val; }, getStore: () => store,
  disable() { disabled = true; }, enable() { disabled = false; }};
const Ext = {getCmp: id => id === 'project_expense_yearID' ? {getValue: () => year} : expense,
  Ajax: {request: request => requests.push(request)}, decode: JSON.parse, isArray: Array.isArray,
  resetProjectRemain() {},
  Msg: {alert() { alerts++; }}};
vm.runInNewContext(source.slice(start, end), {Ext});
Ext.loadProjectExpenseYear();
assert.equal(requests[0].params.i_year, 2027);
assert.equal(requests[0].params.selected_id, '12');
assert.equal(disabled, true);
Ext.loadProjectExpenseYear('12');
assert.equal(requests.length,1,'Combine duplicate requests while the year is loading');
requests[0].callback({}, true, {responseText: JSON.stringify({data: [{id: '12', c_name: 'Book 2027'}]})});
assert.equal(value, '12');
assert.equal(disabled, false);
Ext.loadProjectExpenseYear();
assert.equal(requests.length,1,'Reuse the loaded year within this form');
year = 2026;
Ext.loadProjectExpenseYear();
assert.equal(requests[1].params.i_year, 2026);
year = 2027;
Ext.loadProjectExpenseYear();
requests[1].callback({}, true, {responseText: JSON.stringify({data: [{id: '99'}]})});
assert.equal(rows.length, 0, 'Ignore stale year response');
requests[2].callback({}, false, {responseText: ''});
assert.equal(alerts, 1);
assert.equal(disabled, false, 'Allow retrying the dropdown after failure');
value='';
Ext.loadProjectExpenseYear('77');
assert.equal(requests[3].params.selected_id,'77','Retain the saved expense even if the empty combo lost its value');
requests[3].callback({},true,{responseText:JSON.stringify({data:[{id:'77',c_name:'Saved expense'}]})});
assert.equal(value,'77');
expense.projectExpenseLoadedYear = null;
Ext.loadProjectExpenseYear('77', true);
assert.equal(requests[4].params.selected_only, '1', 'Opening Edit/View requests only the saved expense');
requests[4].callback({}, true, {responseText: JSON.stringify({data: [{id: '77', c_name: 'Saved expense'}]})});
Ext.loadProjectExpenseYear('77', true);
assert.equal(requests.length, 5, 'Reuse the saved expense');
Ext.loadProjectExpenseYear();
assert.equal(requests[5].params.selected_only, '0', 'Opening options loads the complete list after the saved expense');
requests[5].callback({}, true, {responseText: JSON.stringify({data: [{id: '77'}, {id: '88'}]})});
assert.equal(value, '77', 'Keep the saved selection when loading options');
year = 2028;
value = '';
Ext.loadProjectExpenseYear('', true);
assert.equal(requests.length, 6, 'ADD without a selection waits until options are requested');
year = 2570;
Ext.initProjectExpense({get: key => ({po_expense_id: '77', c_expense_name: 'Saved project name'})[key]});
assert.equal(requests.length, 6, 'EDIT/SHOW displays the existing expense without an API request');
assert.equal(value, '77');
assert.equal(rows[0].c_name, 'Saved project name');
assert.equal(expense.projectExpenseLoadedOnly, true, 'Options still load on demand');
console.log('Project expense year checks passed');
