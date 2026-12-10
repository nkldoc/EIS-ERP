const fs=require('fs'),vm=require('vm'),assert=require('assert');
const source=fs.readFileSync(__dirname+'/../public/supplies/bi/js/ProcurementYearlySummary.js','utf8');
const context={appliedStatuses:'assigned',num:v=>String(v)};
vm.createContext(context);vm.runInContext(source.slice(source.indexOf('  function detailLink('),source.indexOf('  function periodCount(')),context);
function url(month,count=10){const html=context.detailLink(2570,month,count);const match=html.match(/href="([^"]+)"/);return match?new URL(match[1],'https://example.test/'):null;}
let link=url(1);assert.equal(link.searchParams.get('view'),'workline');assert.equal(link.searchParams.get('yearEn'),'2027');assert.equal(link.searchParams.get('year'),'2569');assert.equal(link.searchParams.get('month'),'10');assert.equal(link.searchParams.get('assignment_status'),'assigned');
link=url([1,2]);assert.equal(link.searchParams.get('fiscal_months'),'1,2');
link=url(Array.from({length:12},(_,i)=>i+1));assert.equal(link.searchParams.get('all_months'),'1');
link=url(13);assert.equal(link.searchParams.get('month'),'0');assert.equal(link.searchParams.get('yearEn'),'2027');
assert.equal(url(1,0),null);
context.appliedWorkline='2';
assert.equal(url(1).searchParams.get('workline_id'),'2');
assert.equal(url([1,2]).searchParams.get('workline_id'),'2');
assert.equal(url(Array.from({length:12},(_,i)=>i+1)).searchParams.get('workline_id'),'2');
context.appliedWorkline='0';assert.equal(url(13).searchParams.get('workline_id'),'0');
console.log('PASS: yearly drilldown preserves fiscal year/month/status selections, multi-month/all-month context, unknown month, non-clickable zero');
