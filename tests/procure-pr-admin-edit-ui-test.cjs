const fs=require('fs'),vm=require('vm'),assert=require('assert');
const source=fs.readFileSync('public/procure/sp/tor/regTor_1.js','utf8');
const helper=source.slice(source.indexOf('Ext.isPrFormAdmin ='),source.indexOf('Ext.applyOwnerName ='));
const start=source.indexOf('          if (statusx == "edit" && !Ext.isPrFormAdmin())');
const end=source.indexOf('          if (statusx == "add")',start);
const modeStart=source.indexOf('      if (Ext.selectRow.get("tor_status_id") > 0)');
const modeEnd=source.indexOf("      // if (Ext.selectRow.get('i_type_bg')",modeStart);
function run(session) {
  const fields={};
  const get=id=>fields[id]||(fields[id]={hidden:false,readOnly:false,disabled:false,
    hide(){this.hidden=true},show(){this.hidden=false},setVisible(v){this.hidden=!v},
    setReadOnly(v){this.readOnly=v},setDisabled(v){this.disabled=v}});
  const data={tor_status_id:1,c_code:'PR1',bg_reserve_money1_id:10,bg_reserve_money2_id:11,bg_reserve_money3_id:12};
  const Ext={session,cost_main:{baseParams:{type:'dc_cost'}},selectRow:{data,get:k=>data[k]},getCmp:get};
  vm.runInNewContext(helper+source.slice(start,end)+source.slice(modeStart,modeEnd),{Ext,statusx:'edit'});
  return {Ext,get};
}
for(const session of [{user_id:'1'},{user_id:20,i_level:'1'}]) {
  const {get}=run(session);
  assert(!get('buSaveSubID').hidden);assert(!get('updateBuID').hidden);
  assert(get('modesubdelID').hidden);
  for(const id of ['i_type_bgID','dc_cost2_idID','i_yearID','po_expense_id_ID','f_bg_amt[0]ID','f_totalID']) assert(!get(id).readOnly);
  assert(!get('i_pr_type[0]ID').disabled);
}
for(const session of [{user_id:20,i_level:0},{}, {user_id:20,dc_center_user:1}]) {
  const {get}=run(session);
  assert(get('buSaveSubID').hidden);assert(get('updateBuID').hidden);
  assert(get('i_type_bgID').readOnly);assert(get('f_totalID').readOnly);
}
console.log('PASS: admin can edit submitted PR; regular users retain locks; submitted deletion remains hidden');
