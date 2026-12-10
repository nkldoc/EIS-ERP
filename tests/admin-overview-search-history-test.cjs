const fs=require('fs'),vm=require('vm'),assert=require('assert');
const source=fs.readFileSync(__dirname+'/../public/supplies/sp/tor/adminOverviewSearch.js','utf8');
const storage=new Map();
function open(user=7,broken=false){
    let combos=[],grid,queries=[],alerts=[];
    const Ext={session:{user_id:user},decode:JSON.parse,encode:JSON.stringify,each:(a,f)=>a.forEach(f),util:{Format:{htmlEncode:v=>v}},
        form:{ComboBox:function(c){Object.assign(this,c);this.getValue=()=>this.value;this.getRawValue=()=>this.value;
            this.setValue=v=>this.value=v;this.focus=()=>{};this.collapse=()=>this.expanded=false;this.isExpanded=()=>!!this.expanded;
            this.doQuery=(query,all)=>{this.expanded=true;this.lastQuery=query;this.all=all;};combos.push(this);}},
        data:{JsonStore:function(c){Object.assign(this,c);this.loadData=rows=>this.rows=rows;this.load=c=>queries.push(c);}},
        grid:{GridPanel:function(c){grid=c;},RowSelectionModel:function(){}},Viewport:function(){},Msg:{alert:(...a)=>alerts.push(a)}};
    const localStorage={getItem:k=>{if(broken)throw Error();return storage.get(k)||null;},setItem:(k,v)=>{if(broken)throw Error();storage.set(k,v);}};
    vm.runInNewContext(source,{Ext,window:{localStorage}});Ext.openAdminOverviewSearch();
    return{type:combos[0],keyword:combos[1],queries,alerts,search:grid.tbar.find(b=>b.text==='ค้นหา').handler,
        history:grid.tbar.find(b=>b.tooltip).handler};
}
let ui=open();ui.history();assert.equal(ui.alerts.length,1);
ui.keyword.value='   ';ui.search();assert.equal(ui.queries.length,0);
for(let i=0;i<12;i++){ui.keyword.value='DOC'+i;ui.search();}
assert.equal(ui.keyword.store.rows.length,10);assert.equal(ui.keyword.store.rows[0].keyword,'DOC11');
assert.equal(ui.keyword.store.rows[9].keyword,'DOC2');
ui.keyword.value=' doc5 ';ui.search();assert.equal(ui.keyword.store.rows[0].keyword,'doc5');
assert.equal(ui.keyword.store.rows.filter(r=>r.keyword.toLowerCase()==='doc5').length,1);
ui.type.value='contract';ui.keyword.value='doc5';ui.search();
assert.equal(ui.keyword.store.rows.filter(r=>r.keyword.toLowerCase()==='doc5').length,2);
ui=open();assert.equal(ui.keyword.store.rows[0].type,'contract');
ui.history();assert(ui.keyword.expanded&&ui.keyword.all);assert.equal(ui.keyword.lastQuery,'');
const remembered=ui.keyword.store.rows[0];ui.keyword.setValue(remembered.keyword);
ui.keyword.listeners.select(ui.keyword,{get:k=>remembered[k]});assert.equal(ui.type.value,'contract');
ui.search();assert.equal(ui.queries[0].params.type,'contract');assert.equal(ui.queries[0].params.keyword,'doc5');
assert.equal(open(8).keyword.store.rows.length,0,'History must be scoped to user');
ui=open(7,true);ui.keyword.value='TEST';ui.search();assert.equal(ui.queries.length,1,'Disabled storage must not block search');
storage.set('supplies.adminOverviewSearch.history.7','{"invalid":true}');assert.equal(open().keyword.store.rows.length,0);
storage.set('supplies.adminOverviewSearch.history.7','[{"type":"unknown","keyword":"BAD"},{"type":"pr","keyword":"OK"}]');
assert.equal(open().keyword.store.rows.length,1);
assert(source.includes('{keyword:htmlEncode}'));
console.log('PASS: ten recent searches, recency/dedup, type restoration, user isolation, history icon, malformed/disabled storage');
