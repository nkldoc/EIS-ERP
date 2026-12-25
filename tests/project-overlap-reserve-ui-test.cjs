const assert = require('node:assert/strict');
const fs = require('node:fs');
const vm = require('node:vm');
for (const workspace of ['procure', 'supplies']) {
  const source = fs.readFileSync(`public/${workspace}/sp/tor/project.js`, 'utf8');
  let request, id = 88, disabled = false, refreshed = 0, confirmed, balanceReloads = 0, promptDefault;
  const button = {disable() {disabled=true;}, enable() {disabled=false;}};
  const Ext = {
    getCmp: key => key === 'frm-contract-project' ? {getForm: () => ({findField: () => ({getValue: () => id})})} : {getValue: () => 'TWO'},
    each: (rows, fn) => rows.forEach(fn),
    decode: JSON.parse,
    util: {Format:{htmlEncode:String,number:String}},
    Ajax: {request: options => {request=options;}},
    storeProject: {reload() {refreshed++;}},
    loadProjectOverlap(first,contractId,second) {assert.equal(contractId,88);assert.equal(first,'TWO');assert.equal(second,'TWO');balanceReloads++;},
    Msg: {
      alert() {},
      prompt(title, label, callback, scope, multiline, value) {promptDefault=value;callback('ok','60.00');},
      confirm(title, msg, callback) {confirmed=callback;}
    }
  };
  vm.runInNewContext(source.slice(source.indexOf('Ext.reserveProjectOverlap ='),source.indexOf('Ext.updateProjectOverlap =')), {Ext});
  Ext.reserveProjectOverlap(2,button);
  assert.equal(disabled,true);
  assert.equal(request.params.mode,'LIST');
  request.success({responseText: JSON.stringify({success:true,csrf_token:'token',rows:[],f_total_amt:'100.00',documents:[{c_code_ref:'TWO',amount:'70.00',available:'40.00'}]})});
  assert.equal(promptDefault,workspace === 'supplies' ? '40.00' : '100.00','New supplies booking uses the selected document balance, not the full contract');
  assert.equal(request.params.slot,2);
  assert.equal(request.params.amount,'60.00');
  assert.equal(request.params.csrf_token,'token');
  assert.equal(request.params.confirmed,0);
  request.success({responseText: JSON.stringify({success:false,needs_confirmation:true,msg:'Over limit'})});
  confirmed('no');
  assert.equal(disabled,false);
  assert.equal(balanceReloads,0);
  assert.equal(refreshed,0);
  Ext.reserveProjectOverlap(2,button);
  request.success({responseText: JSON.stringify({success:true,csrf_token:'token',rows:[],f_total_amt:'100.00'})});
  request.success({responseText: JSON.stringify({success:false,needs_confirmation:true,msg:'Over limit'})});
  confirmed('yes');
  assert.equal(request.params.confirmed,1);
  request.success({responseText: JSON.stringify({success:true,msg:'Saved'})});
  assert.equal(refreshed,1);
  assert.equal(balanceReloads,workspace === 'supplies' ? 1 : 0);
  assert.equal(disabled,false);
  request=null; id=0;
  Ext.reserveProjectOverlap(1,button);
  assert.equal(request,null,'Unsaved contracts cannot create ledger entries');
}
console.log('PASS: amount prompt, CSRF, cancel/confirm overrun, refresh and save-first requirement');
