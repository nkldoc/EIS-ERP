// Offline regression: reads fixtures only; no database or API requests.
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const accountRoot = path.join(__dirname, '../public/api-eis/procure/account');
const html = fs.readFileSync(path.join(accountRoot, 'index.html'), 'utf8');
const readerScript = html.match(/<script src="([^"]*xlsx\.full\.min\.js[^\"]*)"/)[1];
assert(!readerScript.startsWith('../'), 'Excel reader must ship inside the API account folder');
for (const base of ['https://dev-eis.nmu.ac.th/api-eis/procure/account/', 'https://api-eis.nmu.ac.th/procure/account/']) {
  assert(new URL(readerScript, base).pathname.startsWith(new URL(base).pathname));
}
const XLSX = require(path.join(accountRoot, readerScript.split('?')[0]));
const core = require('../public/api-eis/procure/account/simulator-core.js');
const fields = require('../public/api-eis/procure/account/simulator-schema.js');
const root = path.join(__dirname, '../public/api-eis/procure/dataSample');
const folder = fs.readdirSync(root).find(name => fs.existsSync(path.join(root, name, 'eis_EIS70000301.xlsx')));
const legacy = JSON.parse(fs.readFileSync(path.join(root, folder, 'eis_data_chk302.json'), 'utf8'));
const expected = core.normalize(legacy);
const actual = core.fromWorkbook(XLSX.read(fs.readFileSync(path.join(root, folder, 'eis_EIS70000301.xlsx')), {type:'buffer'}), XLSX);
assert.deepEqual(actual, expected, 'legacy 44 columns must remain supported');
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

const updated = core.fromWorkbook(XLSX.read(fs.readFileSync(path.join(root, 'eis_EIS70000941.xlsx')), {type:'buffer'}), XLSX);
assert.equal(fields.length, 46);
assert(updated.data[0].responsible_email.includes('@'));
assert.deepEqual(roundtrip(updated), updated);
const textFields = {data: [{...expected.data[0], debt_acc: '0012345678', responsible_email: 'owner@example.org'}]};
assert.deepEqual(roundtrip(textFields), textFields);
console.log('PASS: new 46-column fixture, new field values and legacy compatibility.');
