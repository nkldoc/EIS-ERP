const fs=require('fs'),vm=require('vm'),assert=require('assert');
const Ext={};vm.runInNewContext(fs.readFileSync('public/supplies/sp/tor/prMenuReturnHighlight.js','utf8'),{Ext});
let renderer,legacyCalls=0,refreshes=0,layouts=0;
const added=[],legacy=function(value,meta,record){legacyCalls++;assert.equal(this,'context');meta.attr='legacy';return 'original:'+value;};
const model={findColumnIndex:field=>field==='c_codeStatus'?2:-1,getRenderer:()=>legacy,setRenderer:(index,fn)=>{assert.equal(index,2);renderer=fn;}};
const grid={getColumnModel:()=>model,getTopToolbar:()=>({add:(...items)=>added.push(...items),doLayout:()=>layouts++}),getView:()=>({refresh:()=>refreshes++})};
Ext.prMenuReturnHighlight.attach(grid);
const html='<span data-pr-menu-transfer="1"><b style="color:#7c3aed">PR41</b>[ย้ายจาก ST0003]</span>';
assert.equal(renderer(html,{},{}),html);assert.equal(legacyCalls,0);
const meta={};assert.equal(renderer.call('context','normal',meta,{}),'original:normal');assert.equal(meta.attr,'legacy');assert.equal(legacyCalls,1);
assert.equal(added.length,2);assert.equal(layouts,1);assert.equal(refreshes,1);
for(const text of ['ดำ: งานปกติ','ม่วง: ย้าย/ย้อนเมนู','แดง: ส่งแก้ไข','ชี้ดูต้นทาง'])assert(added[1].text.includes(text));
Ext.prMenuReturnHighlight.attach(grid);assert.equal(added.length,2); // no duplicate legend
Ext.prMenuReturnHighlight.attach(null);
Ext.prMenuReturnHighlight.attach({getColumnModel:()=>({findColumnIndex:()=>-1})}); // unrelated grid
const page=fs.readFileSync('public/supplies/sp/pageStatus.php','utf8');
assert(page.indexOf('./tor/prMenuReturnHighlight.js?')<page.indexOf('./tor/pageStatus.js?'));
assert(fs.readFileSync('public/supplies/sp/tor/pageStatus.js','utf8').includes('Ext.prMenuReturnHighlight.attach(Ext.getCmp("tabpanel1"))'));
console.log('PASS: transfer color renderer, unchanged legacy rendering, color legend, idempotent attach and page wiring');
