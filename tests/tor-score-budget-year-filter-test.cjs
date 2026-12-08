const fs = require('fs');
const assert = require('assert');

const ui = fs.readFileSync('public/supplies/sp/tor/st0002.js', 'utf8');
const api = fs.readFileSync('public/supplies/sp/api/All_spAlert.php', 'utf8');

for (const reportType of ['sp_tor_score_emp', 'sp_tor_department']) {
  assert(ui.includes(`baseParams: { type: "${reportType}", i_yyyy: Ext.bgYear }`));
}
assert(ui.includes('id: "torScoreEmpYearID"'));
assert(ui.includes('id: "torScoreDepartmentYearID"'));
assert(ui.includes('Ext.torScores.setBaseParam("i_yyyy", combo.getValue())'));
assert(api.includes('INNER JOIN [NMU_ERP].[dbo].[sp_tor] t ON t.tor_id=v.sp_tor_id'));
assert(api.includes('WHERE t.i_yyyy=?'));
assert(api.includes('(select count(distinct sp_tor_id) from score_year where sp_emp_id=e.sp_emp_id)'));
assert(api.includes('(select count(distinct sp_tor_id) from score_year where dc_department_id=a.dc_department_id)'));
assert(api.includes('sp_tor_department_emp'));
assert(api.includes('COUNT(DISTINCT s.sp_tor_id)'));
assert(ui.includes('Ext.showTorDepartmentScoreDetail'));
assert(ui.includes('dc_department_id: record.get("dc_department_id")'));
assert(ui.includes('i_yyyy: budgetYear'));
assert(ui.includes('header: "จำนวน PR"'));
assert(ui.includes('tooltip: "แสดงรายละเอียดผู้รับผิดชอบและจำนวน PR"'));

console.log('PASS: score reports filter work count and score by selected budget year');
