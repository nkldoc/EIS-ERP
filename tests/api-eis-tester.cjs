// Offline browser harness. Requests are mocked; never calls a live endpoint.
const fs = require('node:fs');
const vm = require('node:vm');
const assert = require('node:assert/strict');
const elements = new Map(), events = {}, requests = [];
let failRoutes = false;
let statusPrefix = '';
function element(id) {
  if (!elements.has(id)) elements.set(id, {value:'', dataset:{}, hidden:false, disabled:false, textContent:'', rows:[], handlers:{}, classList:{toggle(){}}, addEventListener(event, fn){this.handlers[event] = fn;}, replaceChildren(...rows){this.rows = rows;}, add(row){this.rows.push(row);}, scrollIntoView(){}});
  return elements.get(id);
}
const window = {currentToken:'admin-token', addEventListener(event, fn){const previous=events[event]; events[event] = previous ? (...args) => {previous(...args); return fn(...args);} : fn;}};
const payload = {data:[{value:123}]};
const context = {window, document:{getElementById:element}, location:{origin:'https://example.test', href:'https://example.test/api-eis/procure/account/index.html', hash:'#simulator'}, Option:function(text, value){this.text = text; this.value = value;}, Headers, URL, AbortController, setTimeout, clearTimeout, performance, Blob,
  fetch:async (url, options) => {
    requests.push({url:String(url), options});
    if (String(url).startsWith('../incomingEndpoints/logs?')) return {ok:true,json:async()=>({rows:[{id:91,received_at:'2026-12-11 06:00:00',username:'test-user',status_code:200,request_id:'status-log'}]})};
    if (url==='../incomingEndpoints/logs/91') return {ok:true,json:async()=>({id:91,uri:statusPrefix+'/incoming/irStatusV1',payload:{body:{data:[{pr_id:2401}],status_response:{data:[{status:{code:'IR_ISSUED'}}]}}}})};
    if (url === '../adminUsers') return {ok:true, json:async()=>({success:1, current_user_id:1, users:[{id:1,name:'admin',is_active:1},{id:2,name:'test-user',is_active:1}]})};
    if (url === '../incomingEndpoints') {
      if (failRoutes) throw new Error('Endpoint unavailable');
      return {ok:true, json:async()=>[{id:10,user_id:2,method:'PUT',uri:'/api-eis/procure/incoming/test',name:'test',active:1},{id:11,user_id:1,method:'POST',uri:'/api-eis/procure/incoming/test-admin',name:'admin test',active:1},
        ...(statusPrefix ? [{id:12,user_id:2,method:'POST',uri:statusPrefix+'/incoming/irStatusV1',name:'Get Status',active:1}] : [])]};
    }
    if (url === '../login') return {ok:true, json:async()=>({success:1,token:'selected-user-token',expires_at:Math.floor(Date.now()/1000)+3600})};
    return {ok:true,status:200,statusText:'OK',headers:new Headers({'Content-Type':'application/json'}),text:async()=>JSON.stringify({success:1,token:'private',...(String(url).endsWith('/irStatusV1')?{request_id:'status-log'}:{})})};
  }};
vm.runInNewContext(fs.readFileSync('public/api-eis/procure/account/api-tester.js','utf8'), context);
const el = name => element('tester-' + name);
(async () => {
  await el('reload').handlers.click();
  assert.equal(el('user').rows.length, 3);
  assert.equal(el('endpoint').rows.length, 3);
  el('user').value = '1'; el('user').handlers.change();
  assert.equal(el('endpoint').rows.length, 2);
  el('user').value = '2'; el('user').handlers.change();
  assert.equal(el('endpoint').rows.length, 2);
  el('user').value = '1'; el('method').value = 'POST'; el('url').value = '/api-eis/procure/incoming/test-admin';
  el('headers').value = '{"Content-Type":"application/json","X-Test":"yes"}'; el('body').value = JSON.stringify(payload);
  await el('send').handlers.click();
  assert.equal(requests.at(-1).options.headers.get('Authorization'), 'Bearer admin-token');
  assert.equal(requests.at(-1).options.body, JSON.stringify(payload));
  assert.equal(requests.at(-1).options.redirect, 'error');
  assert.equal(requests.at(-1).options.credentials, 'omit');
  const output = JSON.parse(el('output').textContent);
  assert.equal(output.request.headers.authorization, '***HIDDEN***');
  assert.equal(output.response.body.token, '***HIDDEN***');
  el('method').value = 'GET'; await el('send').handlers.click();
  assert.equal(requests.at(-1).options.body, undefined);
  el('user').value = '2'; el('password').value = 'test-password';
  el('url').value = '/api-eis/procure/incoming/test';
  await el('activate').handlers.click();
  assert.match(el('token-status').textContent, /test-user/);
  const loginCount = requests.filter(row => row.url === '../login').length;
  await el('send').handlers.click();
  assert.equal(requests.filter(row => row.url === '../login').length, loginCount, 'reuse activated token without password');
  assert.equal(requests.at(-1).options.headers.get('Authorization'), 'Bearer selected-user-token');
  assert.equal(el('password').value, '');
  let count = requests.length;
  el('url').value = 'https://external.test/'; await el('send').handlers.click();
  assert.equal(requests.length, count, 'reject cross-origin requests');
  el('url').value = '/test'; el('headers').value = '{"Authorization":"bad"}'; await el('send').handlers.click();
  assert.equal(requests.length, count, 'reject overridden identity');
  for (const prefix of ['/api-eis/procure','/procure']) {
    statusPrefix = prefix;
    count = requests.length;
    const statusBody = {data:[{pr_id:2401,po_id:922,chk_id:942}]};
    await events['api-tester-open-status']({detail:{body:statusBody}});
    const statusEl = name => element('status-tester-'+name);
    assert.equal(element('status-api-tester').hidden,false);
    assert.equal(statusEl('url').value,prefix+'/incoming/irStatusV1');
    assert.equal(statusEl('method').value,'POST');
    assert.equal(statusEl('user').value,'2');
    assert.equal(statusEl('endpoint').rows.length,2,'Status tester only lists status routes');
    assert.deepEqual(JSON.parse(statusEl('body').value),statusBody);
    assert.equal(el('url').value,'/test','Original tester retains its independent form');
    assert.equal(requests.length,count+2,'Preparing status only loads users/endpoints; never sends automatically');
  }
  const statusEl = name => element('status-tester-'+name);
  statusEl('headers').value='{"Content-Type":"application/json"}';
  statusEl('password').value='test-password';
  await statusEl('activate').handlers.click();
  await statusEl('send').handlers.click();
  assert.equal(requests.at(-1).url,'../incomingEndpoints/logs?endpoint_id=12','Status send refreshes persisted history');
  assert.equal(statusEl('history-item').rows.length,2);
  statusEl('history-item').value='91';
  await statusEl('history-detail').handlers.click();
  assert.match(statusEl('history-output').textContent,/status_response/);
  assert.match(statusEl('history-output').textContent,/IR_ISSUED/);
  failRoutes = true; await el('reload').handlers.click();
  assert.equal(el('user').rows.length, 3, 'users remain available when endpoint loading fails');
  assert.match(el('status').textContent, /Endpoint unavailable/);
  context.location.hash = '#login'; events.hashchange();
  assert.equal(element('api-tester').hidden, true);
  assert.equal(el('output').textContent, '');
  console.log('PASS: selected identity, request body, GET, response redaction, origin/header restrictions and session cleanup.');
})().catch(error => {console.error(error); process.exitCode = 1;});
