const fs = require('fs'), vm = require('vm'), assert = require('assert');
let pending, windows = [], alerts = [];
function field(c) { Object.assign(this, c); this.getValue = () => this.value || ''; }
const Ext = {
    util: {Format: {htmlEncode: v => String(v).replace(/</g, '&lt;'), number: v => Number(v).toFixed(2)}},
    each: (a, fn) => a.forEach(fn), decode: JSON.parse, encode: JSON.stringify,
    getBody: () => ({getViewSize: () => ({width: 1200, height: 800})}),
    Ajax: {request: c => pending = c}, Msg: {alert: (...a) => alerts.push(a)},
    form: {NumberField: field, TextArea: field, FormPanel: function(c) {
        Object.assign(this, c); this.getForm = () => ({isValid: () => true});
    }},
    Button: function(c) {Object.assign(this,c); this.setDisabled = v => this.disabled = v; this.setVisible = v => this.visible = v;},
    Window: function(c) {Object.assign(this,c); windows.push(this); this.show = () => {}; this.close = () => this.isDestroyed = true;
        this.getEl = () => ({mask: () => {}, unmask: () => {}});},
    TabPanel: function(c) {this.items = {get: i => c.items[i]}; this.setActiveTab = () => {};
        c.items.forEach(item => {item.update = html => item.html = html; item.body = {on: () => {},dom: {querySelector: () => null,querySelectorAll: () => []}};});}
};
vm.runInNewContext(fs.readFileSync(__dirname+'/../public/supplies/sp/tor/contractDetails.js','utf8'), {Ext, setTimeout: () => {}});
const overview = {success:true,can_admin_edit:true,pr:[{tor_id:8,c_code:'PR8',f_total_amt:419768}],funds:[],items:[],bidders:[],
    contracts:[{sp_tor_contract_id:7,c_code:'CON7',f_total_amt:419768}],contractFunds:[],periods:[],periodItems:[],checks:[],checkItems:[],debtItems:[]};
Ext.showContractDetails({get:k => k==='sp_tor_contract_id'?7:8});
const main = windows[0], button = main.buttons[0];
assert.equal(button.text,'แก้ไขเงิน PR และ สัญญา'); assert(button.disabled);
pending.callback({},true,{responseText:JSON.stringify(overview)});
assert(button.visible && !button.disabled);
button.handler(); assert(pending.url.endsWith('/prContractAmountAdmin.php'));
assert.equal(pending.params.sp_tor_id,8); assert.equal(pending.params.sp_tor_contract_id,7);
pending.callback({},true,{responseText:JSON.stringify({success:true,pr:overview.pr[0],contracts:overview.contracts,csrf_token:'TOKEN',snapshot:'SNAP'})});
const editor = windows[1], fields = editor.items.items, save = editor.buttons[0];
fields[1].value = 677268; fields[3].value = 677268;
fields[5].value = 'Correct annual amount'; save.handler();
assert.equal(pending.method,'POST'); assert.equal(pending.params.csrf_token,'TOKEN'); assert.equal(pending.params.snapshot,'SNAP');
assert.equal(pending.params.pr_amount,677268); assert.deepEqual(JSON.parse(pending.params.contracts),{'7':677268});
assert(save.disabled);
pending.callback({},false,{responseText:JSON.stringify({success:false,msg:'Stale data'})});
assert(!save.disabled && !editor.isDestroyed); assert.equal(alerts.at(-1)[1],'Stale data');
save.handler(); pending.callback({},true,{responseText:JSON.stringify({success:true,msg:'Saved'})});
assert(editor.isDestroyed); assert(pending.url.endsWith('/contractDetails.php'));
pending.callback({},true,{responseText:JSON.stringify({...overview,can_admin_edit:false})});
assert(!button.visible && button.disabled);
console.log('PASS: replacement button, admin access, PR/contract selection, snapshot save, retry and overview refresh');
