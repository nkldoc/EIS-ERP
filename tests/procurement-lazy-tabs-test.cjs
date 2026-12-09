const fs=require('fs'),vm=require('vm'),assert=require('assert');
const source=fs.readFileSync('public/supplies/bi/js/ProcurementProgressDashboard.js','utf8');
const elements={},requests=[],calls=[];
const context={hasData:true,dataVersion:1,contractLoadedVersion:-1,contractRequest:null,activeTab:'kpi',
  appliedReport:{from:'2570',to:'2570'},allRows:[{tor_id:1}],filteredRows:[],window:{},
  el:id=>elements[id]||(elements[id]={hidden:false,textContent:'',closest:()=>true}),
  fetch:url=>new Promise((resolve,reject)=>requests.push({url,resolve,reject})),
  applyFilters(){calls.push('filter');context.filteredRows=context.allRows;context.render();},
  renderMetrics(){calls.push('metrics');},renderKpi(){calls.push('kpi');},renderWarnings(){calls.push('calendar');},
  renderPersonal(){calls.push('personal');},renderPipeline(){calls.push('pipeline');},renderContractReports(){calls.push('contract');},
  renderDimensionTable(){},renderDimensionChart(){},renderSankey(){},renderStatus(){},renderCrossReports(){},renderDetails(){},console};
vm.createContext(context);vm.runInContext(source.slice(source.indexOf('  function setContractState('),source.indexOf('  function currentFiscalYear(')),context);
const settle=()=>new Promise(resolve=>setImmediate(resolve));
const respond=(index,rows)=>requests[index].resolve({ok:true,json:async()=>({success:true,data:rows})});
(async()=>{
  context.render();assert(calls.includes('kpi'));assert(!calls.includes('contract'));assert.equal(requests.length,0);
  context.activeTab='contract';context.render();context.render();assert.equal(requests.length,1);
  assert(requests[0].url.includes('view=contract'));assert(elements.contractReportContent.hidden);
  respond(0,[{tor_id:1,period_contracts:[{id:9}],financial_contracts:[{id:10}]}]);await settle();
  assert.equal(context.allRows[0].period_contracts[0].id,9);assert(!elements.contractReportContent.hidden);
  context.render();assert.equal(requests.length,1,'Reopening tab uses current loaded details');
  context.resetReportDetails();context.hasData=true;context.render();assert.equal(requests.length,2);
  context.resetReportDetails();context.allRows=[{tor_id:2}];context.hasData=true;context.render();assert.equal(requests.length,3);
  respond(1,[{tor_id:2,period_contracts:[{id:'stale'}]}]);await settle();assert(!context.allRows[0].period_contracts,'Old response must not merge after refresh');
  requests[2].reject(new Error('offline'));await settle();assert(!elements.retryContractLoad.hidden);assert(elements.contractReportContent.hidden);
  context.render();assert.equal(requests.length,4);respond(3,[{tor_id:2,period_contracts:[],financial_contracts:[]}]);await settle();
  assert.equal(context.contractLoadedVersion,context.dataVersion);
  const yearly=fs.readFileSync('public/supplies/bi/js/ProcurementYearlySummary.js','utf8');
  assert(!/\n  load\(\);\s*\}\)\(\);/.test(yearly),'Yearly report must not load at startup');
  console.log('PASS: visible-tab rendering, deferred finance, request deduplication, stale refresh rejection and retry');
})().catch(error=>{console.error(error);process.exitCode=1;});
