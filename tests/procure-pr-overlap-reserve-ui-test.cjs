const fs=require('fs'),vm=require('vm'),assert=require('assert');
const src=fs.readFileSync('public/procure/sp/tor/regTor_1.js','utf8').replace(/\r\n/g,'\n');
const start=src.indexOf('                          xtype: "button", id: "prOverlapReserveID"');
const end=src.indexOf('                        {\n                          layout: "column",\n                          id: "frmPopPrStructorID"',start);
const text=src.slice(start,end).trim().replace(/},$/, '}');
let request,reloaded=0,type='4',id=6,alert;
const Ext={prOverlapReserveToken:'TOKEN',decode:JSON.parse,
 getCmp:k=>({getValue:()=>k==='torHdrID'?id:type,on(){},reloadDocuments(){reloaded++}}),
 Ajax:{request:r=>request=r},Msg:{alert:(...a)=>alert=a},storeDtl:{reload(){reloaded++}}};
const button=vm.runInNewContext('({'+text+')',{Ext});
button.setVisible=v=>button.visible=v;button.disable=()=>button.disabled=true;button.enable=()=>button.disabled=false;
button.listeners.afterrender(button);assert(button.visible);
id=0;button.listeners.afterrender(button);assert(!button.visible);id=6;
button.handler(button);assert(button.disabled);assert.equal(request.method,'POST');assert.equal(request.params.mode,'RESERVE');assert.equal(request.url,'tor/api/prOverlapController.php');
assert.equal(request.params.csrf_token,'TOKEN');assert.equal(request.params.id,6);assert(!('f_amt' in request.params));
request.callback({},true,{responseText:JSON.stringify({success:false,msg:'Insufficient balance'})});
assert(!button.disabled);assert.equal(alert[1],'Insufficient balance');assert.equal(reloaded,0);
button.handler(button);request.callback({},true,{responseText:JSON.stringify({success:true,bg_reserve_overlap_id:1083})});
assert(button.disabled);assert.equal(reloaded,2);
console.log('PASS: saved PR button visibility, POST/CSRF, server-side amount, retry and successful refresh');

const saveStart=src.indexOf('                          xtype: "button", id: "prOverlapSaveID"');
const saveEnd=src.lastIndexOf('                        {',start);
const saveText=src.slice(saveStart,saveEnd).trim().replace(/},$/, '}');
Ext.selectRow={set:(key,value)=>{assert.equal(key,'pr_overlap_code');assert.equal(value,'DOC');}};
const save=vm.runInNewContext('({'+saveText+')',{Ext});
save.setVisible=v=>save.visible=v;save.disable=()=>save.disabled=true;save.enable=()=>save.disabled=false;
save.handler(save);assert.equal(request.params.mode,'SAVE_SELECTION');assert('pr_overlap_id' in request.params);
request.callback({},true,{responseText:JSON.stringify({success:true,c_overlap:'DOC',i_overlap:1})});
assert(!save.disabled);
console.log('PASS: separate SAVE_SELECTION request updates saved document and keeps reservation a separate action');
