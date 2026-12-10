const fs=require('fs'),vm=require('vm'),assert=require('assert');
const source=fs.readFileSync(__dirname+'/../public/supplies/bi/js/ProcurementYearlySummary.js','utf8');
const elements={refreshYearlySummary:{disabled:false},yearlyWorklineFilter:{value:'2'},yearlyStatusFilters:{querySelectorAll:()=>[{value:'assigned',checked:true}]},yearlyWorklineContext:{},yearlySummaryTable:{}};
let requests=[],bad=false;
const context={el:id=>elements[id],window:{procurementLoadProgress:()=>({step:async(n,fn)=>fn&&fn(),finish(){}}),procurementReportFilters:{fill(){}}},groupRows:rows=>rows,render(){},encodeURIComponent,appliedWorkline:'',appliedStatuses:'',byYear:{},fundRows:[],statusRows:[],loaded:false,fetch:async url=>{requests.push(url);return {ok:true,json:async()=>bad?{data:[],funds:[]}:{data:[{year_th:2570,total_pr:2}],funds:[{amount:100}],status_totals:[{total_pr:2}],worklines:[{id:2,label:'Line 2'}]}};}};
vm.createContext(context);vm.runInContext(source.slice(source.indexOf('  async function load()'),source.indexOf('  var currentFiscalMonth')),context);
(async()=>{
 await context.load();assert(new URL(requests[0],'https://example.test').searchParams.get('workline_id')==='2');assert.equal(context.appliedWorkline,'2');assert(elements.yearlyWorklineContext.textContent.includes('Line 2'));
 const old=context.fundRows;elements.yearlyWorklineFilter.value='3';bad=true;await context.load();assert.equal(context.appliedWorkline,'2');assert.equal(context.fundRows,old,'Failed response must not mix workline funding data');assert.equal(elements.yearlyWorklineFilter.disabled,false);
 elements.refreshYearlySummary.disabled=true;await context.load();assert.equal(requests.length,2);
 console.log('PASS: yearly workline request/snapshot, labels, failure consistency and disabled controls');
})().catch(e=>{console.error(e);process.exitCode=1;});
