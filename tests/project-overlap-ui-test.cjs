const assert = require('node:assert/strict');
const fs = require('node:fs');
const vm = require('node:vm');
const source = fs.readFileSync('public/supplies/sp/tor/project.js', 'utf8');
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
