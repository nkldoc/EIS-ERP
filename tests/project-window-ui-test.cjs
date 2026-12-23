const assert = require('node:assert/strict');
const fs = require('node:fs');
const vm = require('node:vm');
const source = fs.readFileSync(`public/${process.argv[2] === 'procure' ? 'procure' : 'supplies'}/sp/tor/project.js`, 'utf8');
const start = source.indexOf('function win_project(');
const end = source.indexOf('function i_alertID_Change()', start);
for (const [mode, rec] of [
  ['ADD', {}], ['ADD', undefined], ['ADD', null],
  ['EDIT', {get: () => '69-102-03-1-1837'}],
  ['SHOW', {get: () => '69-102-03-1-1837'}]
]) {
  const calls = [];
  const form = {loadRecord(record) {assert.equal(record, rec); calls.push('record');}};
  const context = {
    formAdd: function (event) {assert.equal(event, mode);},
    Ext: {
      getCmp: id => id === 'frm-contract-project' ? {getForm: () => form} : {getWidth: () => 1000, getHeight: () => 800},
      Window: function (config) {this.show = () => config.listeners.afterrender();},
      loadProjectOverlap(code) {assert.equal(code, mode === 'ADD' ? '' : rec.get('c_overlap')); calls.push('overlap');},
      loadProjectExpenseYear() {calls.push('year');},
      loadProjectParentNoneFix() {calls.push('parent');},
      showProjectRemain() {calls.push('remain');},
      defer(callback) {callback();}
    }
  };
  vm.runInNewContext(source.slice(start, end), context);
  context.win_project(rec, mode);
  assert.deepEqual(calls, [...(mode === 'ADD' ? [] : ['record']), 'overlap', 'year', ...(process.argv[2] === 'procure' ? [] : ['parent']), ...(process.argv[2] === 'procure' ? ['remain'] : [])]);
}
console.log('PASS: ADD with empty/missing record and EDIT/SHOW initialize all project fields');
