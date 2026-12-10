const fs=require('fs'),vm=require('vm'),assert=require('assert');
class Node {
 constructor(text=''){this.textContent=text;this.children=[];this.dataset={};this.events={};this.value='';this.hidden=false;this.style={};}
 append(...nodes){this.children.push(...nodes);}
 prepend(...nodes){this.children.unshift(...nodes);}
 before(node){this.toolbar=node;}
 setAttribute(name,value){this[name]=value;}
 addEventListener(name,fn){this.events[name]=fn;}
}
const wrapper=new Node(),table=new Node();table.closest=()=>wrapper;
table.tHead={rows:[{cells:['เลข PR','เจ้าหน้าที่','เลขรับของ'].map(x=>new Node(x))}]};
const body=new Node();body.closest=()=>table;
const data=[{tor_id:1},{tor_id:2},{tor_id:3}];
body.children=[['PR1','สมชาย','IR001'],['PR2','สมหญิง','IR002'],['PR3','สมชาย','IR003']].map(cells=>{const tr=new Node();tr.cells=cells.map(x=>new Node(x));return tr;});
const worksheets=[];
const context={window:{},document:{getElementById:()=>body,createElement:()=>new Node()},XLSX:{utils:{book_new:()=>({}),aoa_to_sheet:rows=>{worksheets.push(rows);return {'!ref':'A1:C2'};},book_append_sheet(){}},writeFile(){}}};
vm.createContext(context);vm.runInContext(fs.readFileSync(__dirname+'/../public/supplies/bi/js/ProcurementDetailTools.js','utf8'),context);
const tools=context.window.procurementDetailTools;
assert(tools.matches(['PR1','IR001'],'ir001',{}));
assert(!tools.matches(['PR1','IR001'],'pr1',{1:'other'}));
const row={contract_code:'C1',document_records:[
 {sp_tor_contract_id:1,contract_code:'C1',sp_tor_hdr_period_id:10,i_period:1,arrival_code:'IR1',inspection_code:'CHK1',debt_code:'AP1'},
 {sp_tor_contract_id:1,contract_code:'C1',sp_tor_hdr_period_id:10,i_period:1,arrival_code:'IR1',inspection_code:'CHK1',debt_code:'AP1'},
 {sp_tor_contract_id:2,contract_code:'C2',sp_tor_hdr_period_id:20,i_period:1,arrival_code:'IR2',inspection_code:'CHK2'}]};
assert.equal(tools.values(row)[0],'C1\nC2');assert.equal(tools.values(row,1)[2],'IR1');
assert(!tools.values(row,1).join(' ').includes('IR2'),'Contract-specific references must not include another contract');
assert(tools.values(row)[1].includes('#10'));assert(tools.values(row)[3].includes('AP1'));
let visible;
tools.attach('rows',data,rows=>visible=rows);
assert.equal(visible.length,3);
const toolbar=wrapper.toolbar,search=toolbar.children[1],clear=toolbar.children[2],grid=toolbar.children[4].children[1];
search.value='IR00';search.events.input();
const owner=grid.children[1].children[1];owner.value='สมชาย';owner.events.input();
assert.equal(visible.length,2);assert(body.children[1].hidden);
const code=grid.children[2].children[1];code.value='003';code.events.input();
assert.deepEqual(Array.from(visible,x=>x.tor_id),[3]);
tools.exportVisible('rows');assert.equal(worksheets[0].length,2);assert.equal(worksheets[0][1][0],'PR3');
search.value='missing';search.events.input();assert.equal(visible.length,0);
clear.events.click();assert.equal(visible.length,3);assert(body.children.every(tr=>!tr.hidden));
tools.attach('rows',data,rows=>visible=rows);assert.equal(wrapper.toolbar,toolbar,'Do not duplicate search controls on reopening');
console.log('PASS: global and per-column AND search, visible-only export, reset/reopen, grouped document references, contract isolation');
