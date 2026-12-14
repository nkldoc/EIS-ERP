const assert = require('node:assert/strict');
const fs = require('node:fs');
const vm = require('node:vm');
for (const workspace of ['procure', 'supplies']) {
const source = fs.readFileSync('public/' + workspace + '/sp/tor/checking.js', 'utf8');
const start = source.indexOf('Ext.applyCheckingAssetAccounting =');
const end = source.indexOf('\n};', start) + 4;
for (const rule of ['asset', 'holding', 'wip']) {
    const radios = [0, 1, 2].map(inputValue => ({inputValue, setValue(v) {this.checked = v;}, setDisabled(v) {this.disabled = v;}}));
    const workMode = {show() {}, items: {each(fn) {radios.forEach(fn);}}};
    const Ext = {getCmp: id => id === 'workin_processID' ? workMode : null,
        setCheckingAssetMode() {}, showCheckingCategory() {}};
    vm.runInNewContext(source.slice(start, end), {Ext});
    Ext.applyCheckingAssetAccounting({get: key => ({i_product_type: 2, asset_accounting_rule: rule, f_net_total_price: 201160})[key]});
    assert.deepEqual(radios.map(r => r.checked), rule === 'wip' ? [false, true, false] : [true, false, false]);
    assert(radios.every(r => r.disabled));
}
const button = source.slice(source.indexOf('id: "ButtonsproductID"'), source.indexOf('id: "workin_processID"', source.indexOf('id: "ButtonsproductID"')));
assert(button.includes('callback: function (options, success, response)'));
assert(button.includes('result.success === false'));
console.log('Checking asset radio modes and add-item response checks passed');

}
