const assert = require('node:assert/strict');
const fs = require('node:fs');

const source = fs.readFileSync('public/procure/sp/adminupdatepr/FormAdd.js', 'utf8');
const fieldStart = source.indexOf('id: "tor_type_idID"');
const fieldEnd = source.indexOf('\n                    },\n                  }),', fieldStart);
assert.ok(fieldStart >= 0 && fieldEnd > fieldStart);

const field = source.slice(fieldStart, fieldEnd);
assert.match(field, /select: function \(combo\) \{\s*combo\.validate\(\);\s*updateMethodThresholdLabel\(\);\s*\}/);
assert.match(field, /change: function \(\) \{\s*this\.fn\(\);\s*\}/);
assert.ok(!field.includes('Change:'));

const thresholdStart = source.indexOf('var updateMethodThresholdLabel = function ()');
const thresholdEnd = source.indexOf('\n  };', thresholdStart) + '\n  };'.length;
assert.ok(thresholdStart >= 0 && thresholdEnd > thresholdStart);
const thresholdHelper = source.slice(thresholdStart, thresholdEnd);
function getThresholdLabel(method, amount) {
  let value = '';
  let visible = false;
  const context = {
    Ext: {
      getCmp(id) {
        return id === 'tor_type_idID' ? {getValue: () => method} :
          id === 'f_total' ? {getValue: () => amount} :
          {setValue(nextValue) {value = nextValue;}, show() {visible = true;}, hide() {visible = false;}};
      }
    }
  };
  require('node:vm').runInNewContext(`${thresholdHelper}\nupdateMethodThresholdLabel();`, context);
  return {value, visible};
}
assert.deepEqual(getThresholdLabel(1, '500,000.00'), {
  value: 'แบบมี หัวงาน/ฝ่ายพิจารณาผล (ไม่เกิน 5 แสนบาท)', visible: true
});
assert.deepEqual(getThresholdLabel(1, '500,001.00'), {
  value: 'แบบมีคณะกรรมการพิจารณาผล (เกิน 5 แสนบาท)', visible: true
});
assert.equal(getThresholdLabel(2, '100.00').visible, false);

console.log('PASS: selected procurement method is validated immediately');
