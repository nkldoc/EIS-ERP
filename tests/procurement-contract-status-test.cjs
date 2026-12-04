const fs=require('fs'),vm=require('vm'),assert=require('assert');
const source=fs.readFileSync(__dirname+'/../public/supplies/bi/js/ProcurementProgressDashboard.js','utf8');
const context={window:{}};vm.createContext(context);
vm.runInContext(source.slice(source.indexOf('  function stage('),source.indexOf('  function applyFilters(')),context);
const cases=[
 [{current_progress:'จัดทำสัญญา (ยังไม่จัดทำงวด)'},'บริหารสัญญา'],
 [{current_progress:'บริหารสัญญา/งวด'},'บริหารสัญญา'],
 [{current_progress:' บริหารสัญญา / งวด '},'บริหารสัญญา'],
 [{current_progress:'จัดทำสัญญา(ยังไม่จัดทำงวด)'},'บริหารสัญญา'],
 [{period_total:2},'บริหารสัญญา'],
 [{current_progress:'บริหารสัญญา'},'บริหารสัญญา'],
 [{period_total:2,arrival_total:1},'รับของ'],
 [{period_total:2,inspection_total:1},'ตรวจรับ'],
 [{period_total:2,billing_total:1},'ขอเบิกจ่าย'],
 [{period_total:2,is_completed:1},'เบิกจ่ายสมบูรณ์'],
 [{current_progress:'รอดำเนินการ'},'รอดำเนินการ']
];
cases.forEach(([row,expected])=>assert.equal(context.stage(row),expected));
vm.runInContext(fs.readFileSync(__dirname+'/../public/supplies/bi/js/ProcurementPrFlow.js','utf8'),context);
const rows=cases.slice(0,7).map(([r],index)=>Object.assign({tor_id:index+1,plan_status:1,assigned_owner_id:1},r));
const model=context.window.procurementPrFlow.model(rows,'','',context.stage);
assert.equal(model.statuses.find(s=>s.label==='บริหารสัญญา').rows.length,6);
assert.equal(model.statuses.length,2);assert.equal(model.rows.length,7);
const rawModel=context.window.procurementPrFlow.model(rows,'','',r=>r.current_progress||context.stage(r));
assert.equal(rawModel.statuses.find(s=>s.label==='บริหารสัญญา').rows.length,6);
const procure=fs.readFileSync(__dirname+'/../public/procure/bi/js/ProcurementProgressDashboard.js','utf8');
vm.runInContext(procure.slice(procure.indexOf('  function stage('),procure.indexOf('  function applyFilters(')),context);
cases.forEach(([row,expected])=>assert.equal(context.stage(row),expected));
console.log('PASS: merged contract statuses, one flow group, unchanged receipt/inspection/payment precedence and PR counts');
