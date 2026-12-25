const assert=require('node:assert/strict'),fs=require('node:fs'),vm=require('node:vm');
const source=fs.readFileSync('public/procure/sp/tor/checking.js','utf8');
let request,closed=0,reloaded=0,unmasked=0;
const Ext={Ajax:{request:options=>{request=options;}},decode:JSON.parse,
  getCmp:()=>({getEl:()=>({unmask(){unmasked++;}}),destroy(){closed++;}}),
  storeDtl:{reload(){reloaded++;}},Msg:{alert(){}}};
vm.runInNewContext(source.slice(0,source.indexOf('Ext.checkingYearFromDate =')),{Ext});
assert.equal(Ext.issueProjectAdvance({data:{id:12,i_project_advance_pay:0}}),false);
assert.equal(request,undefined,'Ordinary periods retain the booking flow');
assert.equal(Ext.issueProjectAdvance({data:{id:12,i_project_advance_pay:1,advance_issue_token:'token'}}),true);
assert.equal(request.url,'tor/api/mnCheckCode.php');
assert.equal(request.params.mode,'ISSUE_PROJECT_ADVANCE');
assert.equal(request.params.sp_check_period_hdr_id,12);
assert.equal(request.params.advance_issue_token,'token');
request.success({responseText:'{"success":false,"msg":"Rejected"}'});
assert.equal(closed,0);assert.equal(reloaded,0);
request.success({responseText:'{"success":"Success"}'});
assert.equal(closed,1);assert.equal(reloaded,1);assert.equal(unmasked,2);
assert(source.includes('if (record && record[0] && Ext.issueProjectAdvance(record[0])) return true;'));
assert(source.includes('if (Ext.issueProjectAdvance(rs)) return;'));
console.log('PASS: only stored advance periods request AP directly; failed issuance does not close the form');
