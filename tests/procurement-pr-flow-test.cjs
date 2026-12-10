const fs=require('fs'),vm=require('vm'),assert=require('assert');
const source=fs.readFileSync(__dirname+'/../public/supplies/bi/js/ProcurementPrFlow.js','utf8');
const elements={prFlowBoard:{dataset:{},addEventListener(event,fn){this.click=fn;}},prFlowPath:{},resetPrFlow:{addEventListener(event,fn){this.click=fn;}}};
['prFlowWorklineFilter','prFlowMethodFilter'].forEach(id=>{elements[id]={value:'',selectedOptions:[{textContent:'Selected'}],addEventListener(event,fn){this.change=fn;}};});
const context={window:{},document:{getElementById:id=>elements[id]}};
vm.createContext(context);vm.runInContext(fs.readFileSync(__dirname+'/../public/supplies/bi/js/ProcurementReportFilters.js','utf8'),context);vm.runInContext(source,context);
const api=context.window.procurementPrFlow;
const rows=[
 {tor_id:1,plan_status:1,assigned_owner_id:7,status:'รอดำเนินการ',type:'วัสดุ'},
 {tor_id:2,plan_status:1,assigned_owner_id:0,status:'รอดำเนินการ',type:'วัสดุ'},
 {tor_id:3,plan_status:2,assigned_owner_id:7,status:'ตรวจรับ',type:'จ้าง'},
 {tor_id:4,plan_status:1,assigned_owner_id:7,i_type_bg:4,status:'ตรวจรับ',type:'ครุภัณฑ์'},
 {tor_id:5,plan_status:0,assigned_owner_id:0,status:'<script>',type:'วัสดุ'}
];
rows.forEach((r,i)=>Object.assign(r,{workline_id:[2,2,3,3,0][i],method_id:[11,12,11,12,0][i],workline_name:'Line '+[2,2,3,3,0][i],method_name:'Method '+[11,12,11,12,0][i]}));
const stage=r=>r.status,type=r=>r.type;
const model=api.model(rows.concat(rows[0]),'','',stage);
assert.equal(model.rows.length,5);assert.equal(model.groups.reduce((sum,g)=>sum+g.rows.length,0),5);
assert.equal(model.owners.reduce((sum,g)=>sum+g.rows.length,0),5);
assert.equal(model.statuses.reduce((sum,g)=>sum+g.rows.length,0),5);
assert.equal(model.groups.find(g=>g.key==='planned').rows.length,2,'Overlap must not be counted again as planned');
const branch=api.model(rows,'planned','assigned',stage);
assert.equal(branch.statuses.length,1);assert.equal(branch.statuses[0].rows[0].tor_id,1);
assert.equal(api.category({plan_status:2,overlap_status:'จองใช้ใบกัน'}),'overlap');
let opened;
api.render(rows,stage,type,(a,b,data,title)=>{opened={data,title};});
assert(elements.prFlowBoard.innerHTML.includes('&lt;script&gt;'));
assert(!elements.prFlowBoard.innerHTML.includes('<script>'));
function select(level,key){elements.prFlowBoard.click({target:{closest:selector=>selector==='[data-pr-flow-select]'?{getAttribute:name=>name==='data-pr-flow-select'?level:key}:null}});}
select('group','planned');select('owner','assigned');
assert(elements.prFlowPath.textContent.includes('ตามแผน → มอบหมายเจ้าหน้าที่แล้ว'));
const detailIndex=elements.prFlowBoard.innerHTML.match(/class="pr-flow-type" data-pr-flow-detail="(\d+)"/)[1];
elements.prFlowBoard.click({target:{closest:selector=>selector==='[data-pr-flow-detail]'?{getAttribute:()=>detailIndex}:null}});
assert.deepEqual(opened.data.map(r=>r.tor_id),[1]);
assert(opened.title.includes('วัสดุ'));assert(opened.title.includes('ตามแผน'));
elements.resetPrFlow.click();assert.equal(elements.prFlowPath.textContent,'PR ทั้งหมด');
assert.equal(elements.resetPrFlow.disabled,true);
api.render([],stage,type,()=>{});assert(elements.prFlowBoard.innerHTML.includes('ไม่พบ PR'));
api.render(rows,stage,type,(a,b,data,title)=>{opened={data,title};});
elements.prFlowWorklineFilter.value='2';elements.prFlowWorklineFilter.change();
elements.prFlowMethodFilter.value='11';elements.prFlowMethodFilter.change();
elements.prFlowBoard.click({target:{closest:selector=>selector==='[data-pr-flow-detail]'?{getAttribute:()=>0}:null}});
assert.deepEqual(opened.data.map(r=>r.tor_id),[1]);
elements.resetPrFlow.click();assert.equal(elements.prFlowWorklineFilter.value,'');assert.equal(elements.prFlowMethodFilter.value,'');
console.log('PASS: unique PRs, disjoint categories, totals, owner/status paths, drilldown, type filters, escaping, reset, empty data');
