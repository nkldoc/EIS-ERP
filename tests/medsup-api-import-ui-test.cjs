// Offline: exercises API field mapping and the shared Excel/API row preparation.
const assert = require('node:assert/strict');
const fs = require('node:fs');
const vm = require('node:vm');
const XLSX = require('../public/procure/bi/lib/xlsx.full.min.js');
const source = fs.readFileSync('public/supplies/sp/tor/medSupContractImport.js', 'utf8');
const Ext = {};
const context = vm.createContext({Ext, XLSX});
vm.runInContext(source.slice(0, source.indexOf('Ext.fnImportCss =')), context);
const start = source.indexOf('    function prepareRows(');
const end = source.indexOf('    function chooseApiRequest()', start);
vm.runInContext(source.slice(start, end), context);
const core = require('../public/api-eis/procure/account/simulator-core.js');
const book = XLSX.read(fs.readFileSync('public/api-eis/procure/dataSample/eis_EIS70000941.xlsx'), {type: 'buffer'});
const payload = core.fromWorkbook(book, XLSX);
const raw = XLSX.utils.sheet_to_json(book.Sheets.EIS, {header: 1, defval: '', raw: true});
const rows = Ext.medSupApiImportRows(payload.data);
for (const col of Ext.MEDSUP_IMPORT_COLUMNS) {
    if (col.key === 'seq') continue;
    assert(Ext.MEDSUP_API_IMPORT_KEYS[col.key], 'Must map ' + col.key);
    const column = raw[0].findIndex(label => Ext.fnImportNormLabel(label) === Ext.fnImportNormLabel(col.label));
    assert(column >= 0, 'Fixture contains ' + col.key);
    let expected = Ext.fnImportCell(raw[1][column], col);
    if (col.date && /^\d{2}-\d{2}-\d{4}$/.test(expected)) expected = expected.split('-').reverse().join('-');
    assert.equal(rows[0][col.key], expected, col.key);
}
assert.equal(rows[0].responsible_email, payload.data[0].responsible_email);
const legacyItem = {...payload.data[0], responsible_email: '', c_user_full_name: ' Patcharee.Sam@NMU.AC.TH ', debt_acc: '', debt_acc_code: 'ACC-123'};
const legacyRows = Ext.medSupApiImportRows([legacyItem, {...legacyItem, chk_id: 1213}]);
assert.equal(legacyRows[0].responsible_email, 'patcharee.sam@nmu.ac.th');
assert.equal(legacyRows[0].debt_acc, 'ACC-123');
assert.equal(legacyRows[1].chk_id, '1213');
assert.equal(Ext.medSupApiImportRows([{...legacyItem, responsible_email: 'owner@example.org'}])[0].responsible_email, 'owner@example.org');
assert.equal(Ext.medSupApiImportRows([{...legacyItem, c_user_full_name: 'Display Name'}])[0].responsible_email, '');

