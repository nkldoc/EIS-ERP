const fs = require('fs');
const vm = require('vm');
const assert = require('assert');
for (const workspace of ['supplies', 'procure']) {
    const source = fs.readFileSync('public/' + workspace + '/sp/tor/checking.js', 'utf8');
    const columnStart = source.indexOf('dataIndex: "i_period",', source.indexOf('var colmnn = ['));
    const start = source.indexOf('renderer: function', columnStart) + 'renderer: '.length;
    const end = source.indexOf('\n                                        },', start) + '\n                                        }'.length;
    const renderer = vm.runInNewContext('(' + source.slice(start, end) + ')', {
        Ext: {util: {Format: {htmlEncode: value => value}}}
    });
    for (const count of [0, 1, 2, 5]) {
        const html = renderer(29, {}, {get: key => key === 'matching_period_count' ? count : null});
        assert(html.includes('>29' + (count > 1 ? '(' + count + ')' : '') + '</span>'));
        assert(html.includes('cursor:pointer'));
        assert.equal(html.includes('color:blue;font-weight:bold;'), count > 1);
        assert.equal(html.includes('font-weight:normal;'), count <= 1);
    }
    const duo = renderer(5, {}, {get: key => key === 'i_doc_duo' ? 1 : 2});
    assert(duo.includes('>5(2)/ใบเบิกคู่</span>'));
    assert(duo.includes('color:blue;font-weight:bold;'));
    const single = renderer(5, {}, {get: () => 0});
    assert(single.includes('>5</span>'));
    assert(!single.includes('/ใบเบิกคู่'));
    // Issuance and duplicate counts must never imply the saved duo checkbox.
    for (const issuedCode of ['', 'AP-ISSUED']) {
        for (const checked of [0, 1]) {
            const row = {
                i_doc_duo: checked, c_checking_code: issuedCode,
                matching_period_count: 2, i_doc_duo_default: 1
            };
            const html = renderer(5, {}, {get: key => row[key]});
            assert.equal(html.includes('/ใบเบิกคู่'), checked === 1);
        }
    }
    console.log('PASS ' + workspace + ': repeated periods blue/bold; single periods normal; all remain clickable');
}
