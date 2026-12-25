const assert = require('node:assert/strict');
const fs = require('node:fs');
const vm = require('node:vm');
const source = fs.readFileSync(`public/${process.argv[2] === 'procure' ? 'procure' : 'supplies'}/sp/tor/project.js`, 'utf8');
let booking = 1, request, visible, disabled, text, code;
const row = {get: key => ({c_code_ref:'69-102-03-1-1837',amount:1208400,remaining:432700}[key])};
let rows = [row];
const store = {load: options => {request=options;}, findExact: (key,value) => rows.findIndex(item => item.get(key) === value), getAt: index => rows[index],
  add: record => rows.push(record), recordType: function(data) {this.get = key => data[key];}};
const combo = {getStore: () => store, setVisible: value => {visible=value;}, setDisabled: value => {disabled=value;}, setValue: value => {code=value;}};
const Ext = {
  getCmp: id => ({project_overlap_codeID:combo,project_overlap_amountID:{setVisible(){},setValue:value=>{text=value;}},i_booking_bgID:{getValue:()=>({inputValue:booking})}}[id]),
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
requested='1,208,400.01'; assert.equal(Ext.checkProjectOverlapFunds(),process.argv[2] === 'procure');
requested='1,208,400.00'; available='199400.00'; assert.equal(Ext.checkProjectOverlapFunds(),process.argv[2] === 'procure','New item cannot use another item reservation');
available=null; assert.equal(Ext.checkProjectOverlapFunds(),process.argv[2] === 'procure','Unknown balance follows workspace policy');
booking=1; assert.equal(Ext.checkProjectOverlapFunds(),true);
assert.equal(alerts,process.argv[2] === 'procure' ? 0 : 3);
console.log('PASS: exact balance, insufficient funds, unknown balance and annual budget validation');
const convertStart=source.indexOf('{name: "display_text", convert: function (value, row) {');
const convertEnd=source.indexOf('}}]',convertStart);
const config=vm.runInNewContext('('+source.slice(convertStart,convertEnd+2)+')',{Ext});
assert.equal(config.convert(null,{c_code_ref:'DOC',available:'432700.00'}),'DOC (432700 บาท)');
assert.equal(config.convert(null,{c_code_ref:'DOC',available:0}),'DOC (0 บาท)');
assert(config.convert(null,{c_code_ref:'DOC',available:null}).includes('ไม่พบยอดเงิน'));
