const fs=require('fs'),vm=require('vm'),assert=require('assert');
class Node{constructor(text=''){this.textContent=text;this.children=[];this.dataset={};this.events={};this.value='';this.hidden=false;this.style={};}get cells(){return this.children;}append(...items){this.children.push(...items);}prepend(...items){this.children.unshift(...items);}before(node){this.toolbar=node;}setAttribute(k,v){this[k]=v;}addEventListener(k,fn){this.events[k]=fn;}}
const wrapper=new Node(),head=new Node();head.append(...['PR','เลขสัญญา'].map(s=>new Node(s)));
const table=new Node();table.tHead={rows:[head]};table.closest=()=>wrapper;
const body=new Node();body.closest=()=>table;
const records=[{row:{tor_id:1,workline_id:2,workline_name:'Line 2',method_id:11,method_name:'A'}},{row:{tor_id:2,workline_id:2,workline_name:'Line 2',method_id:12,method_name:'B'}},{row:{tor_id:3,workline_id:0,method_id:0}}];
records.forEach((r,i)=>{const tr=new Node();tr.append(new Node('PR'+(i+1)),new Node('PO'+(i+1)));body.append(tr);});
const context={window:{},document:{getElementById:()=>body,createElement:()=>new Node()}};vm.createContext(context);
for(const name of ['ProcurementReportFilters.js','ProcurementDetailTools.js'])vm.runInContext(fs.readFileSync(__dirname+'/../public/supplies/bi/js/'+name,'utf8'),context);
let visible;const api=context.window.procurementDetailTools;api.attach('rows',records,rows=>visible=rows);
assert.equal(head.cells.length,4);assert.equal(body.children[0].cells.length,4);assert.equal(body.children[0].cells[2].textContent,'Line 2');
const scope=wrapper.toolbar.children[0],line=scope.children[0].children[1],method=scope.children[1].children[1];
line.value='2';line.events.change();assert.equal(visible.length,2);
method.value='11';method.events.change();assert.equal(visible.length,1);assert.equal(visible[0].row.tor_id,1);
line.value='0';method.value='0';line.events.change();assert.equal(visible[0].row.tor_id,3);
wrapper.toolbar.children[2].events.click();assert.equal(visible.length,3);
api.attach('rows',records,rows=>visible=rows);assert.equal(head.cells.length,4);assert.equal(body.children[0].cells.length,4);
console.log('PASS: consistent metadata columns, workline+method dropdowns for nested contract rows, unknown IDs, clear and reopen');
