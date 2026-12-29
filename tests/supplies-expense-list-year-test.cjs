const fs = require('node:fs');
const vm = require('node:vm');
const assert = require('node:assert/strict');
function Combo() {}
Combo.prototype.initComponent = function () { this.initialized = true; };
let alerts = 0;
const Ext = {form: {ComboBox: Combo}, override(cls, props) { Object.assign(cls.prototype, props); },
  Msg: {alert() { alerts++; }}, session: {bg_year: 2027}};
vm.runInNewContext(fs.readFileSync('public/supplies/js/expense-list-year.js', 'utf8'), {Ext, Date});
const api = Ext.SuppliesExpenseListYear;
assert.equal(api.normalize(2570), 2027);
assert.equal(api.normalize(2026), 2026);
assert.equal(api.normalize(1), null);
let year = 2570, value = '991', opens = 0, rows = [];
const requests = [];
const store = {baseParams: {type: 'po_expense'}, url: 'api/All_PoWorkingImpHdr.php', load(options) { requests.push(options); }};
const yearField = {name: 'i_year', getValue: () => year};
const listeners = {};
const combo = new Combo();
Object.assign(combo, {mode: 'local', store, ownerCt: {findBy(fn) { return [yearField].filter(fn); }},
  getValue: () => value, setValue(v) { value = v; this.label = rows.find(row => row.id === v)?.c_name; },
  on(name, callback) { listeners[name] = callback; },
  onTriggerClick() { const query = {}; listeners.beforequery(query); if (!query.cancel) opens++; }});
combo.initComponent();
assert(combo.initialized);
assert.equal(api.selectedYear(combo), 2027);
combo.onTriggerClick();
assert.equal(opens, 0, 'Wait for the correct annual labels before displaying the list');
assert.equal(requests[0].params.expense_name_year, 2027);
combo.onTriggerClick();
assert.equal(requests.length, 1, 'Combine repeated trigger clicks while loading');
rows = [{id: '991', c_name: 'MRI 7 ปี'}];
requests[0].callback(rows, {}, true);
assert.equal(opens, 1);
assert.equal(value, '991');
assert.equal(combo.label, 'MRI 7 ปี');
combo.onTriggerClick();
assert.equal(requests.length, 1, 'Reuse labels for the same fiscal year');
year = 2026;
combo.onTriggerClick();
assert.equal(requests[1].params.expense_name_year, 2026);
year = 2028;
requests[1].callback([], {}, true);
assert.equal(requests[2].params.expense_name_year, 2028, 'Changed year during load triggers the latest year');
requests[2].callback([], {}, false);
assert.equal(alerts, 1);
assert.equal(value, '991', 'A failed reload must not clear the saved ID');
assert.equal(store.expenseNameLoading, false);
const reboundStore = {baseParams: {type: 'po_expense_expire'}, url: store.url, load(options) { requests.push(options); }};
combo.store = reboundStore;
combo.onTriggerClick();
assert.equal(requests[3].params.expense_name_year, 2028, 'Use the currently bound store after switching active/expired lists');
requests[3].callback([], {}, true);
assert.equal(reboundStore.expenseNameYear, 2028);
combo.store = store;
combo.ownerCt = null;
assert.equal(api.selectedYear(combo), 2027, 'No form year uses system fiscal year');
store.baseParams.i_year = 2569;
assert.equal(api.selectedYear(combo), 2026, 'Explicit lookup filter year wins over system year');
for (const [type, mode, url] of [['project_expense_year', 'local', store.url], ['dc_cost', 'local', store.url], ['po_expense', 'remote', store.url], ['po_expense', 'local', 'custom.php']]) {
  const unrelated = new Combo();
  Object.assign(unrelated, {store: {baseParams: {type}, url}, mode, on() { throw new Error('Unrelated combo changed'); }});
  unrelated.initComponent();
}
console.log('PASS: legacy expense combos reload annual labels, retain selections, reuse years and recover from failures');
