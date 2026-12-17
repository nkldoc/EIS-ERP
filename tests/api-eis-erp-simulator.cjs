// Offline only: no ERP or database requests.
const fs = require('node:fs');
const vm = require('node:vm');
const assert = require('node:assert/strict');
const elements = new Map(), requests = [], events = {};
function el(id) {
  if (!elements.has(id)) elements.set(id, {value:'',textContent:'',disabled:false,handlers:{},addEventListener(name,fn){this.handlers[name]=fn;}});
  return elements.get(id);
}
const field = id => el('erp-'+id);
field('environment').value='dev'; field('i_status').value='1';
const window = {currentToken:'admin-token',addEventListener(name,fn){events[name]=fn;}};
vm.runInNewContext(fs.readFileSync('public/api-eis/procure/account/erp-simulator.js','utf8'), {
  FormData,window,document:{getElementById:el},fetch:async(url,options)=>{
    requests.push({url,options,body:JSON.parse(options.body)});
    return {ok:true,json:async()=>({message:'OK',status:true})};
  }
});
(async()=>{
  await field('send').handlers.click(); assert.equal(requests.length,0);
  field('password').value='test-only';
  await field('auth').handlers.click();
  assert.equal(requests[0].body.action,'login');
  assert.equal(field('password').value,''); assert.equal(field('send').disabled,false);
  field('chk_id').value='942'; field('po_working_id').value='9223372036854775807';
  field('po_working_code').value='D0370002760';
  field('po_working_code').handlers.input();
  assert.match(field('formdata-preview').value,/po_working_code: D0370002760/);
  await field('send').handlers.click();
  assert.equal(requests[1].body.data.po_working_id,'9223372036854775807');
  assert.equal(requests[1].body.data.po_working_code,'D0370002760');
  assert.equal(requests[1].body.data.d_po_doc,null);
  assert.equal(requests[1].body.password,undefined);
  assert.equal(requests[1].options.headers.Authorization,'Bearer admin-token');
  field('environment').value='production'; field('environment').handlers.change();
  await field('send').handlers.click(); assert.equal(requests.length,2);
  await field('auth').handlers.click();
  window.currentToken='different-user'; await field('send').handlers.click();
  assert.equal(requests.length,3);
  events.hashchange(); assert.equal(field('output').textContent,'');
  console.log('PASS: ERP login, explicit send, bigint preservation, environment and identity reset; offline only.');
})().catch(error=>{console.error(error);process.exitCode=1;});
