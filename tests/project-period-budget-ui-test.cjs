const assert=require('node:assert/strict'),fs=require('node:fs'),vm=require('node:vm');
const source=fs.readFileSync(`public/${process.argv[2] === 'procure' ? 'procure' : 'supplies'}/sp/tor/project.js`,'utf8');
let amount='199,400.00',id=0,mode='save';
const rows=[{id:34,no:1,f_total_amt:'143,600.00'},{id:35,no:2,f_total_amt:'432,700.00'},{id:36,no:3,f_total_amt:'432,700.00'},{no:9998,f_total_amt:'<span>1208400</span>'}];
const Ext={getCmp:key=>({f_total_amtID:{getValue:()=>amount},hdr_periodID:{getValue:()=>id},copy_contract_dtl_id:{getValue:()=>({inputValue:mode})},'grid-periodID':{getStore:()=>({each:fn=>rows.forEach(data=>fn({get:key=>data[key]}))})}}[key]),util:{Format:{number:String}}};
vm.runInNewContext(source.slice(source.indexOf('Ext.projectPeriodBudgetMessage ='),source.indexOf('function win_hdr_period(')),{Ext});
const contract={get:()=> '1,208,400.00'};
assert.equal(Ext.projectPeriodBudgetMessage(contract),true);
amount='199400.01';assert.notEqual(Ext.projectPeriodBudgetMessage(contract),true);
id=34;amount='343000.00';assert.equal(Ext.projectPeriodBudgetMessage(contract),true);
mode='copy_period';assert.notEqual(Ext.projectPeriodBudgetMessage(contract),true);
id=36;mode='save';amount='632100.00';assert.equal(Ext.projectPeriodBudgetMessage(contract),true);
amount='632100.01';assert.notEqual(Ext.projectPeriodBudgetMessage(contract),true);
amount='-1';assert.notEqual(Ext.projectPeriodBudgetMessage(contract),true);
console.log('PASS: period typing validation, exact remainder, edit and copy totals');
if(process.argv[2]==='procure'){
  const getCmp=Ext.getCmp;let advance=true;
  Ext.getCmp=key=>key==='i_project_advance_payID'?{getValue:()=>advance}:getCmp(key);
  amount='9999999.00';assert.equal(Ext.projectPeriodBudgetMessage(contract),true);
  amount='-1';assert.notEqual(Ext.projectPeriodBudgetMessage(contract),true);
  amount='9999999.00';advance=false;assert.notEqual(Ext.projectPeriodBudgetMessage(contract),true);
  console.log('PASS: advance bypass and normal/invalid amount validation');
}