const samples = [
    {...rows[0], contract_code: 'ABC/70(ค.1)', rc_detail: '', period_amt: '100'},
    {...rows[0], contract_code: 'ABC/70(ค.2)', rc_detail: '', period_amt: '200'},
    {...rows[0], contract_code: 'OTHER/70', period_amt: '50'}
];
context.samples = samples;
vm.runInContext('prepareRows(samples, true)', context);
assert.equal(samples[0].contract_code, 'ABC/70');
assert.equal(samples[1].contract_code, 'ABC/70');
assert.equal(samples[0].seq, samples[1].seq);
assert.notEqual(samples[0].seq, samples[2].seq);
assert.equal(samples[0].period_amt, 300);
assert.equal(samples[1].period_amt, '');
assert(samples[1].rc_detail.includes('ครั้งที่ 2'));
assert.throws(() => Ext.medSupApiImportRows([]));
assert.throws(() => Ext.medSupApiImportRows([{...payload.data[0], c_arrive_amt: {invalid: true}}]));
assert(source.includes('params: {mode: "PREVIEW", rows: Ext.encode(rows)}'));
// Exercise the actual popup callbacks: load persisted requests, choose one, then preview without saving.
const requests = [], controls = [], rendered = [], prompts = [];
let selectedActive = 1, selected = false;
function Control(config = {}) {
    Object.assign(this, config);
    controls.push(this);
    this.disable = () => {this.disabled = true;};
    this.enable = () => {this.disabled = false;};
    this.setDisabled = value => {this.disabled = value;};
    this.setText = value => {this.text = value;};
    this.getValue = () => this.checked === undefined ? this.value : this.checked;
    this.show = () => {this.rendered = true;};
    this.destroy = () => {this.destroyed = true;};
    this.getSelectionModel = () => this.sm;
    this.getSelected = () => selected ? {get: key => key === 'is_active' ? selectedActive : key === 'can_manage_status' ? 1 : key === 'is_imported' ? 0 : 'a'.repeat(32)} : null;
    this.loadData = rows => {this.rows = rows;};
    this.removeAll = () => {this.rows = [];};
}
Object.assign(Ext, {MEDSUP_IMPORT_URL: 'tor/api/mnMedSupContractImport.php',
    data: {JsonStore: Control, ArrayStore: Control}, form: {Checkbox: Control, ComboBox: Control}, Toolbar: {TextItem: Control}, Button: Control,
    grid: {GridPanel: Control, CheckboxSelectionModel: Control}, Window: Control,
    Ajax: {request: config => requests.push(config)}, decode: JSON.parse,
    util: {Format: {htmlEncode: String}}, Msg: {alert: (...args) => {throw new Error(args.join(' '));}, prompt: (...args) => prompts.push(args)}});
Object.assign(context, {win: {}, nameFld: {setValue: name => rendered.push(name)},
    resetPreview: () => rendered.push('reset'), preview: rows => rendered.push(rows)});
