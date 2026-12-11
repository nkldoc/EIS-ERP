// Offline: verifies separate status request generation and clearly marked mock responses.
const assert = require('node:assert/strict');
const sim = require('../public/api-eis/procure/account/status-simulator.js');
const source = {data:[{pr_id:2401, po_id:922, chk_id:942, c_arrive_code:'ERP01', responsible_email:'private@example.org', f_total:123}]};
const query = sim.references(source);
assert.deepEqual(query, {data:[{pr_id:2401,po_id:922,chk_id:942,c_arrive_code:'ERP01'}]});
const codes = ['PROCESSING','IR_ISSUED','INSPECTION_ISSUED','WITHDRAWAL_CREATED'];
for (let step=0; step<4; step++) {
  const result = sim.simulate(query,step), row = result.data[0];
  assert.equal(result.simulation,true);
  assert.equal(result.request_id,'SIMULATION-ONLY');
  assert.equal(row.status.code,codes[step]);
  assert.equal(Boolean(row.records[0].ir_no),step>=1);
  assert.equal(Boolean(row.records[0].ap_no),step>=2);
  assert.equal(Boolean(row.records[0].d_no),step>=3);
}
assert.equal(sim.simulate({data:[...source.data,...source.data]},1).total,2);
assert.equal(sim.references({data:[{pr_id:'001',po_id:'2',chk_id:'3'}]}).data[0].pr_id,'001');
for (const payload of [{data:[]},{data:[{}]},{data:Array(101).fill(source.data[0])},
  {data:[{...source.data[0],chk_id:-1}]},{data:[{...source.data[0],po_id:Number.MAX_SAFE_INTEGER+1}]}]) assert.throws(()=>sim.references(payload));
assert.throws(()=>sim.simulate(query,4));
console.log('PASS: status-only references, four mock stages, explicit mock marker, multiple rows and invalid input.');
