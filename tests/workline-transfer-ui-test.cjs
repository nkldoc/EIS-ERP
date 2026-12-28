const fs=require('fs'),vm=require('vm'),assert=require('assert');
const combos=[],buttons=[],requests=[],confirms=[],alerts=[],stores=[];
function component(config){Object.assign(this,config);this.handlers={};this.on=(k,f)=>this.handlers[k]=f;this.setDisabled=v=>this.disabled=v;this.disable=()=>this.disabled=true;this.setText=v=>this.text=v;this.getValue=()=>this.value;this.getRawValue=()=>String(this.value);this.getEl=()=>({update:v=>this.html=v});this.rendered=true;}
function store(){this.rows=[];this.loadData=v=>this.rows=v;this.getCount=()=>this.rows.length;this.removeAll=()=>this.rows=[];this.load=()=>{};stores.push(this);}
let checkbox;
const Ext={form:{Checkbox:function(c){component.call(this,c);this.value=false;checkbox=this;},ComboBox:function(c){component.call(this,c);combos.push(this);}},data:{JsonStore:store},BoxComponent:component,
  Button:function(c){component.call(this,c);buttons.push(this);},grid:{GridPanel:component},Panel:component,
  util:{Format:{htmlEncode:v=>String(v)}},each:(a,f)=>a.forEach(f),decode:JSON.parse,
  Ajax:{request:r=>requests.push(r)},Msg:{alert:(...a)=>alerts.push(a),confirm:(...a)=>confirms.push(a)}};
const context={Ext,adminStore:()=>new store()};
vm.runInNewContext(fs.readFileSync('public/supplies/sp/adminupdatepr/WorklineTransfer.js','utf8'),context);
context.createWorklineTransferTab();
const [source,target]=combos,[preview,save]=buttons;
preview.handler();assert.equal(requests.length,0);assert.equal(alerts.length,1);
source.value=2;target.value=3;source.handlers.select();preview.handler();assert.equal(requests.length,1);
assert.equal(requests[0].params.action,'preview');assert(source.disabled);assert(save.disabled);
requests[0].success({responseText:JSON.stringify({success:true,token:'abc',data:{employees:[{id:7}],prs:[{id:41}]}})});requests[0].callback();
assert(!save.disabled);save.handler();assert.equal(confirms.length,1);
target.value=4;target.handlers.select();confirms[0][2]('yes');assert.equal(requests.length,1);assert(save.disabled);
preview.handler();requests[1].success({responseText:JSON.stringify({success:true,token:'new',data:{employees:[{id:7}],prs:[{id:41}]}})});requests[1].callback();
save.handler();confirms[1][2]('yes');save.handler();assert.equal(requests.length,3);
assert.equal(requests[2].params.target,4);assert.equal(requests[2].params.token,'new');assert.equal(requests[2].params.action,'save');
requests[2].success({responseText:JSON.stringify({success:false,msg:'stale'})});requests[2].callback();assert(save.disabled);
console.log('PASS: preview required, stale confirmations rejected, duplicate save blocked, failure requires new preview');

checkbox.value=true;checkbox.handlers.check();assert(!source.disabled);assert(save.disabled);
source.value=3;target.value=4;
preview.handler();const unassignedRequest=requests[3];assert.equal(unassignedRequest.params.mode,'unassigned');assert.equal(unassignedRequest.params.source,3);
unassignedRequest.success({responseText:JSON.stringify({success:true,token:'unassigned',data:{employees:[],prs:[{id:55}]}})});unassignedRequest.callback();
save.handler();confirms[2][2]('yes');assert.equal(requests[4].params.mode,'unassigned');assert.equal(requests[4].params.source,3);
console.log('PASS: unassigned owner mode uses selected source, requires a fresh preview and carries scope to save');

let historyStore,historyWindow;
Ext.data.JsonStore=function(config){historyStore=this;Object.assign(this,config);this.load=options=>this.loaded=options;};
Ext.PagingToolbar=component;
Ext.Window=function(config){component.call(this,config);historyWindow=this;this.show=()=>{};};
Ext.getBody=()=>({getViewSize:()=>({width:1400,height:900})});
const tab=context.createWorklineTransferTab();
assert.equal(checkbox.checked,true);
assert.equal(tab.bbar[2].text,'ย้าย PR ที่ยังไม่มีผู้รับผิดชอบ');
tab.bbar[4].handler();
assert.equal(historyStore.baseParams.action,'history');
assert.equal(historyStore.method,'POST');
assert.deepEqual(historyStore.loaded.params,{start:0,limit:50});
assert(historyWindow.modal);
assert(historyWindow.items[0].columns.some(c=>c.dataIndex==='transfer_mode'));
for(const field of ['row_id','pr_year','current_workline_name','current_owner_name','remarks']) {
    assert(historyStore.fields.includes(field));
    assert(historyWindow.items[0].columns.some(c=>c.dataIndex===field));
}
const sourceColumn=historyWindow.items[0].columns.find(c=>c.dataIndex==='source_name');
assert.equal(sourceColumn.renderer('Purchasing 3',null,{get:()=>4}),'Purchasing 3 [4]');
const currentColumn=historyWindow.items[0].columns.find(c=>c.dataIndex==='current_workline_name');
assert.equal(currentColumn.renderer('Head',null,{get:()=>1}),'Head [1]');
console.log('PASS: unassigned mode defaults on and history opens with paginated POST request');
