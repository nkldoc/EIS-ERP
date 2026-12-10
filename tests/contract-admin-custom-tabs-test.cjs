const fs = require('fs'), vm = require('vm'), assert = require('assert');
let pending, tabs;
const Ext = {
    util:{Format:{htmlEncode:v=>String(v).replace(/</g,'&lt;'),number:v=>Number(v).toFixed(2)}},
    each:(a,fn)=>a.forEach(fn),decode:JSON.parse,getBody:()=>({getViewSize:()=>({width:1200,height:800})}),
    Button:function(c){Object.assign(this,c);this.setDisabled=()=>{};this.setVisible=()=>{};},
    Window:function(c){Object.assign(this,c);this.show=()=>{};},Ajax:{request:c=>pending=c},Msg:{alert:()=>{}},
    TabPanel:function(c){
        tabs=this;this.items={get:i=>c.items[i]};this.active=c.items[c.activeTab];this.getActiveTab=()=>this.active;
        this.setActiveTab=i=>{this.active=c.items[i];if(this.active.events.activate)this.active.events.activate();};
        c.items.forEach(p=>{p.events={};p.on=(e,fn)=>p.events[e]=fn;
            p.body={events:{},on(e,fn,scope,options){this.events[options.delegate]=fn;},dom:{querySelector:()=>null,querySelectorAll:()=>[]}};
            p.update=html=>{p.html=html;p.frame=html.includes('<iframe')?{getAttribute:()=>p.frame.src}:null;
                p.body.dom.querySelector=selector=>selector==='.admin-custom-frame'?p.frame:null;};});
    }
};
vm.runInNewContext(fs.readFileSync(__dirname+'/../public/supplies/sp/tor/contractDetails.js','utf8'),{Ext,setTimeout:()=>{}});
Ext.showContractDetails({get:()=>7},{allowAdminEdit:true,sp_check_period_hdr_id:22});
const data={success:true,can_admin_edit:true,pr:[],funds:[],items:[],bidders:[],contracts:[],contractFunds:[],periods:[],periodItems:[],
    checks:[{sp_check_period_hdr_id:21,c_code:'AP<21',payment_period:1},{sp_check_period_hdr_id:22,c_code:'AP22',payment_period:2}],checkItems:[],debtItems:[]};
pending.callback({},true,{responseText:JSON.stringify(data)});
const titles=['ข้อมูลตรวจรับพัสดุ/ครุภัณฑ์','แหล่งเงิน/ประเภทงบและค่าใช้จ่าย/รายการย่อย','การจองงบประมาณ ปีปัจจุบัน/กันเหลื่อม'];
for(let i=0;i<3;i++){
    const panel=tabs.items.get(5+i);assert.equal(panel.title,titles[i]);assert.equal(panel.adminCheckId,22);
    assert(!panel.frame.src,'Editors should load only on activation');assert(panel.html.includes('AP&lt;21'));
    tabs.setActiveTab(5+i);assert.equal(panel.frame.src,`/supplies/sp/checking.php?admin_detail_check_id=22&admin_detail_tab=${i}`);
    panel.body.events['.admin-custom-check']({}, {value:'21'});
    assert(panel.frame.src.includes('admin_detail_check_id=21&'));assert.equal(panel.adminCheckId,21);
    panel.body.events['.admin-custom-refresh']({stopEvent(){}});assert(panel.frame.src.includes('admin_detail_check_id=21&'));
}
pending.callback({},true,{responseText:JSON.stringify({...data,checks:[]})});
assert(tabs.items.get(5).html.includes('ยังไม่มีใบตรวจรับ'));assert(!tabs.items.get(5).frame);
pending.callback({},true,{responseText:JSON.stringify({...data,can_admin_edit:false})});
assert(tabs.items.get(6).html.includes('เฉพาะ Admin เท่านั้น'));assert(!tabs.items.get(6).frame);
console.log('PASS: three appended tabs, exact inspection selection, lazy editor loading, escaped labels, refresh, empty/access states');

// Run the real checking-page startup with fake stores, retaining its viewport callback.
const source=fs.readFileSync(__dirname+'/../public/supplies/sp/tor/checking.js','utf8');
const startup=source.slice(source.lastIndexOf('Ext.onReady(function () {'));
async function boot(returnedId){
    let opened=null,stored=0,alerts=[];
    const record={get:()=>returnedId};
    const stores={};
    const ext={adminDetailEditor:{checkId:22,tab:1},codeMenu:'',QuickTips:{init(){}},each:(a,f)=>a.forEach(f),
        AppUx(){this.storeDtl=stores.dtl={params:{},setBaseParam(k,v){this.params[k]=v;},load(c){c.callback([record],{},true);}};
            this.bg_budget_year={load:c=>c.callback([],{},true)};},
        onReady:f=>f(),TabPanel:function(c){this.c=c;},Viewport:function(c){c.items.c.listeners.afterrender();},
        getCmp:()=>({setActiveTab(){}}),Msg:{alert:(...a)=>alerts.push(a)}};
    vm.runInNewContext(startup,{Ext:ext,gridMain:function(){},localStorage:{getItem(){stored++;}},
        showCustomEditForm:r=>opened=r,console:{error(){}},Promise});
    await new Promise(r=>setImmediate(r));
    assert.equal(stores.dtl.params.admin_detail_check_id,22);assert.equal(stored,0,'Embedded editor must ignore saved main-page selection');
    if(returnedId===22){assert.strictEqual(opened,record);assert.strictEqual(ext.selectRow,record);assert.equal(alerts.length,0);}
    else{assert.equal(opened,null);assert.equal(alerts.length,1);}
}
(async()=>{await boot(22);await boot(99);console.log('PASS: embedded startup opens only the requested inspection and rejects mismatched data');})().catch(e=>{console.error(e);process.exitCode=1;});
