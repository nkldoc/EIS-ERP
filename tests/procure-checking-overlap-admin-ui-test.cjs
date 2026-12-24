const assert = require('node:assert/strict');
const fs = require('node:fs');
const vm = require('node:vm');
const src = fs.readFileSync('public/procure/sp/tor/checking.js', 'utf8');
let config, reloads = 0;
function Store(c) { Object.assign(this, c); this.reload = () => reloads++; this.setBaseParam = (k,v) => this.baseParams[k]=v; }
function Component(c) { Object.assign(this,c); config=c; }
const Ext = {data:{JsonStore:Store},form:{NumberField:Component,TextField:Component},grid:{RowSelectionModel:Component,EditorGridPanel:Component,RowNumberer:Component},util:{Format:{number:v=>v}}};
const start=src.indexOf('Ext.gridEditMoneyOverlapfn =');
vm.runInNewContext(src.slice(start,src.indexOf('Ext.showFixDoubleReserveOverlap =',start)),{Ext,console});
const values={sp_check_period_hdr_id:7189,sp_tor_contract_id:8165,sp_tor_id:5170};
const grid=Ext.gridEditMoneyOverlapfn({get:k=>values[k]});
assert.equal(grid.store.baseParams.po_id,8165);
assert.equal(grid.store.baseParams.include_inactive,0);
const checkbox=grid.tbar.find(x=>x && x.xtype==='checkbox');
assert(checkbox);
checkbox.listeners.check(checkbox,true);
assert.equal(grid.store.baseParams.include_inactive,1);
checkbox.listeners.check(checkbox,false);
assert.equal(grid.store.baseParams.include_inactive,0);
assert.equal(reloads,2);
console.log('PASS: procure overlap toolbar toggles inactive records and reloads the contract store');

