const fs = require('fs'), vm = require('vm'), assert = require('assert');
let pending, windows = [], alerts = [];
function field(c) { Object.assign(this, c); this.getValue = () => this.value || ''; this.setValue = v => this.value = v;
    this.events = {}; this.on = (event,fn) => this.events[event] = fn; }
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
pending.callback({},true,{responseText:JSON.stringify(overview)});
function openBookingEditor(bookings) {
    button.handler();
    pending.callback({},true,{responseText:JSON.stringify({success:true,pr:overview.pr[0],contracts:overview.contracts,bookings,csrf_token:'TOKEN',snapshot:'SNAP2'})});
    return windows.at(-1);
}
const bookings=[{bg_reserve_money_id:20115,po_id:null,f_amt:419768,i_year:2026,dc_budget_type_id:49},
    {bg_reserve_money_id:20116,po_id:7,f_amt:419768,i_year:2026,dc_budget_type_id:49}];
const bookingEditor=openBookingEditor(bookings), bookingItems=bookingEditor.items.items;
bookingItems[1].value=677268;bookingItems[3].value=600000;
bookingItems[1].events.change();bookingItems[3].events.change();
const moneyFields=bookingItems.filter(f=>f.fieldLabel==='ยอดจอง PR'||f.fieldLabel==='ยอดจองสัญญา');
assert(moneyFields.every(f=>f.readOnly));assert.deepEqual(moneyFields.map(f=>f.getValue()),[677268,600000]);
bookingItems.find(f=>f.fieldLabel==='เหตุผล').value='Sync reservations';bookingEditor.buttons[0].handler();
assert.deepEqual(JSON.parse(pending.params.bookings),{'20115':677268,'20116':600000});
assert.equal(pending.params.snapshot,'SNAP2');
pending.callback({},true,{responseText:JSON.stringify({success:true,msg:'Saved'})});
const splitEditor=openBookingEditor([...bookings,{...bookings[1],bg_reserve_money_id:20117,f_amt:0}]);
const splitItems=splitEditor.items.items,splitFields=splitItems.filter(f=>f.fieldLabel==='ยอดจองสัญญา');
assert(splitFields.every(f=>!f.readOnly));splitFields[0].value=300000;splitFields[1].value=119768;
splitItems.find(f=>f.fieldLabel==='เหตุผล').value='Split funds';splitEditor.buttons[0].handler();
assert.deepEqual(JSON.parse(pending.params.bookings),{'20115':419768,'20116':300000,'20117':119768});
console.log('PASS: replacement button, admin access, PR/contract selection, snapshot save, retry and overview refresh');
console.log('PASS: single PR/PO reservations follow their own totals; multiple reservations retain editable allocations');
