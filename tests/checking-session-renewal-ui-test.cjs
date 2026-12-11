// Offline regression: validation errors must not be mistaken for expired login sessions.
const assert = require('node:assert/strict');
const fs = require('node:fs');
const vm = require('node:vm');
const files = [
    'public/supplies/sp/tor/checking.js',
    'public/supplies/sp/tor/checking-update.js',
    'public/supplies/sp/tor/checking-แก้ไขUi.js',
    'public/supplies/sp/tor/receive-validation/ui/console-log-window.js'
];
for (const file of files) {
    const source = fs.readFileSync(file, 'utf8');
    const start = source.indexOf('Ext.confirmSessionRenewal = function');
    let end = source.indexOf('{', start), depth = 1;
    while (depth && ++end < source.length) {
        if (source[end] === '{') depth++;
        if (source[end] === '}') depth--;
    }
    const confirmations = [];
    let reloads = 0;
    const Ext = {Msg: {confirm: (...args) => confirmations.push(args)}};
    vm.runInNewContext(source.slice(start, end + 1) + ';', {Ext, window: {top: {location: {reload: () => reloads++}}}});
    for (const result of [
        {success: false, reval: 1, msg: 'วันที่ตรวจรับอยู่ในงวดที่ปิดแล้ว'},
        {success: 'Error', reval: 1, msg: 'check statement : SQL error'},
        {success: false, reval: 1, msg: 'Missing required parameter: mode'},
        {success: false, reval: 1},
        {success: true, reval: 0}
    ]) assert.equal(Ext.confirmSessionRenewal({result}), false, file);
    assert.equal(Ext.confirmSessionRenewal(null), false);
    assert.equal(confirmations.length, 0);
    assert.equal(Ext.confirmSessionRenewal({result: {session_expired: true, reval: 1}}), true);
    assert.equal(Ext.confirmSessionRenewal({result: {session_expired: true}}), true);
    assert.equal(confirmations.length, 1, 'Concurrent expired responses share one dialog');
    confirmations[0][2]('no');
    assert.equal(reloads, 0);
    assert.equal(Ext.sessionRenewalConfirmVisible, false);
    assert.equal(Ext.confirmSessionRenewal({result: {msg: 'Session หมดอายุ กรุณาเข้าสู่ระบบใหม่'}}), true);
    confirmations[1][2]('yes');
    assert.equal(reloads, 1);
}
console.log('PASS: validation errors preserve login; actual expiry prompts once and reloads only on confirmation.');
