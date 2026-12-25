const assert = require('node:assert/strict');
const fs = require('node:fs');

const projectSource = fs.readFileSync('public/supplies/sp/tor/project.js', 'utf8');
const controllerSource = fs.readFileSync('public/supplies/sp/tor/api/mnTorController.php', 'utf8');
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

assert(controllerSource.includes('receivingDepartment.c_name AS receiving_department_name'));
assert(controllerSource.includes('LEFT JOIN dbo.sp_tor pr ON pr.tor_id = b.sp_tor_id'));
assert(controllerSource.includes('LEFT JOIN " . DB_CENTER . "dc_cost receivingDepartment ON receivingDepartment.dc_cost_id = pr.dc_cost2_id'));
assert(controllerSource.includes('"receiving_department_name" => $row["receiving_department_name"]'));

console.log('PASS: receiving department is rendered in the marked period column and crossed-out columns are removed');
