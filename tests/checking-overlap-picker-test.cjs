const assert = require('node:assert/strict');
const fs = require('node:fs');
const vm = require('node:vm');
// supplies + procure: วันที่ตรวจรับกำหนดปีงบประมาณ แต่ต้องไม่ซ่อนช่องเลือกใบกัน และไม่ทับปีใช้เงินที่เลือกใบกันเหลื่อมไว้
for (const workspace of ['supplies','procure']) {
const source = fs.readFileSync(`public/${workspace}/sp/tor/checking.js`, 'utf8');
let value, bookingValue = '';
const fields = {
    d_checking_dateID: {getValue() {return value;}},
    c_bookingID: {getValue() {return bookingValue;}},
    i_budget_year: {setValue(v) {this.value = v;}, setReadOnly(v) {this.readOnly = v;}},
    i_yyyy_overlapID: {value: 0, getValue() {return this.value;}, setValue(v) {this.value = v;}},
    c_booking_radiogroup: {hide() {this.hidden = true;}},
    use_contract_overlap2ID: {hide() {this.hidden = true;}},
    btnConfirmBookingID: {hide() {this.hidden = true;}},
};
const Ext = {getCmp: id => fields[id]};
vm.runInNewContext(source.slice(0, source.indexOf('Ext.checkingBudgetYearError =')), {Ext, Date});
// ไม่ใช้ใบกัน: ปีใช้เงิน = ปีของวันที่ (ก.ย./ต.ค. ตัดปี)
for (const [date, expected] of [[new Date(2026,6,3),2026], [new Date(2026,8,30),2026], [new Date(2026,9,1),2027], [new Date(2027,0,1),2027]]) {
    value = date; fields.i_yyyy_overlapID.value = 0; bookingValue = '';
    Ext.syncCheckingYears();
    assert.equal(fields.i_budget_year.value, expected);
    assert.equal(fields.i_budget_year.readOnly, true);
    assert.equal(fields.i_yyyy_overlapID.value, expected);
}
// เลือกใช้เงินปีก่อน (ใบกัน 2026) ขณะวันที่ตรวจรับเป็นปี 2027: ห้ามทับ
value = new Date(2026,11,20); fields.i_yyyy_overlapID.value = 2026; bookingValue = '';
Ext.syncCheckingYears();
assert.equal(fields.i_budget_year.value, 2027);
assert.equal(fields.i_yyyy_overlapID.value, 2026);
// เลือกเลขที่ใบกันแล้ว: ห้ามทับเช่นกัน
fields.i_yyyy_overlapID.value = 2026; bookingValue = '123';
Ext.syncCheckingYears();
assert.equal(fields.i_yyyy_overlapID.value, 2026);
// ต้องไม่ซ่อนช่องเลือกใบกัน
for (const id of ['c_booking_radiogroup','use_contract_overlap2ID','btnConfirmBookingID']) assert(!fields[id].hidden);
// ฟอร์มต้องไม่ล็อกซ่อนช่องใบกันถาวร
assert(!/c_booking_radiogroup[sS]{0,200}beforeshow: function () { return false; }/.test(source));
}
console.log('PASS: supplies and procure keep carryover (ใบกัน) selectors visible and does not override the chosen use-year');
