// Offline only: no ERP or database requests.
const fs = require('node:fs');
const vm = require('node:vm');
const assert = require('node:assert/strict');
const elements = new Map(), requests = [], events = {};
let now = Date.now();
class TestDate extends Date { static now() { return now; } }
const timers = [], sessions = new Map();
function el(id) {
  assert.ok(!/^erp-(?:import-json|load-json|chk_id|i_status|statusTxt|po_working_id|po_working_code|d_po_doc|bg_reserve_money_id|bg_reserve_overlap_id|sp_tor_hdr_period_id)$/.test(id), 'Removed form element accessed: '+id);
  if (!elements.has(id)) elements.set(id, {value:'',textContent:'',disabled:false,handlers:{},addEventListener(name,fn){this.handlers[name]=fn;}});
  return elements.get(id);
}
const field = id => el('erp-'+id);
field('environment').value='dev';
const window = {currentToken:'admin-token',addEventListener(name,fn){events[name]=fn;}};
vm.runInNewContext(fs.readFileSync('public/api-eis/procure/account/erp-simulator.js','utf8'), {
  FormData,Date:TestDate,setInterval:fn=>timers.push(fn),window,document:{getElementById:el},fetch:async(url,options)=>{
    const body=JSON.parse(options.body);
    requests.push({url,options,body});
    if (body.action==='login') sessions.set(body.environment, Math.floor(now/1000)+1800);
    const expires=sessions.get(body.environment), authenticated=Boolean(expires && expires>now/1000);
    return {ok:true,json:async()=>({message:'OK',authenticated,expires_at:authenticated?expires:null,server_time:Math.floor(now/1000)})};
  }
});
(async()=>{
  await field('send').handlers.click(); assert.equal(requests.length,0);
  field('password').value='test-only';
  await field('auth').handlers.click();
  assert.equal(requests[0].body.action,'login');
  assert.equal(field('password').value,''); assert.equal(field('send').disabled,true, 'Select a grid row before sending');
  assert.match(field('session-status').textContent,/Login ERP.*DEV.*Expire:/);
  assert.match(field('session-status').textContent,/30:00/);
  const receipt = {f_period_amt:1200.50,c_doc_ref:'INV-01',c_arrive_code:'IR-01',date_done:'2026-12-18',d_checking:null,pr_id:'9223372036854775807',po_id:'415',chk_id:'942',i_period:2,i_period_sub:'02/001',c_user_full_name:'Example User'};
  events['erp-load-data']({detail:{chk_id:'942',po_working_id:'9223372036854775807',po_working_code:'D0370002760',dictionary_data:[receipt]}});
  assert.deepEqual(JSON.parse(field('preview').value),{data:[receipt]});
  const converted = JSON.parse(field('preview').value);
  assert.equal(converted.data[0].pr_id, '9223372036854775807');
  assert.equal(converted.data[0].chk_id, '942');
  assert.equal(converted.data[0].c_user_full_name, 'Example User');
  assert.match(field('formdata-preview').value, /data\[0\]\[c_user_full_name\]: Example User/);
  assert.equal(converted.data[0].i_period, 2);
  assert.equal(converted.data[0].i_period_sub, '02/001');
  assert.equal('period_id' in converted.data[0], false);
  assert.equal('chk_line_id' in converted.data[0], false);
  assert.equal(converted.data[0].d_checking, null);
  assert.equal(requests.length, 1, 'loadJson converts locally without sending a request');
  assert.match(field('formdata-preview').value,/data\[0\]\[pr_id\]: 9223372036854775807/);
  await field('send').handlers.click();
  assert.equal(requests[1].body.data.po_working_id,'9223372036854775807');
  assert.equal(requests[1].body.data.po_working_code,'D0370002760');
  assert.equal(requests[1].body.data.d_po_doc,null);
  assert.equal(requests[1].body.password,undefined);
  assert.equal(requests[1].options.headers.Authorization,'Bearer admin-token');
  field('environment').value='production'; await field('environment').handlers.change();
  assert.equal(requests[2].body.action,'status');
  assert.equal(field('send').disabled,true);
  await field('send').handlers.click(); assert.equal(requests.length,3);
  await field('auth').handlers.click();
  window.currentToken='different-user'; await field('send').handlers.click();
  assert.equal(requests.length,4);
  events.hashchange(); assert.equal(field('output').textContent,'');
  window.currentToken='admin-token'; window.location={hash:'#erp-simulator'};
  field('environment').value='dev';
  await events.hashchange();
  assert.equal(requests[4].body.action,'status');
  assert.equal(field('send').disabled,true,'Returning restores login but still requires a grid selection');
  events['erp-load-data']({detail:{chk_id:'942',dictionary_data:[receipt]}});
  assert.equal(field('send').disabled,false);
  assert.match(field('session-status').textContent,/Expire:/);
  now+=1800000; timers[0]();
  assert.equal(field('send').disabled,true,'Expiry disables sending without another network request');
  assert.doesNotMatch(field('session-status').textContent,/Expire:/);
  console.log('PASS: ERP login, explicit send, bigint preservation, environment and identity reset; offline only.');
})().catch(error=>{console.error(error);process.exitCode=1;});
