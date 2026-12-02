// Offline regression: reads fixtures only; no database or API requests.
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const XLSX = require('../public/procure/bi/lib/xlsx.full.min.js');
const core = require('../public/api-eis/procure/account/simulator-core.js');
const fields = require('../public/api-eis/procure/account/simulator-schema.js');
const root = path.join(__dirname, '../public/api-eis/procure/dataSample');
const folder = fs.readdirSync(root).find(name => fs.existsSync(path.join(root, name, 'eis_EIS70000301.xlsx')));
const expected = JSON.parse(fs.readFileSync(path.join(root, folder, 'eis_data_chk302.json'), 'utf8'));
const actual = core.fromWorkbook(XLSX.read(fs.readFileSync(path.join(root, folder, 'eis_EIS70000301.xlsx')), {type:'buffer'}), XLSX);
assert.deepEqual(actual, expected, 'all 44 fields must match the reference JSON');
function roundtrip(payload) {
  const bytes = XLSX.write(core.toWorkbook(payload, XLSX), {type:'buffer', bookType:'xlsx'});
  return core.fromWorkbook(XLSX.read(bytes, {type:'buffer'}), XLSX);
}
assert.deepEqual(roundtrip(expected), expected);
const multiple = {data:[expected.data[0], {...expected.data[0], vat:'0000000000001', i_period_sub:'02', c_arrive_amt:0}]};
assert.deepEqual(roundtrip(multiple), multiple);
const reordered = XLSX.utils.book_new();
XLSX.utils.book_append_sheet(reordered, XLSX.utils.aoa_to_sheet([fields.map(f => f.label).reverse(), fields.map(f => expected.data[0][f.key]).reverse()]), 'EIS');
assert.deepEqual(core.fromWorkbook(reordered, XLSX), expected);
assert.throws(() => core.normalize({data:[]}));
assert.throws(() => core.normalize({data:[{}]}));
assert.throws(() => core.normalize({data:[{...expected.data[0], unexpected:1}]}));
assert.throws(() => core.normalize({data:[{...expected.data[0], d_checking:'2026-02-30'}]}));
assert.throws(() => core.normalize({data:[{...expected.data[0], c_arrive_amt:'abc'}]}));
const invalid = core.toWorkbook(expected, XLSX); invalid.Sheets.EIS.A1.v = 'wrong';
assert.throws(() => core.fromWorkbook(invalid, XLSX));
console.log('PASS: fixture equality, XLSX serialization roundtrip, multiple rows, leading zeros, reordered columns and invalid input.');