const pickerStart = source.indexOf('    function chooseApiRequest()');
vm.runInContext(source.slice(pickerStart, source.indexOf('    function preview(rows)', pickerStart)), context);
vm.runInContext('chooseApiRequest()', context);
assert.equal(requests[0].params.mode, 'API_LIST');
assert.equal(requests[0].params.status_filter, '1', 'Active filter is the default');
requests[0].callback({}, true, {responseText: JSON.stringify({success: true, total: 1, data: [{request_id: 'a'.repeat(32)}]})});
const firstGrid = controls.find(c => c.columns);
const firstStatus = controls.find(c => c.text === 'ปรับสถานะ');
assert.equal(firstGrid.columns[0], firstGrid.sm, 'Visible checkbox column uses the grid selection model');
assert.equal(firstGrid.sm.singleSelect, true, 'Only one request can be changed at a time');
assert.equal(firstStatus.disabled, true, 'No selection cannot change status');
selected = true;
firstGrid.sm.listeners.selectionchange();
controls.find(c => c.text === 'เลือกรายการ API').handler();
assert.equal(requests[1].params.mode, 'API_ROWS');
requests[1].callback({}, true, {responseText: JSON.stringify({success: true, request_id: 'a'.repeat(32), data: payload.data})});
assert.equal(rendered[0], 'reset');
assert.equal(rendered[1], 'API irV1 ' + 'a'.repeat(32));
assert.equal(rendered[2][0].contract_code, payload.data[0].po_id_name);
assert.equal(context.fileName, 'irV1-' + 'a'.repeat(32) + '.json');
assert.equal(requests.length, 2, 'Selecting must not save or confirm the queue');
selectedActive = 0;
vm.runInContext('chooseApiRequest()', context);
requests[2].callback({}, true, {responseText: JSON.stringify({success: true, total: 1, csrf_token: 'csrf', data: []})});
const inactiveGrid = controls.filter(c => c.columns).pop();
const inactiveStatus = controls.filter(c => c.text === 'ปรับสถานะ').pop();
assert.equal(inactiveStatus.disabled, false, 'Selected cancelled row with CSRF can be restored');
selected = false;
inactiveGrid.sm.listeners.selectionchange();
assert.equal(inactiveStatus.disabled, true, 'Unchecking the request disables status changes');
selected = true;
inactiveGrid.sm.listeners.selectionchange();
const chooseInactive = controls.filter(c => c.text === 'เลือกรายการ API').pop();
assert.equal(chooseInactive.disabled, true);
chooseInactive.handler();
assert.equal(requests.length, 3, 'Inactive row cannot be selected for preview');
controls.filter(c => c.text === 'ปรับสถานะ').pop().handler();
assert(prompts[0][0].includes('รอนำเข้า'));
prompts[0][2]('ok', 'Corrected receipt');
assert.equal(requests[3].method, 'POST');
assert.equal(requests[3].params.mode, 'API_STATUS');
assert.equal(requests[3].params.is_active, 1);
assert.equal(requests[3].params.expected_is_active, 0);
assert.equal(requests[3].params.csrf_token, 'csrf');
assert.equal(requests[3].params.reason, 'Corrected receipt');
requests[3].callback({}, true, {responseText: JSON.stringify({success: true})});
assert.equal(requests[4].params.mode, 'API_LIST', 'Status update refreshes the list');
const filterCheck = controls.filter(c => c.boxLabel === 'เฉพาะที่ยังไม่นำเข้า').pop();
const filterCombo = controls.filter(c => c.valueField === 'value').pop();
filterCheck.checked = false;
filterCheck.listeners.check(filterCheck, false);
assert.equal(requests[5].params.status_filter, 'all');
assert.equal(requests[5].params.page, 1);
assert.equal(filterCombo.disabled, true);
filterCheck.checked = true;
filterCombo.value = '0';
filterCheck.listeners.check(filterCheck, true);
assert.equal(requests[6].params.status_filter, '0');
assert.equal(filterCombo.disabled, false);
selectedActive = 1;
requests[6].callback({}, true, {responseText: JSON.stringify({success: true, total: 1, csrf_token: 'csrf', data: []})});
assert.equal(inactiveStatus.disabled, false, 'Selected pending request with CSRF can be cancelled');
inactiveStatus.handler();
assert(prompts[1][0].includes('ยกเลิก'));
prompts[1][2]('ok', 'Duplicate receipt');
assert.equal(requests[7].params.mode, 'API_STATUS');
assert.equal(requests[7].params.is_active, 0);
assert.equal(requests[7].params.expected_is_active, 1);
assert.equal(requests[7].params.reason, 'Duplicate receipt');
const statusColumn = controls.filter(c => c.columns).pop().columns.find(c => c.dataIndex === 'is_active');
assert(statusColumn.renderer(1, {}, {get: () => 1}).includes('color:#15803d'));
assert(statusColumn.renderer(1, {}, {get: () => 1}).includes('นำเข้าแล้ว'));
assert(statusColumn.renderer(0, {}, {get: () => 0}).includes('color:#dc2626'));
assert(statusColumn.renderer(0, {}, {get: () => 0}).includes('ยกเลิก'));
assert.equal(statusColumn.renderer(1, {}, {get: () => 0}), 'รอนำเข้า');
assert.equal(Ext.medSupApiBangkokTime('2026-12-11 06:59:04'), '11-12-2026 13:59:04');
assert.equal(Ext.medSupApiBangkokTime('2026-12-31 20:30:00'), '01-01-2027 03:30:00');
assert.equal(Ext.medSupApiBangkokTime('2024-02-29 22:00:00'), '01-03-2024 05:00:00');
assert.equal(Ext.medSupApiBangkokTime('2026-12-11T06:59:04Z'), '11-12-2026 13:59:04');
assert.equal(Ext.medSupApiBangkokTime(null), '');
console.log('PASS: API/Excel mapping parity, shared contract grouping, receipt rounds, invalid API values.');
