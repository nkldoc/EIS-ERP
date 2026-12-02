// Run: node tests/procure-report-entry-test.cjs (no database/browser).
const assert=require('node:assert/strict'),fs=require('node:fs'),path=require('node:path'),vm=require('node:vm');
const root=path.join(__dirname,'../public/procure');
const menu=fs.readFileSync(path.join(root,'js/Function.js'),'utf8');
const data=menu.match(/data:\s*(\[[\s\S]*?\n    \]),/)[1];
const reports=vm.runInNewContext(data);
assert.equal(reports.length,8);
for(const report of reports)assert(fs.existsSync(path.join(root,report.url)),`Missing report: ${report.url}`);
const script=fs.readFileSync(path.join(root,'bi/js/Yearly_PR_Performance_Summary.js'),'utf8');
const start=script.indexOf('    function renderTable('),end=script.indexOf('    /* ===== DOM Ready',start);
const body={innerHTML:'',querySelectorAll:()=>[]},context={document:{getElementById:()=>body}};
vm.createContext(context);vm.runInContext(script.slice(start,end),context);
context.renderTable([{year_th:2570,month_no:1,total_pr:5,cumulative_total:5},{year_th:2570,month_no:3,total_pr:7,cumulative_total:12}]);
assert(body.innerHTML.includes('>7</td>'),'Use monthly count with missing intermediate months');
assert(body.innerHTML.includes('>12</td></tr>'),'Year total equals 5 + 7');
console.log('Passed: original eight menu routes, sparse-month PR counts and yearly total');
