const assert = require('node:assert/strict');
const fs = require('node:fs');

const workspace = process.argv[2] === 'procure' ? 'procure' : 'supplies';
const projectSource = fs.readFileSync(`public/${workspace}/sp/tor/project.js`, 'utf8');
const controllerSource = fs.readFileSync(`public/${workspace}/sp/tor/api/mnTorController.php`, 'utf8');
const detailColumnStart = projectSource.indexOf('id: "i_peridDetail"');
const receivingColumnStart = projectSource.indexOf('header: "หน่วยงานที่รับของ"', detailColumnStart);
const columnsEnd = projectSource.indexOf('header: "แสดงรายการ"', receivingColumnStart);
assert(detailColumnStart >= 0 && receivingColumnStart > detailColumnStart && columnsEnd > receivingColumnStart);

const columns = projectSource.slice(receivingColumnStart, columnsEnd);
assert(columns.includes('dataIndex: "receiving_department_name"'));
assert(columns.includes('Ext.util.Format.htmlEncode(value || "")'));
assert(!columns.includes('period_annual_paid'));
assert(!columns.includes('header: "สถานะ"'));
assert(columns.includes('dataIndex: "period_funding_used"'));

const listModeStart = controllerSource.indexOf('case "LISTHDRPERIOD":');
const nextModeStart = controllerSource.indexOf('\n    case "', listModeStart + 1);
assert(listModeStart >= 0 && nextModeStart > listModeStart);
const listMode = controllerSource.slice(listModeStart, nextModeStart);
assert(listMode.includes(workspace === 'procure'
  ? "receivingDepartment.c_code + ' : ' + receivingDepartment.c_name AS receiving_department_name"
  : 'receivingDepartment.c_name AS receiving_department_name'));
assert(listMode.includes('LEFT JOIN dbo.sp_tor pr ON pr.tor_id = b.sp_tor_id'));
assert(listMode.includes(workspace === 'procure'
  ? 'LEFT JOIN " . DB_CENTER . "dc_cost receivingDepartment ON receivingDepartment.dc_cost_id = ISNULL(NULLIF(a.dc_cost_id,0),pr.dc_cost2_id)'
  : 'LEFT JOIN " . DB_CENTER . "dc_cost receivingDepartment ON receivingDepartment.dc_cost_id = pr.dc_cost2_id'));
assert(listMode.includes('"receiving_department_name" => $row["receiving_department_name"]'));

console.log(`PASS: ${workspace} receiving department is rendered from LISTHDRPERIOD data in the marked column`);
