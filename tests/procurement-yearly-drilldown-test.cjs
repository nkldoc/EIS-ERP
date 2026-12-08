const fs=require('fs'),vm=require('vm'),assert=require('assert');
function element(){return {value:'',hidden:false,children:[],events:{},addEventListener(name,fn){this.events[name]=fn;},scrollIntoView(){}};}
const ids=['yearlyWorklineSummary','yearlyPrDetailPanel','yearlyDrilldownCount','yearlyDetailTotalCount','yearlyDetailTotalAmount','yearlyPrResultCount','exportYearlyPrDetails','showAllYearlyPrs','yearlyPrNoResults','resetYearlyPrFilters','backToYearlyWorklines','yearlyDrilldown','yearlySelectedScope'];
const elements=Object.fromEntries(ids.map(id=>[id,element()]));
const fields=['pr','title','item','employee','all'].map(key=>Object.assign(element(),{getAttribute:()=>key}));
const rows=[
 {tor_id:1,c_code:'PR1',c_name:'เครื่องมือ',item_names:['Syringe'],sp_emp:'Alice',workline_id:2,dc_department:'จัดซื้อ 1',workline_head:'Head',method_id:11,method_name:'A',f_amt:100},
 {tor_id:2,c_code:'PR2',c_name:'เครื่องมือ',item_names:['Needle'],sp_emp:'Bob',workline_id:2,dc_department:'จัดซื้อ 1',method_id:11,method_name:'A',f_amt:200},
 {tor_id:3,c_code:'PR3',c_name:'งานจ้าง',item_names:['Service'],sp_emp:'Alice',workline_id:2,dc_department:'จัดซื้อ 1',method_id:12,method_name:'B',f_amt:300},
 {tor_id:4,c_code:'PR4',c_name:'อื่น',sp_emp:'Bob',workline_id:3,dc_department:'จัดซื้อ 2',method_id:11,method_name:'A',f_amt:400},
 {tor_id:5,c_code:'PR5',c_name:'ไม่ระบุ',method_id:0,f_amt:500}
];
const input=rows.concat(rows[0]);elements.prTableBody=element();elements.prTableBody.children=input.map(()=>element());
const worksheets=[];
const context={window:{},document:{getElementById:id=>elements[id],querySelectorAll:()=>fields},setTimeout:fn=>{fn();return 1;},clearTimeout(){},XLSX:{utils:{book_new:()=>({}),aoa_to_sheet:rows=>{worksheets.push(rows);return {'!ref':'A1:O2'};},book_append_sheet(){},encode_cell:()=>''},writeFile(){}}};
vm.createContext(context);vm.runInContext(fs.readFileSync(__dirname+'/../public/supplies/bi/js/ProcurementYearlyDrilldown.js','utf8'),context);
const api=context.window.procurementYearlyDrilldown,model=api.model(input,{});
assert.equal(model.rows.length,5);assert.equal(model.amount,1500);
assert.equal(model.groups.reduce((sum,g)=>sum+g.rows.length,0),5);
assert.equal(model.groups.reduce((sum,g)=>sum+Array.from(g.methods.values()).reduce((n,m)=>n+m.rows.length,0),0),5);
assert.equal(model.groups.at(-1).name,'ยังไม่ระบุสายงาน');
assert.equal(api.model(rows,{title:'เครื่องมือ',employee:'alice',item:'syringe'}).rows.length,1);
assert.equal(api.model(rows,{title:'Syringe'}).rows.length,0,'Title and line-item filters have separate meanings');
assert.equal(api.model(rows,{workline:'2',method:'11'}).rows.length,2);
assert.equal(api.model(rows,{workline:'0',method:'0'}).rows.length,1);
assert.equal(api.model(rows,{workline:'3',method:'12'}).rows.length,0);
api.mount(input);assert(elements.yearlyPrDetailPanel.hidden);
function click(scope){elements.yearlyWorklineSummary.events.click({target:{closest:()=>({getAttribute:()=>String(scope)})}});}
function visibleIds(){return input.filter((r,i)=>!elements.prTableBody.children[i].hidden).map(r=>r.tor_id);}
click(0);assert.deepEqual(visibleIds(),[1,2,3]);assert(!elements.yearlyPrDetailPanel.hidden);
click(1);assert.deepEqual(visibleIds(),[1,2]);
fields[3].value='Alice';fields[3].events.input();assert.deepEqual(visibleIds(),[1]);
api.exportVisible();assert.equal(worksheets[0].length,2);assert.equal(worksheets[0][1][0],'PR1');assert.equal(worksheets[0][1][2],'Syringe');assert.equal(worksheets[0][1][10],100);
fields[0].value='missing';fields[0].events.input();assert.equal(visibleIds().length,0);assert(elements.exportYearlyPrDetails.disabled);assert(!elements.yearlyPrNoResults.hidden);
elements.resetYearlyPrFilters.events.click();assert(elements.yearlyPrDetailPanel.hidden);
elements.showAllYearlyPrs.events.click();assert.deepEqual(visibleIds(),[1,2,3,4,5]);
assert(api.matches({document_records:[{inspection_code:'IR123'}]},{all:'ir123'}));
console.log('PASS: workline/method totals, unknown groups, PR/title/item/employee AND filters, drilldown, visible-only numeric export, no results/reset, duplicate PR protection');
