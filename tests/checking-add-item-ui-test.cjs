// Offline: execute the real add-item handler with numeric money fields and mocked responses.
const assert = require('node:assert/strict');
const fs = require('node:fs');
const vm = require('node:vm');
const source = fs.readFileSync('public/supplies/sp/tor/checking.js','utf8');
const button = source.indexOf('id: "ButtonsproductID"');
const start = source.indexOf('function () {', source.indexOf('handler:',button));
let end = source.indexOf('{',start), depth = 1;
while (depth && ++end < source.length) {if (source[end]==='{') depth++; if (source[end]==='}') depth--;}
const requests = [], alerts = [], reloads = [];
const values = {f_net_total_priceID:1380000,f_wip_total_priceID:0,f_under_total_priceID:0,f_totalID:1380000,
    am_mode_idID:21,inv_mode_idID:'',i_working_typeID:1,i_product_type:2,workin_processID:{inputValue:0},workin_process2ID:{inputValue:0}};
const Ext = {getCmp: id => id==='gridSub4ID' ? {getStore:()=>({reload:()=>reloads.push('items'),on(){}})} : {getValue:()=>values[id] ?? 1},
    storeTransf:{data:{items:[]}},storePeriodDtl:{data:{items:[{data:{i_product_type:2,asset_accounting_rule:'asset'}}]},reload:()=>reloads.push('period')},
    storeDtl:{reload:()=>reloads.push('detail')},am_mode_acc:{getById:()=>({get:()=> '0212'})},
    Ajax:{request:options=>requests.push(options)},util:{JSON:{decode:JSON.parse},Format:{htmlEncode:String}},
    Msg:{alert:(title,message)=>alerts.push(message)},example:{msg:(title,message)=>alerts.push(message)}};
const handler = vm.runInNewContext('('+source.slice(start,end+1)+')',{Ext});
handler();
assert.equal(requests.length,1,'Selected asset with numeric zero fields reaches API');
assert.equal(requests[0].params.i_workin_process,0);
assert.equal(requests[0].params.am_mode_id,21);
assert.equal(requests[0].params.f_net_total_price,1380000);
for (const [success,body] of [[false,{success:false,msg:'Rejected'}],[true,{success:'Error',reval:1,msg:'Database rejected'}],[true,{}],[true,null]]) {
    requests[0].callback({},success,{responseText:JSON.stringify(body)});
    assert.equal(reloads.length,0,'Failed saves must not reload as if saved');
}
assert.equal(alerts.length,4);
assert(alerts.includes('Rejected') && alerts.includes('Database rejected'));
requests[0].callback({},true,{responseText:JSON.stringify({success:'Success',reval:0})});
assert.deepEqual(reloads,['detail','period','items']);
console.log('PASS: numeric money, selected asset mode, real callback signature, failure messages and successful refresh.');
