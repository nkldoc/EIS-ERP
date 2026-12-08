const fs = require('fs');
const assert = require('assert');

const ui = fs.readFileSync('public/supplies/sp/tor/st0002.js', 'utf8');
const api = fs.readFileSync('public/supplies/sp/api/All_spAlert.php', 'utf8');

assert(ui.includes('currentTime.getMonth() >= 9 ? 1 : 0'));
assert(ui.includes('Ext.bgYear = currentBudgetYear'));
for (const reportType of ['sp_tor_score_emp', 'sp_tor_department']) {
  assert(ui.includes(`baseParams: { type: "${reportType}", i_yyyy: Ext.bgYear }`));
}
assert(ui.includes('id: "torScoreEmpYearID"'));
assert(ui.includes('id: "torScoreDepartmentYearID"'));
assert(ui.includes('Ext.torScores.setBaseParam("i_yyyy", combo.getValue())'));
assert(api.includes('FROM [NMU_ERP].[dbo].[sp_tor]'));
assert(api.includes('AND i_yyyy=?'));
assert(api.includes('(select count(distinct tor_id) from pr_year where pr_emp_id=e.sp_emp_id)'));
assert(api.includes('(select count(distinct tor_id) from pr_year where pr_department_id=a.dc_department_id)'));
assert(api.includes('sp_tor_department_emp'));
assert(api.includes('COUNT(DISTINCT p.tor_id)'));
assert(ui.includes('Ext.showTorDepartmentScoreDetail'));
assert(ui.includes('dc_department_id: record.get("dc_department_id")'));
assert(ui.includes('i_yyyy: budgetYear'));
assert(ui.includes('Ext.openTorScoreHtmlModal'));
assert(ui.includes('class="tor-score-html-table"'));
assert(!ui.slice(ui.indexOf('Ext.showTorDepartmentScoreDetail'), ui.indexOf('function winProcess')).includes('new Ext.Window'));
assert(ui.includes('tooltip: "แสดงรายละเอียดผู้รับผิดชอบและจำนวน PR"'));
assert(api.includes('sp_tor_department_emp_pr'));
assert(api.includes('sp_type_status t'));
assert(api.includes('ISNULL(t.tor_type_id,0)=?'));
assert(api.includes('WITH pr_year AS'));
assert(api.includes("ISNULL(e.c_name,N'ไม่ระบุเจ้าหน้าที่')"));
assert(api.includes('ISNULL(i_enabled,0)=1'));
assert(api.includes('ISNULL(i_is_notor,0)=0'));
assert(api.includes('ISNULL(i_type_bg,0)<>2'));
assert(api.includes("NULLIF(LTRIM(RTRIM(c_code)),'') IS NOT NULL"));
assert(ui.includes('<th>วิธีดำเนินงาน</th>'));
assert(ui.includes('Ext.showTorDepartmentEmployeePr'));
assert(ui.includes('type: "sp_tor_department_emp_pr"'));

console.log('PASS: score reports filter work count and score by selected budget year');
