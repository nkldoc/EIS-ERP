const fs = require('fs'), vm = require('vm'), assert = require('assert');
for (const workspace of ['supplies', 'procure']) {
    const root = 'public/' + workspace + '/sp/tor/';
    const source = fs.readFileSync(root + 'checking.js', 'utf8');
    const code = source.slice(source.indexOf('var showCheckingDisbursementConditions ='), source.indexOf('var copyMatchingPeriodTable ='));
    let config, existing = null, created = 0, shown = 0, front = 0;
    const Ext = {
        getCmp: () => existing,
        getBody: () => ({getViewSize: () => ({width: 700, height: 500})}),
        Window: function (value) { config = value; created++; this.show = () => shown++; }
    };
    const context = vm.createContext({Ext});
    vm.runInContext(code + ';showCheckingDisbursementConditions();', context);
    assert.equal(created, 1);
    assert(config.width <= 700 && config.height <= 500);
    assert.equal(config.items[0].autoEl.src, 'tor/manuals/eis-checking-disbursement-guide.pdf#view=FitH');
    const file = config.items[0].autoEl.src.split('#')[0].replace(/^tor\//, '');
    const pdf = fs.readFileSync(root + file);
    assert.equal(pdf.subarray(0, 5).toString(), '%PDF-');
    assert(pdf.equals(fs.readFileSync('output/pdf/eis-checking-disbursement-guide.pdf')));
    assert.equal(config.buttons.length, 2);
    existing = {show: () => shown++, toFront: () => front++};
    vm.runInContext('showCheckingDisbursementConditions();', context);
    assert.equal(created, 1);
    assert.equal(shown, 2);
    assert.equal(front, 1);
    for (const id of ['gridMainDisbursementConditionsID', 'detailDisbursementConditionsID']) {
        const start = source.indexOf('id: "' + id + '"');
        assert(start >= 0);
        const button = source.slice(start, source.indexOf('}', start));
        assert(button.includes('handler: showCheckingDisbursementConditions'));
        assert(button.includes('color:red'));
        assert(!button.includes('hidden:') && !button.includes('disabled:'));
    }
    console.log('PASS ' + workspace + ': both buttons open verified PDF, matching published copy, new-tab option, window reused');
}
