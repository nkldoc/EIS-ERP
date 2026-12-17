// Offline UI regression: search and load never invoke ERP send.
const fs=require('node:fs'), vm=require('node:vm'), assert=require('node:assert/strict');
const elements=new Map(), requests=[], events={}, loaded=[];
function element(){return {value:'',textContent:'',disabled:false,children:[],handlers:{},addEventListener(k,f){this.handlers[k]=f;},replaceChildren(){this.children=[];},append(child){this.children.push(child);}};}
function get(id){if(!elements.has(id))elements.set(id,element());return elements.get(id);}
const el=id=>get('erp-'+id);
const payload={chk_id:'942',po_working_id:'9223372036854775807',po_working_code:'D0370002760',statusTxt:'อนุมัติฎีกา'};
const window={currentToken:'admin',addEventListener(k,f){events[k]=f;},dispatchEvent(e){loaded.push(e.detail);}};
vm.runInNewContext(fs.readFileSync('public/api-eis/procure/account/erp-lookup.js','utf8'),{
  window,document:{getElementById:get,createElement:element},CustomEvent:function(type,init){this.detail=init.detail;},AbortController,setTimeout,clearTimeout,
  fetch:async(url,options)=>{requests.push(JSON.parse(options.body));return {ok:true,json:async()=>({rows:[{contract_no:'<test>',ir_no:'IR82-69-00700',ap_no:'AP1',d_no:'D0370002760',status_name:'อนุมัติฎีกา',chk_id:'942',payload,reserve_ids:[]}],truncated:false})};}
});
(async()=>{
  el('search-field').value='dxx'; el('search-term').value='D0370002760';
  await el('search-form').handlers.submit({preventDefault(){}});
  assert.equal(requests.length,1); assert.equal(requests[0].action,'search'); assert.equal(requests[0].field,'dxx');
  assert.equal(loaded.length,0,'Search does not populate or send automatically');
  const tr=el('search-rows').children[0]; assert.equal(tr.children[0].textContent,'<test>');
  tr.children[6].children[0].handlers.click();
  assert.equal(loaded[0].po_working_id,'9223372036854775807');assert.equal(loaded[0].po_working_code,'D0370002760');
  assert.equal(requests.length,1,'Loading a row never sends ERP data');
  async function importFile(value){await el('import-json').handlers.change({target:{files:[{size:10,text:async()=>JSON.stringify(value)}],value:'test.json'}});}
  await importFile({data:[payload]});assert.equal(loaded.length,2);
  await importFile({data:[payload,payload]});assert.equal(loaded.length,2);
  await importFile({...payload,po_working_id:Number.MAX_SAFE_INTEGER+1});assert.equal(loaded.length,2);
  assert.match(el('search-status').textContent,/bigint/);
  window.currentToken='other';tr.children[6].children[0].handlers.click();assert.equal(loaded.length,2);
  events.hashchange();assert.equal(el('search-rows').children.length,0);
  console.log('PASS: search, explicit load, bigint, D codes, JSON import validation and identity cleanup; offline only.');
})().catch(e=>{console.error(e);process.exitCode=1;});
