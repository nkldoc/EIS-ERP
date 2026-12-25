const assert = require('node:assert/strict');
const fs = require('node:fs');
const vm = require('node:vm');
const source = fs.readFileSync(`public/${process.argv[2] === 'procure' ? 'procure' : 'supplies'}/sp/tor/project.js`, 'utf8');
assert.ok(source.includes('Ext.loadStore("edit", true, true)'));
assert.ok(source.includes('Ext.loadStore = function (status, show, fullScreen)'));
assert.ok(source.includes('contractWindow.show();'));
assert.ok(source.includes('if (fullScreen) contractWindow.maximize();'));
assert.match(source, /fieldLabel: "ค่าใช้จ่าย\/ชื่อโครงการ \(ใช้ชื่อเดิมได้แล้ว\)",\s*items:\s*\[\s*new Ext\.form\.ComboBox\([\s\S]{0,1200}?width: 750/);
assert.match(source, /fieldLabel: "รายจ่าย",\s*name: "c_expense_name",\s*anchor: "95%"/);
assert.ok(source.includes('text: "ตรวจสอบเงินคงเหลือ"'));
assert.ok(source.includes('id: "txt_project_remainID"'));
const periodTabStart = source.indexOf('function win_hdr_period(');
const periodTabEnd = source.indexOf('function win_dtl_period(', periodTabStart);
assert.ok(periodTabStart >= 0 && periodTabEnd > periodTabStart);
const periodTabSource = source.slice(periodTabStart, periodTabEnd);
assert.ok(periodTabSource.includes('var contractTabs = Ext.getCmp("winChequeID");'));
assert.match(periodTabSource, /new Ext\.Panel\(\{\s*id: "win-frm-dtlID",\s*title: "รายละเอียดงวด PO ย่อย "\s*\+\s*rec\.get\("c_code"\),\s*closable: true/);
assert.ok(periodTabSource.includes('contractTabs.add(periodTab)'));
assert.ok(periodTabSource.includes('periodTab.setTitle("รายละเอียดงวด PO ย่อย " + rec.get("c_code"))'));
assert.ok(periodTabSource.includes('contractTabs.setActiveTab(periodTab)'));
assert.ok(periodTabSource.includes('contractTabs.doLayout()'));
assert.ok(periodTabSource.includes('win_dtl_period(record, "ADD"'));
assert.ok(periodTabSource.includes('var selectedPeriodRecord = Ext.selectRow_PeridHdr;'));
assert.ok(!periodTabSource.includes('var rec = Ext.selectRow_PeridHdr;'));
assert.ok(periodTabSource.indexOf('contractTabs.add(periodTab)') < periodTabSource.indexOf('Ext.storeUnitType.load({'));
assert.ok(periodTabSource.includes('if (!success)'));
assert.ok(periodTabSource.includes('loadRecord(selectedPeriodRecord)'));
assert.ok(periodTabSource.includes('columnIndex === grid.getColumnModel().getIndexById("i_peridReceivingDepartment")'));
assert.ok(periodTabSource.includes('id: "i_peridReceivingDepartment"'));
assert.ok(periodTabSource.includes("title='แสดงรายละเอียดงวดงาน'"));
assert.ok(periodTabSource.includes('periodForm.body.dom.scrollTop = 0'));
assert.equal((periodTabSource.match(/scrollPeriodFormToTop\(\);/g) || []).length, 2);
assert.match(periodTabSource, /iconCls: "icon-cancel",\s*text: "ย้อนกลับไปสัญญาย่อย"/);
const detailFormStart = source.indexOf('function win_dtl_period(');
const detailWindowStart = source.indexOf('var win = new Ext.Window({', detailFormStart);
const detailWindowId = source.indexOf('id: "win-frm-perid-bal-dtl2ID"', detailWindowStart);
assert.ok(detailFormStart >= 0 && detailWindowStart > detailFormStart && detailWindowId > detailWindowStart);
assert.match(source.slice(detailWindowStart, detailWindowId + 250), /id: "win-frm-perid-bal-dtl2ID"[\s\S]{0,400}?modal: true/);
const bookingHeader = source.indexOf('header: "งบประมาณ/ใบกันเหลื่อม"');
const gridColumnsStart = source.lastIndexOf('columns: [', bookingHeader);
const gridColumnsEnd = source.indexOf('viewConfig:', bookingHeader);
assert.ok(bookingHeader > gridColumnsStart && gridColumnsEnd > bookingHeader);
const projectColumns = source.slice(gridColumnsStart, gridColumnsEnd);
for (const [label, width] of [
  ["รายละเอียด", 120],
  ["งบประมาณ/ใบกันเหลื่อม", 150],
  ["ผ่านรายการ", 70],
  ["PO ย่อย", 130],
  ["เลขใบกันในสัญญา", 130],
  ["เลขใบกันที่ใช้ตรวจรับ", 130],
  ["วันที่ส่งมอบ", 85],
  ["จำนวนเงิน", 90],
  ["แสดงรายการ", 35],
  ["แก้ไข", 35],
  ["ลบ", 35]
]) {
  const headerIndex = projectColumns.lastIndexOf(`header: "${label}"`);
  assert.ok(headerIndex >= 0, `missing project column: ${label}`);
  const nextHeaderIndex = projectColumns.indexOf('header:', headerIndex + 1);
  const column = projectColumns.slice(headerIndex, nextHeaderIndex < 0 ? undefined : nextHeaderIndex);
  assert.match(column, new RegExp(`width:\\s*${width}\\b`), `unexpected width for project column: ${label}`);
}
const tooltipStart = source.indexOf('Ext.setProjectExpenseTitle = function');
const tooltipEnd = source.indexOf('Ext.loadProjectExpenseYear = function', tooltipStart);
assert.ok(tooltipStart >= 0 && tooltipEnd > tooltipStart);
const tooltipContext = {Ext: {}};
vm.runInNewContext(source.slice(tooltipStart, tooltipEnd), tooltipContext);
const tooltipInput = {dom: {}};
tooltipContext.Ext.setProjectExpenseTitle({
  el: {dom: tooltipInput},
  getStore: () => ({getById: id => id === '322' ? {get: () => 'รหัสเต็ม : ชื่อโครงการฉบับเต็ม'} : null}),
  getValue: () => 322,
  getRawValue: () => 'ชื่อโครงการ…'
});
assert.equal(tooltipInput.title, 'รหัสเต็ม : ชื่อโครงการฉบับเต็ม');
const start = source.indexOf('function win_project(');
const end = source.indexOf('function i_alertID_Change()', start);
const makeRecord = fundId => ({
  get: key => ({
    c_overlap: '69-102-03-1-1837',
    dc_expense_budget_type_id: fundId,
    po_expense_id: 322,
    c_expense_name: 'รหัสหลัก : โครงการหลัก'
  }[key])
});
const parentRecord = makeRecord(49);
for (const [mode, rec] of [
  ['ADD', {}], ['ADD', undefined], ['ADD', null],
  ['EDIT', makeRecord(61)],
  ['SHOW', makeRecord(73)]
]) {
  const calls = [];
  const form = {loadRecord(record) {assert.equal(record, rec); calls.push('record');}};
  const budgetType = {setValue(value) {calls.push(`fund:${value}`);}};
  const context = {
    formAdd: function (event) {assert.equal(event, mode);},
    Ext: {
      getCmp: id => id === 'frm-contract-project' ? {getForm: () => form} :
        id === 'dc_expense_budget_type_id1TxtID' ? budgetType : {getWidth: () => 1000, getHeight: () => 800},
      selectRow: parentRecord,
      Window: function (config) {this.show = () => config.listeners.afterrender();},
      loadProjectOverlap(code) {assert.equal(code, mode === 'ADD' ? '' : rec.get('c_overlap')); calls.push('overlap');},
      loadProjectExpenseYear() {calls.push('year');},
      initProjectExpense(expenseRecord) {
        assert.equal(expenseRecord, mode === 'ADD' ? parentRecord : rec);
        calls.push('year');
      },
      loadProjectParentNoneFix() {calls.push('parent');},
      showProjectRemain() {calls.push('remain');},
      defer(callback) {callback();}
    }
  };
  vm.runInNewContext(source.slice(start, end), context);
  context.win_project(rec, mode);
  const expectedFund = mode === 'ADD' ? 'fund:49' : `fund:${rec.get('dc_expense_budget_type_id')}`;
  assert.deepEqual(calls, [...(mode === 'ADD' ? [] : ['record']), expectedFund, 'overlap', 'year', ...(process.argv[2] === 'procure' ? [] : ['parent'])]);
}
console.log('PASS: project ADD inherits the main expense; EDIT/SHOW retain saved values and controls');
