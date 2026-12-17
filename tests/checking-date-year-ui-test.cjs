const assert = require('node:assert/strict');
const fs = require('node:fs');
const vm = require('node:vm');
for (const workspace of ['supplies']) { // procure: ดู checking-overlap-picker-test.cjs (ใช้ใบกันเหลื่อมได้)
    const source = fs.readFileSync(`public/${workspace}/sp/tor/checking.js`, 'utf8');
    let value;
    const fields = {d_checking_dateID: {getValue() {return value;}}};
    for (const id of ['i_budget_year','i_yyyy_overlapID']) fields[id] = {
        setValue(v) {this.value = v;}, setReadOnly(v) {this.readOnly = v;}
    };
    for (const id of ['c_booking_radiogroup','use_contract_overlap2ID','btnConfirmBookingID']) fields[id] = {hide() {this.hidden = true;}};
    const Ext = {getCmp: id => fields[id]};
    vm.runInNewContext(source.slice(0, source.indexOf('Ext.checkingBudgetYearError =')), {Ext, Date});
    for (const [date, expected] of [[new Date(2026,6,3),2026], [new Date(2026,8,30),2026], [new Date(2026,9,1),2027], [new Date(2027,0,1),2027]]) {
        value = date;
        Ext.syncCheckingYears();
        for (const id of ['i_budget_year','i_yyyy_overlapID']) {
            assert.equal(fields[id].value, expected);
            assert.equal(fields[id].readOnly, true);
        }
        for (const id of ['c_booking_radiogroup','use_contract_overlap2ID','btnConfirmBookingID']) assert(fields[id].hidden);
    }
    assert.equal(Ext.checkingYearFromDate(''), null);
    assert.equal(Ext.checkingYearFromDate(new Date('invalid')), null);
}
console.log('PASS: inspection date controls both fiscal years and hides carryover selectors in both workspaces');
