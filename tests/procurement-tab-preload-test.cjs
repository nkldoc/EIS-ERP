const fs=require('fs'),vm=require('vm'),assert=require('assert');
const ids={},buttons={},timers=[],intervals=new Map();
let now=1000,nextInterval=0;
function tick(ms){now+=ms;Array.from(intervals.values()).forEach(fn=>fn());}
class Node {
  constructor(){this.children=[];this.parts={};this.attrs={};this.hidden=false;this.textContent='';const classes=new Set();this.classList={add:(...v)=>v.forEach(x=>classes.add(x)),remove:(...v)=>v.forEach(x=>classes.delete(x)),toggle:(x,v)=>v?classes.add(x):classes.delete(x),contains:x=>classes.has(x)};}
  prepend(node){this.children.unshift(node);ids[node.id]=node;}
  appendChild(node){this.children.push(node);}
  setAttribute(key,value){this.attrs[key]=value;}
  removeAttribute(key){delete this.attrs[key];}
  querySelector(selector){if(selector==='.tab-load-badge')return this.children.find(node=>node.className==='tab-load-badge')||null;return this.parts[selector]||(this.parts[selector]=new Node());}
  click(){this.clicked=true;}
}
for(const id of ['overviewSection','contractTab','monthlyTab','kpiTab','calendarTab','personalTab','refreshButton','retryContractLoad','refreshYearlySummary'])ids[id]=new Node();
const window={};
const context={window,document:{getElementById:id=>ids[id],createElement:()=>new Node(),querySelector:selector=>{const tab=selector.match(/data-tab="([^"]+)"/)[1];return buttons[tab]||(buttons[tab]=new Node());}},performance:{now:()=>now},setInterval:fn=>{intervals.set(++nextInterval,fn);return nextInterval;},clearInterval:id=>intervals.delete(id),requestAnimationFrame:fn=>setImmediate(fn),setTimeout:(fn,delay)=>{if(delay>=1000)timers.push(fn);else setImmediate(fn);},console:{error(){}}};
vm.runInNewContext(fs.readFileSync('public/supplies/bi/js/ProcurementLoadProgress.js','utf8'),context);
(async()=>{
  const overview=window.procurementLoadProgress('Dashboard PR'),yearly=window.procurementLoadProgress('Yearly PR');
  overview.set(20,'fetch',true);assert(!('value' in ids['tabPreload-overview'].parts.progress.attrs));
  yearly.set(50,'yearly',false);assert.equal(ids['tabPreload-monthly'].parts.progress.value,50);
  tick(1200);assert(ids['tabPreload-overview'].parts.small.textContent.startsWith('1.2'));assert(ids['tabPreload-monthly'].parts.small.textContent.startsWith('1.2'));
  assert.equal(ids['tabPreload-monthly'].parts.progress.value,50,'Clock ticks do not advance progress');
  overview.finish();const frozen=ids['tabPreload-overview'].parts.small.textContent;tick(1000);assert.equal(ids['tabPreload-overview'].parts.small.textContent,frozen,'Finished clock freezes');assert.equal(ids['tabPreload-overview'].parts.progress.value,100);assert.equal(ids.monthlyTab.attrs['aria-busy'],'true','Other tabs remain loading');
  yearly.finish(new Error('offline'));assert(ids['tabPreload-monthly'].classList.contains('is-error'));assert(!ids['tabPreload-monthly'].parts.button.hidden);
  ids['tabPreload-monthly'].parts.button.onclick();assert(ids.refreshYearlySummary.clicked);
  const old=window.procurementLoadProgress('Contract PR');old.set(30,'old',false);
  tick(1300);const carried=ids['tabPreload-contract'].parts.small.textContent;const next=window.procurementLoadProgress('Contract PR');assert.equal(ids['tabPreload-contract'].parts.small.textContent,carried,'Rendering phase keeps elapsed network time');next.set(60,'new',false);old.finish();old.cancel();
  assert.equal(ids['tabPreload-contract'].parts.progress.value,60);assert(!ids['tabPreload-contract'].hidden);
  await window.procurementTabPreload.run('kpi',()=>{});assert.equal(ids['tabPreload-kpi'].parts.progress.value,100);
  await window.procurementTabPreload.run('calendar',()=>{throw new Error('draw failed');});assert(ids['tabPreload-calendar'].classList.contains('is-error'));
  ids['tabPreload-calendar'].parts.button.onclick();assert(ids.refreshButton.clicked);
  window.procurementTabPreload.wait('personal','waiting');assert.equal(ids.personalTab.attrs['aria-busy'],'true');
  const stale=window.procurementLoadProgress('Dashboard PR');stale.finish();const fresh=window.procurementLoadProgress('Dashboard PR');
  timers.forEach(fn=>fn());assert(!ids['tabPreload-overview'].hidden,'Old completion timer must not hide a new request');fresh.cancel();
  next.cancel();await window.procurementTabPreload.run('personal',()=>{});assert.equal(intervals.size,0,'All clocks stop on finish, error, replacement or cancel');
  console.log('PASS: per-tab progress, indeterminate network wait, independent completion, retries, stale tasks and all six tabs');
})().catch(error=>{console.error(error);process.exitCode=1;});
