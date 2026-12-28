const fs=require('fs'),vm=require('vm'),assert=require('assert');
const requests=[],confirms=[],alerts=[],components=[];
function component(config){
  Object.assign(this,config);components.push(this);this.handlers={};this.rendered=true;
  this.value=config.checked||'';this.on=(name,fn)=>this.handlers[name]=fn;
  this.getValue=()=>this.value;this.getRawValue=()=>String(this.value);this.isValid=()=>true;
  this.setValue=v=>{const changed=this.value!==v;this.value=v;if(changed&&this.handlers.check)this.handlers.check(this,v);};
  this.clearValue=()=>this.value='';this.setDisabled=v=>this.disabled=v;this.disable=()=>this.disabled=true;
  this.getEl=()=>({update:value=>this.html=value});this.show=()=>{};this.close=()=>{};
}
const record=data=>({get:key=>data[key]});
function store(config){Object.assign(this,config);this.rows=[];this.on=()=>{};this.loadData=data=>this.rows=data.map(record);this.getCount=()=>this.rows.length;this.removeAll=()=>this.rows=[];this.load=options=>this.loaded=options;}
let sm;
function selection(){
  sm=this;this.handlers={};this.selected=[];this.on=(k,f)=>this.handlers[k]=f;
  this.getSelections=()=>this.selected;
  this.pick=rows=>{this.selected=rows;if(this.handlers.selectionchange)this.handlers.selectionchange();};
  this.clearSelections=()=>this.pick([]);this.selectAll=()=>this.pick(prGrid.store.rows.slice());
}
const Ext={form:{ComboBox:component,Checkbox:component,TextField:component},data:{JsonStore:store},grid:{CheckboxSelectionModel:selection,GridPanel:component},
  BoxComponent:component,Button:component,Panel:component,Window:component,PagingToolbar:component,
  util:{Format:{htmlEncode:value=>String(value??'').replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;')}},
  encode:JSON.stringify,decode:JSON.parse,each:(items,fn)=>items.forEach(fn),checkingAdminCsrf:'csrf',
  Ajax:{request:options=>requests.push(options)},Msg:{alert:(...args)=>alerts.push(args),confirm:(...args)=>confirms.push(args)},getBody:()=>({getViewSize:()=>({width:1500,height:900})})};
const context={Ext};vm.runInNewContext(fs.readFileSync('public/supplies/sp/adminupdatepr/PRMenuTransfer.js','utf8'),context);
const tab=context.createPrMenuTransferTab();
const [search,,save,,historyButton]=tab.bbar;
const field=label=>components.find(c=>c.fieldLabel===label);
const all=components.find(c=>c.boxLabel==='เลือก PR ทั้งหมดจากผลค้นหา');
const clear=components.find(c=>c.boxLabel==='ล้างสายงานเป็นค่าว่าง (ไม่เปลี่ยนผู้รับผิดชอบ)');
const prGrid=components.find(c=>c.sm===sm);
assert.equal(requests[0].params.action,'options');
requests[0].success({responseText:JSON.stringify({success:true,departments:[{id:4,label:'D4'}],employees:[{id:7,dc_department_id:4,label:'E7'},{id:8,dc_department_id:1,label:'E8'}],statuses:[{id:26,label:'ST0002',code:'ST0002'},{id:24,label:'ST0003',code:'ST0003'}]})});
field('สายงาน').value=4;field('สายงาน').handlers.select();
assert.equal(field('พนักงาน').store.getCount(),3); // all, unassigned, E7
field('พนักงาน').value=0;field('สถานะเมนูเดิม').value=24;field('ค้นหา PR').value='PR';
search.handler();assert(save.disabled);assert.equal(requests[1].params.department,4);assert.equal(requests[1].params.employee,0);
const rows=[{id:41,c_code:'PR41'},{id:42,c_code:'PR42'}];
function respondSearch(index,token){requests[index].success({responseText:JSON.stringify({success:true,data:rows,total:2,token})});requests[index].callback();}
respondSearch(1,'first');
sm.pick([prGrid.store.rows[0]]);field('ย้ายไปเมนู').value=26;field('เหตุผล').value='Correction';
save.handler();assert.equal(confirms.length,1);
// Editing a search invalidates both the selection and a pending confirmation.
field('ค้นหา PR').value='PR4';field('ค้นหา PR').handlers.keyup();confirms[0][2]('yes');assert.equal(requests.length,2);assert(save.disabled);
search.handler();respondSearch(2,'second');
all.setValue(true);assert.equal(sm.getSelections().length,2);assert.equal(all.getValue(),true);
// Removing one row from ALL switches to a custom selection without losing the remaining row.
sm.pick([prGrid.store.rows[1]]);assert.equal(all.getValue(),false);assert.equal(sm.getSelections().length,1);
save.handler();confirms[1][2]('yes');assert.equal(requests[3].params.selection,'custom');assert.equal(requests[3].params.ids,'[42]');assert.equal(requests[3].params.csrf_token,'csrf');
assert.equal(requests[3].params.clear_department,'0');save.handler();assert.equal(requests.length,4);
requests[3].success({responseText:JSON.stringify({success:false,msg:'stale'})});requests[3].callback();assert(save.disabled);assert.equal(prGrid.store.getCount(),0);
search.handler();respondSearch(4,'third');all.setValue(true);clear.setValue(true);
save.handler();
// A changed destination after confirmation must not submit the old request.
field('ย้ายไปเมนู').value=24;confirms[2][2]('yes');assert.equal(requests.length,5);
field('ย้ายไปเมนู').value=26;save.handler();confirms[3][2]('yes');
assert.equal(requests[5].params.selection,'all');assert.equal(requests[5].params.clear_department,'1');
requests[5].success({responseText:JSON.stringify({success:true,changed:2,unchanged:0,batch:'batch1',msg:'Saved'})});requests[5].callback();
assert(save.disabled);assert.equal(prGrid.store.getCount(),0);
historyButton.handler();
const historyGrid=components.find(c=>c.autoExpandColumn==='menu_transfer_history_name');
assert.equal(historyGrid.store.baseParams.action,'history');assert.deepEqual(historyGrid.store.loaded.params,{start:0,limit:50});
const old=historyGrid.columns.find(c=>c.dataIndex==='old_label');
assert.equal(old.renderer('<unsafe>',null,record({old_value:26})),'&lt;unsafe&gt; [26]');
assert.equal(old.renderer('',null,record({old_value:null})),'ค่าว่าง');
// Selecting ST0003 automatically clears the workline and cannot be opted out of.
search.handler();respondSearch(6,'fourth');sm.pick([prGrid.store.rows[0]]);
clear.setValue(false);field('ย้ายไปเมนู').value=24;field('ย้ายไปเมนู').handlers.select();
assert.equal(clear.getValue(),true);assert.equal(clear.disabled,true);
clear.setValue(false); // emulate a tampered/unchecked value
save.handler();assert(confirms[4][1].includes('ล้างสายงานเป็นค่าว่าง'));confirms[4][2]('yes');
assert.equal(requests[7].params.clear_department,'1');
requests[7].success({responseText:JSON.stringify({success:true,changed:1,unchanged:0,batch:'batch2',msg:'Saved'})});requests[7].callback();
assert.equal(clear.disabled,true);assert.equal(clear.getValue(),true);
field('ย้ายไปเมนู').value=26;field('ย้ายไปเมนู').handlers.change();assert.equal(clear.disabled,false);
assert(fs.readFileSync('public/supplies/sp/adminupdatepr/FormGrid.js','utf8').includes('createPrMenuTransferTab()'));
assert(fs.readFileSync('public/supplies/sp/AdminUpdatePR.php','utf8').includes('adminupdatepr/PRMenuTransfer.js?_dc='));
console.log('PASS: menu transfer filters, ALL/custom selection, stale confirmations, duplicate saves, clear workline and escaped history');
