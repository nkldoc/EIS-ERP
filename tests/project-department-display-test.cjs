const assert = require('node:assert/strict');
const fs = require('node:fs');
const vm = require('node:vm');
const source = fs.readFileSync('public/procure/sp/tor/project.js', 'utf8');
const receivingField = source.slice(
  source.lastIndexOf('new Ext.form.ComboBox({', source.indexOf('fieldLabel: "หน่วยงานที่รับของ"')),
  source.indexOf('\n              }),', source.indexOf('fieldLabel: "หน่วยงานที่รับของ"'))
);
assert.ok(receivingField.includes('store: Ext.dc_cost_receiving'));
assert.ok(receivingField.includes('id: "project_period_receiving_departmentID"'));
assert.ok(!receivingField.includes('id: "dc_cost2_idID"'));
assert.match(source, /loadRecord\(selectedPeriodRecord\);\s+Ext\.initProjectPeriodDepartment\(selectedPeriodRecord\);/);
assert.match(source, /Ext\.dc_cost_receiving = new Ext\.data\.JsonStore\(\{[\s\S]{0,250}?scope: "owner"/);
const field = source.indexOf('value: departmentRecord.get("dc_cost2_id")');
const start = source.lastIndexOf('new Ext.form.ComboBox({', field);
const end = source.indexOf('\n      }),', field) + '\n      })'.length;
const record = {get: key => ({dc_cost2_id: '94', dc_cost2_idTxt: '03110000 : Owner'}[key])};
let config, callback, value = '94', display;
let rows = [];
const store = {
  findExact: (key, id) => rows.findIndex(row => row[key] === id),
  add: row => rows.push(row),
  recordType: function (data) {Object.assign(this, data);},
  load: options => {callback = options.callback;}
};
vm.runInNewContext(source.slice(start, end), {
  departmentRecord: record,
  Ext: {
    data: {JsonStore: function (options) {
      assert.equal(options.url, '/procure/sp/api/All_PoWorkingImpHdr');
      assert.equal(options.baseParams.scope, 'owner');
      return store;
    }},
    form: {ComboBox: function (options) {config = options;}}
  }
});
const combo = {
  getStore: () => store, getValue: () => value,
  setValue(id) {display = (rows.find(row => row.id === id) || {}).c_name || id;}
};
config.listeners.afterrender.call(combo);
assert.equal(display, '03110000 : Owner');
rows = []; // Scoped response does not contain the saved department.
callback();
assert.equal(display, '03110000 : Owner');
assert.equal(value, '94');
rows = [{id: '95', c_name: 'New owner'}];
value = '95'; // Do not overwrite a selection made while the request was in flight.
callback();
assert.equal(display, 'New owner');
combo.isDestroyed = true;
callback();
assert.equal(config.hiddenName, 'dc_cost2_id');
console.log('PASS: saved department name survives scoped reload without replacing a new selection');
const receivingRecord = {get: key => ({dc_cost2_id: '78', receiving_department_name: '03000000 : Receiving unit'}[key])};
rows=[];value='';display='';
const receivingCombo = {
  getStore: () => store, getValue: () => value,
  setValue(id) {value=id;display=(rows.find(row=>row.id===String(id))||{}).c_name||id;}
};
const receivingExt = {dc_cost_receiving: store, getCmp: id => {
  assert.equal(id,'project_period_receiving_departmentID','Period lookups must not target the contract department combo');
  return receivingCombo;
}};
vm.runInNewContext(source.slice(source.indexOf('Ext.restoreProjectPeriodDepartment ='),source.indexOf('Ext.projectPeriodBudgetMessage =')), {Ext: receivingExt});
receivingExt.initProjectPeriodDepartment(receivingRecord);
assert.equal(value,'78');
assert.equal(display,'03000000 : Receiving unit');
rows=[]; // A later scoped response omits the saved receiving department.
receivingExt.restoreProjectPeriodDepartment(receivingCombo);
assert.equal(display,'03000000 : Receiving unit');
rows=[{id:'79',c_name:'04000000 : New unit'}];
receivingCombo.setValue('79');
receivingExt.restoreProjectPeriodDepartment(receivingCombo);
assert.equal(value,'79');
assert.equal(display,'04000000 : New unit');
receivingCombo.isDestroyed=true;
receivingExt.restoreProjectPeriodDepartment(receivingCombo);
assert.equal(value,'79');
console.log('PASS: receiving department shows code/name during initial load and reload without changing a new selection');
