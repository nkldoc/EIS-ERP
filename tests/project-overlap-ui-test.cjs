const assert = require('node:assert/strict');
const fs = require('node:fs');
const vm = require('node:vm');
const source = fs.readFileSync(`public/${process.argv[2] === 'procure' ? 'procure' : 'supplies'}/sp/tor/project.js`, 'utf8');
let booking = 1, request, visible, disabled, text, secondText, code, secondCode = '';
const row = {get: key => ({c_code_ref:'69-102-03-1-1837',amount:1208400,remaining:432700}[key])};
let rows = [row];
const store = {load: options => {request=options;}, findExact: (key,value) => rows.findIndex(item => item.get(key) === value), getAt: index => rows[index],
  add: record => rows.push(record), recordType: function(data) {this.get = key => data[key];}};
const combo = {getStore: () => store, getValue: () => code, setVisible: value => {visible=value;}, setDisabled: value => {disabled=value;}, setValue: value => {code=value;}};
const second = {getValue: () => secondCode, setValue: value => {secondCode=value;}, setVisible(){}, setDisabled(){}};
const Ext = {
  getCmp: id => ({project_overlap_codeID:combo,project_overlap_code2ID:second,
    project_overlap_amountID:{setVisible(){},setValue:value=>{text=value;}},
    project_overlap_amount2ID:{setVisible(){},setValue:value=>{secondText=value;}},
    i_booking_bgID:{getValue:()=>({inputValue:booking})}}[id]),
  util:{Format:{number:value=>String(value)}}
};
vm.runInNewContext(source.slice(source.indexOf('Ext.updateProjectOverlap ='),source.indexOf('formAdd = function')), {Ext});
Ext.updateProjectOverlap();
assert.equal(visible,false); assert.equal(disabled,true); assert.equal(combo.allowBlank,true);
booking='2'; Ext.loadProjectOverlap('69-102-03-1-1837');
assert.equal(code,'69-102-03-1-1837','Show the saved code before the request completes');
assert.equal(visible,true); assert.equal(disabled,false); assert.equal(combo.allowBlank,false);
request.callback([row],{},true);
assert.equal(code,'69-102-03-1-1837'); assert(text.includes('1208400')); assert(text.includes('432700'));
secondCode='69-102-03-1-1838';
rows=[row,{get:key=>({c_code_ref:'69-102-03-1-1838',amount:250000,remaining:85000}[key])}];
Ext.showProjectOverlapAmount();
assert(text.includes('69-102-03-1-1837')); assert(text.includes('1208400'));
assert(secondText.includes('69-102-03-1-1838')); assert(secondText.includes('250000')); assert(secondText.includes('85000'));
rows=[];
Ext.loadProjectOverlap('missing'); rows=[]; request.callback([],{},true);
assert.equal(code,'missing'); assert(!text.includes('432700')); assert(text.includes('ไม่พบยอดเงิน'));
Ext.loadProjectOverlap(''); request.callback([],{},false); assert(text.includes('ไม่สำเร็จ'));
console.log('PASS: overlap visibility, required selection, existing code, amounts and load failure');
let requested = '1,208,400.00', available = '1208400.0000', alerts = 0;
combo.getValue = () => 'selected';
rows = [{get: key => ({c_code_ref:'selected', available}[key])}];
const originalGetCmp = Ext.getCmp;
Ext.getCmp = id => id === 'frm-contract-project' ? {getForm:()=>({findField:()=>({getValue:()=>requested})})} : originalGetCmp(id);
Ext.Msg = {alert() { alerts++; }};
booking = 2;
assert.equal(Ext.checkProjectOverlapFunds(),true,'Allow exactly the available amount, including own reservation');
requested='1,208,400.01'; assert.equal(Ext.checkProjectOverlapFunds(),true);
requested='1,208,400.00'; available='199400.00'; assert.equal(Ext.checkProjectOverlapFunds(),true,'Balance does not block saving');
available=null; assert.equal(Ext.checkProjectOverlapFunds(),true,'Unknown balance does not block saving');
booking=1; assert.equal(Ext.checkProjectOverlapFunds(),true);
assert.equal(alerts,0);
console.log('PASS: exact balance, insufficient funds, unknown balance and annual budget validation');
const convertStart=source.indexOf('{name: "display_text", convert: function (value, row) {');
const convertEnd=source.indexOf('}}]',convertStart);
const config=vm.runInNewContext('('+source.slice(convertStart,convertEnd+2)+')',{Ext});
assert.equal(config.convert(null,{c_code_ref:'DOC',available:'432700.00'}),'DOC (432700 บาท)');
assert.equal(config.convert(null,{c_code_ref:'DOC',available:0}),'DOC (0 บาท)');
assert(config.convert(null,{c_code_ref:'DOC',available:null}).includes('ไม่พบยอดเงิน'));
let secondVisible, secondDisabled;
second.setVisible = value => {secondVisible=value;};
second.setDisabled = value => {secondDisabled=value;};
const getCmp = Ext.getCmp;
Ext.getCmp = id => id === 'project_overlap_code2ID' ? second : getCmp(id);
booking=2;
Ext.loadProjectOverlap('FIRST',88,'SECOND');
assert.equal(secondCode,'SECOND','Show saved second code before the response');
rows=[];
request.callback([],{},true);
assert.equal(secondCode,'SECOND','Retain saved second code absent from the ledger');
assert.equal(secondVisible,true);
assert.equal(secondDisabled,false);
booking=1;
Ext.updateProjectOverlap();
assert.equal(secondVisible,false);
assert.equal(secondDisabled,true);
console.log('PASS: second carryover restoration and budget-mode visibility');
