// Offline: no API or database requests.
const assert = require('node:assert/strict');
const fs = require('node:fs');
const vm = require('node:vm');
const requests = [], alerts = [];
const Ext = {Ajax: {request: config => requests.push(config)}, decode: JSON.parse,
    Msg: {alert: (...args) => alerts.push(args)}};
vm.runInNewContext(fs.readFileSync('public/supplies/sp/tor/checkingClosedPeriod.js', 'utf8'), {Ext});
function field(code) {
    return {existingCheckingCode: code, validate() {this.validated = true;},
        markInvalid(msg) {this.invalid = msg;}, setMinValue(value) {this.minValue = value;},
        on() {}, getValue() {return '';}};
}
const issued = field('IR2026100086');
Ext.loadCheckingClosedPeriod(issued);
assert.equal(requests.length, 0, 'Historical inspection must not fetch closed period');
assert.equal(issued.closedPeriodPending, false);
assert.equal(issued.closedPeriodError, '');
assert.equal(issued.minValue, undefined);
assert(issued.validated);
for (const code of [null, '', '  ', undefined]) {
    const draft = field(code);
    Ext.loadCheckingClosedPeriod(draft);
    assert.equal(draft.closedPeriodPending, true);
    const request = requests.pop();
    assert(request, 'New inspection must fetch closed period');
    request.callback({}, true, {responseText: JSON.stringify({success: true, data: {min_date:'2026-10-01', closed_month:'09/2569'}})});
    assert.equal(draft.closedPeriodPending, false);
    assert.equal(draft.minValue.getFullYear(), 2026);
    assert.equal(draft.minValue.getMonth(), 9);
    assert(draft.validated);
}
const unavailable = field('');
Ext.loadCheckingClosedPeriod(unavailable);
requests.pop().callback({}, false, {responseText: ''});
assert.equal(unavailable.closedPeriodPending, true, 'New inspections remain blocked on lookup failure');
assert(unavailable.invalid);
assert.equal(alerts.length, 1);
console.log('PASS: issued inspections skip period lookup; new inspections enforce boundary and fail closed.');
