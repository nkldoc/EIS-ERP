const fs = require('fs'), vm = require('vm'), assert = require('assert');
const source = fs.readFileSync(__dirname + '/../public/supplies/js/admin-edit-requests.js', 'utf8');
let requests = [], timer, text, tip, alerts = [];
const button = {setText: v => text = v, setTooltip: v => tip = v};
const Ext = {util: {Format: {htmlEncode: v => v}}, decode: JSON.parse,
    Ajax: {request: c => requests.push(c)}, getCmp: () => button,
    onReady: f => f(), TaskMgr: {start: t => timer = t}, Msg: {alert: (...args) => alerts.push(args)}};
vm.runInNewContext(source, {Ext});
assert.equal(requests.length, 1);
assert.equal(timer.interval, 60000);
timer.run(); assert.equal(requests.length, 1, 'Do not overlap polling requests');
let request = requests.shift();
assert.equal(request.params.mode, 'COUNT');
request.callback({}, true, {responseText: JSON.stringify({success: true, csrf: 'TOKEN', pending_count: 9, is_admin: true})});
assert(text.includes('(9)')); assert(tip.includes('9'));
timer.run(); request = requests.shift(); assert.equal(request.params.csrf, 'TOKEN');
request.callback({}, false, {responseText: 'unavailable'});
assert(text.includes('(!)'), 'Failure must not display a misleading zero count'); assert.equal(alerts.length, 0);
Ext.openAdminEditRequests(); request = requests.shift(); assert.equal(request.params.mode, 'LIST');
request.callback({}, false, {responseText: JSON.stringify({success: false, msg: 'schema missing'})});
assert.equal(alerts[0][1], 'schema missing');
assert(source.includes("hiddenName: 'document_type'"), 'Submit OTHER value rather than its translated display label');
console.log('PASS: badge count, polling, request overlap, CSRF token, failure state and error message');
