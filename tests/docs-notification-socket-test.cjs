const assert = require('node:assert/strict');
const fs = require('node:fs');
const vm = require('node:vm');
const source = fs.readFileSync('public/supplies/js/docs-notifications.js', 'utf8');
const connect = source.slice(source.indexOf('        function connectSocket()'), source.indexOf('        var timer = setInterval'));
(async () => {
  for (const enabled of [false, true]) {
    let sockets = 0, retries = 0;
    const context = {
      productionDocs: true, stopped: false, socketPaused: false, connecting: false, socket: null,
      notificationUrl: '/notifications', retryDelay: 5000,
      fetch: async () => ({ok: true, status: 200, json: async () => ({success: true, enabled, ...(enabled ? {token: 'test-token'} : {})})}),
      WebSocket: function () { sockets++; },
      scheduleReconnect() { retries++; }, refresh() {}, encodeURIComponent
    };
    vm.runInNewContext(connect + '\nconnectSocket();', context);
    await new Promise(resolve => setImmediate(resolve));
    assert.equal(sockets, enabled ? 1 : 0);
    assert.equal(retries, 0, 'Disabled service does not schedule repeated connections');
    assert.equal(context.socketPaused, !enabled);
    assert.equal(context.connecting, false);
  }
  assert.match(source, /setInterval\(refresh, 30000\)/, 'Polling remains available');
  console.log('PASS: unavailable sockets are skipped; enabled sockets connect and polling remains');
})().catch(error => { console.error(error); process.exitCode = 1; });
