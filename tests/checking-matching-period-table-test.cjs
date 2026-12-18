const fs = require('fs'), vm = require('vm'), assert = require('assert');
for (const workspace of ['supplies', 'procure']) {
    const source = fs.readFileSync('public/' + workspace + '/sp/tor/checking.js', 'utf8');
    const code = source.slice(source.indexOf('var copyMatchingPeriodTable ='), source.indexOf('var cellClick ='));
    let request, config, copyListener, removed = false;
    const clipboard = {};
    const Ext = {
        each: (items, fn) => items.forEach(fn),
        decode: JSON.parse,
        Ajax: {request: value => request = value},
        util: {Format: {htmlEncode: value => String(value).replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;')}},
        Msg: {alert() {}},
        getBody: () => ({getViewSize: () => ({width: 1200})}),
        Window: function (value) { config = value; this.show = () => {}; }
    };
    const document = {
        createElement: () => ({style: {}, select() {}}),
        body: {appendChild() {}, removeChild() { removed = true; }},
        addEventListener: (name, fn) => copyListener = fn,
        removeEventListener: () => copyListener = null,
        execCommand: command => {
            assert.equal(command, 'copy');
            copyListener({clipboardData: {setData: (type, value) => clipboard[type] = value}, preventDefault() {}});
            return true;
        }
    };
    vm.runInNewContext(code + ';showMatchingContractPeriod({get:()=>12});', {
        Ext, document, window: {getSelection: () => null}
    });
    request.success({responseText: JSON.stringify({
        success: true, contract_base: 'TEST', i_period: 2,
        data: [{contract_code: '<script>unsafe</script>', i_period: 2, c_arrive_code: 'IR12'}]
    })});
    assert.equal(config.items[0].xtype, 'panel');
    assert(config.items[0].html.includes('<table'));
    assert(config.items[0].html.includes('&lt;script&gt;'));
    assert(!config.items[0].html.includes('<script>'));
    config.buttons[0].handler();
    assert(clipboard['text/html'].startsWith('<table'));
    assert(clipboard['text/plain'].includes('IR12'));
    assert(clipboard['text/plain'].includes('\t2\t'));
    assert(removed && copyListener === null);
    config.buttons[1].handler();
    assert(clipboard['text/plain'].startsWith('<table'));
    assert(clipboard['text/html'].startsWith('<pre>'));
    request.success({responseText: JSON.stringify({success: true, contract_base: 'TEST', i_period: 2, data: []})});
    assert(config.buttons[0].disabled && config.buttons[1].disabled);
    console.log('PASS ' + workspace + ': selectable HTML table, escaped values, rich/plain copy, HTML source copy, empty results');
}
