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
const fundingSummary=rows.find(row=>row.no===9998);
fundingSummary.period_limit='1009100.00';
id=0;amount='100.00';assert.equal(Ext.projectPeriodBudgetMessage(contract),true);
amount='100.01';assert.notEqual(Ext.projectPeriodBudgetMessage(contract),true);
fundingSummary.period_limit='0.00';
amount='0.01';assert.notEqual(Ext.projectPeriodBudgetMessage(contract),true);
fundingSummary.period_limit='1208400.00';
console.log('PASS: period typing validation, exact remainder, edit and copy totals');
if(process.argv[2]==='procure'){
  const getCmp=Ext.getCmp;let advance=true;
  Ext.getCmp=key=>key==='i_project_advance_payID'?{getValue:()=>advance}:getCmp(key);
  amount='9999999.00';assert.equal(Ext.projectPeriodBudgetMessage(contract),true);
  amount='-1';assert.notEqual(Ext.projectPeriodBudgetMessage(contract),true);
  amount='9999999.00';advance=false;assert.notEqual(Ext.projectPeriodBudgetMessage(contract),true);
  console.log('PASS: advance bypass and normal/invalid amount validation');
}
// Existing over-allocation must show zero usable money, with the excess disclosed separately.
const oldGetCmp=Ext.getCmp;
let displayed='';
Ext.getCmp=key=>key==='project_period_availableID'?{setValue:value=>{displayed=value;}}:
  key==='i_project_advance_payID'?{getValue:()=>false}:oldGetCmp(key);
rows.splice(0,rows.length,
  {id:1,no:1,f_total_amt:'4719050.00'},
  {id:2,no:2,f_total_amt:'5329900.00'},
  {id:3,no:3,f_total_amt:'5329900.00'},
  {id:4,no:4,f_total_amt:'2988150.00'},
  {no:9998,period_limit:'14187950.00'});
id=4;mode='save';amount='2988150.00';
assert.notEqual(Ext.projectPeriodBudgetMessage(contract),true);
assert(!displayed.includes('-'),'Never show a negative usable balance');
assert(displayed.includes('4179050'),'Disclose the existing excess instead of hiding it');
assert(displayed.includes('0'),'Edit limit is zero when other periods already exceed funding');
amount='-1';assert.notEqual(Ext.projectPeriodBudgetMessage(contract),true);
console.log('PASS: existing over-allocation has zero usable balance and rejects negative/overfunded input');
rows[0].period_annual_paid='4179050.00';
rows[0].period_funding_used='540000.00';
id=1;amount='4719050.00';
assert.equal(Ext.projectPeriodBudgetMessage(contract),true,'Keep the paid part of an edited period out of overlap usage');
amount='4719050.01';
assert.notEqual(Ext.projectPeriodBudgetMessage(contract),true);
id=0;amount='0.00';
assert.equal(Ext.projectPeriodBudgetMessage(contract),true,'The screenshot balances after excluding completed annual payment');
assert(!displayed.includes('4179050'),'Completed annual payment is not reported as an overrun');
amount='0.01';assert.notEqual(Ext.projectPeriodBudgetMessage(contract),true);
console.log('PASS: partial annual disbursement is excluded, preserving unpaid portion and edit allowance');
// Current-year child contract: no reservation yet, capacity comes from its contract.
rows.splice(0,rows.length,
  {id:46,no:1,f_total_amt:'567000.00',period_funding_used:'567000.00'},
  {no:9998,period_limit:'9387000.00'});
id=46;mode='save';amount='567000.00';
assert.equal(Ext.projectPeriodBudgetMessage(contract),true);
assert(displayed.includes('9387000'),'Editing can use the full current-year child contract amount');
amount='9387000.00';assert.equal(Ext.projectPeriodBudgetMessage(contract),true);
amount='9387000.01';assert.notEqual(Ext.projectPeriodBudgetMessage(contract),true);
id=0;amount='8820000.00';assert.equal(Ext.projectPeriodBudgetMessage(contract),true);
amount='8820000.01';assert.notEqual(Ext.projectPeriodBudgetMessage(contract),true);
console.log('PASS: 9,387,000 annual contract ceiling, edit allowance and remaining capacity');
