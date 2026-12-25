const assert = require('node:assert/strict');
const fs = require('node:fs');

const source = fs.readFileSync('public/procure/sp/adminupdatepr/FormAdd.js', 'utf8');
const fieldStart = source.indexOf('id: "tor_type_idID"');
const fieldEnd = source.indexOf('\n                    },\n                  }),', fieldStart);
assert.ok(fieldStart >= 0 && fieldEnd > fieldStart);

const field = source.slice(fieldStart, fieldEnd);
assert.match(field, /select: function \(combo\) \{\s*combo\.validate\(\);\s*\}/);
assert.match(field, /change: function \(\) \{\s*this\.fn\(\);\s*\}/);
assert.ok(!field.includes('Change:'));

console.log('PASS: selected procurement method is validated immediately');
