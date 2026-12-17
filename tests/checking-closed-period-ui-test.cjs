const assert = require('node:assert/strict');
const fs = require('node:fs');
const vm = require('node:vm');
for (const workspace of ['supplies', 'procure']) {
    const Ext = {};
    vm.runInNewContext(fs.readFileSync(`public/${workspace}/sp/tor/checkingClosedPeriod.js`, 'utf8'), {Ext});
    for (const existingCheckingCode of ['', 'IR2026100086']) {
        const field = {existingCheckingCode, closedPeriodPending: true, closedPeriodError: 'old error',
            setMinValue(value) {this.minValue = value;}, validate() {this.validated = true;}};
        Ext.loadCheckingClosedPeriod(field);
        assert.equal(field.closedPeriodPending, false);
        assert.equal(field.closedPeriodError, '');
        assert.equal(field.minValue, null);
        assert(field.validated);
    }
}
console.log('PASS: new and issued inspections allow closed dates in both workspaces');
