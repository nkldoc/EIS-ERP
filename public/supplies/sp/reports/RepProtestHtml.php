<?php
/*
 * รายงานรายการทักท้วง (HTML / Excel) แทน Jasper RepProtest / RepProtest2 (eis.nmu.ac.th:8443/reports)
 * เรียกจาก sp/RepProtest.php (js/reports/RepProtest.js)
 *   IRepProtest 1 = รายการท้วง (RepProtest.jrxml), 2 = รายการเบิกและท้วง (RepProtest2.jrxml)
 *   getReportType: pdf/exp2pdf = HTML (exp2pdf สั่งพิมพ์ทันที), excel/exp2xlsx = ไฟล์ .xlsx
 * SQL ยกมาจาก jrxml เดิมทุกคอลัมน์ ผูกค่าด้วย parameter และกำหนดขอบเขตจาก session (ไม่เชื่อค่า i_level/สายงานจากหน้าเว็บ):
 *   ผู้ดูแล / หัวหน้าฝ่าย (i_level 1) / sp_emp 32, 40, 46 = ทั้งฝ่าย
 *   หัวหน้าสายงาน (i_level 2) = เฉพาะพนักงานในสายงานของตน ("เลือกทั้งสายงาน")
 *   อื่น ๆ = เฉพาะของตนเอง
 */
include(__DIR__ . '/../../conf/config.php');
if (empty($_SESSION['user_id'])) {
    echo '<script>window.top.location.href="../../access/signin.php"</script>';
    exit;
}
require_once __DIR__ . '/../../lib/database/DatabaseServer.php';
require_once __DIR__ . '/KpiXlsx.php';

function rpH($v) { return htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8'); }
function rpDate($v) {
    if ($v instanceof DateTimeInterface) $v = $v->format('Y-m-d');
    $v = (string) $v;
    if (!preg_match('/^(\d{4})-(\d{2})-(\d{2})/', $v, $m)) return '';
    $months = array('ม.ค.', 'ก.พ.', 'มี.ค.', 'เม.ย.', 'พ.ค.', 'มิ.ย.', 'ก.ค.', 'ส.ค.', 'ก.ย.', 'ต.ค.', 'พ.ย.', 'ธ.ค.');
    return $m[3] . '-' . $months[(int) $m[2] - 1] . '-' . substr((string) ((int) $m[1] + 543), -2);
}
function rpLongDate($v) {
    if (!preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', (string) $v, $m)) return '';
    $months = array('มกราคม', 'กุมภาพันธ์', 'มีนาคม', 'เมษายน', 'พฤษภาคม', 'มิถุนายน', 'กรกฎาคม', 'สิงหาคม', 'กันยายน', 'ตุลาคม', 'พฤศจิกายน', 'ธันวาคม');
    return (int) $m[3] . ' ' . $months[(int) $m[2] - 1] . ' ' . ((int) $m[1] + 543);
}
function rpValidDate($v) {
    return is_string($v) && preg_match('/^\d{4}-\d{2}-\d{2}$/D', $v) && checkdate((int) substr($v, 5, 2), (int) substr($v, 8, 2), (int) substr($v, 0, 4));
}

// ---------- ค่าที่ส่งมา ----------
$type = (int) ($_REQUEST['IRepProtest'] ?? 1) === 2 ? 2 : 1;
$output = (string) ($_REQUEST['getReportType'] ?? 'pdf');
$isXlsx = in_array($output, array('excel', 'exp2xlsx', 'xlsx'), true);
$autoPrint = $output === 'exp2pdf';
$today = (new DateTimeImmutable('now', new DateTimeZone('Asia/Bangkok')))->format('Y-m-d');
$dateS = rpValidDate($_REQUEST['s_withdraw_date_s'] ?? null) ? $_REQUEST['s_withdraw_date_s'] : substr($today, 0, 8) . '01';
$dateE = rpValidDate($_REQUEST['d_withdraw_date_e'] ?? null) ? $_REQUEST['d_withdraw_date_e'] : $today;
$empSel = max(0, (int) ($_REQUEST['sp_emp_id'] ?? 0));

// ---------- ขอบเขตตามผู้ใช้ (จาก session) ----------
$myLevel = (int) ($_SESSION['i_level'] ?? 0);
$myEmp = (int) ($_SESSION['sp_emp_id'] ?? 0);
$myDept = (int) ($_SESSION['dc_department_id'] ?? 0);
$isFull = (int) ($_SESSION['user_id'] ?? 0) === 1 || (int) ($_SESSION['i_type_user'] ?? 0) === 2
    || $myLevel === 1 || in_array($myEmp, array(32, 40, 46), true);
$scope = $isFull ? 'all' : ($myLevel === 2 && $myDept > 0 ? 'dept' : 'self');
session_write_close();

$db = new DatabaseServer();
$error = '';
$empName = 'ทั้งหมด';
$deptName = '';
if ($empSel > 0) {
    $empName = (string) $db->GetDataBySQL('SELECT TOP 1 c_name FROM dbo.sp_emp WHERE sp_emp_id = ?', array($empSel));
    $empDept = (int) $db->GetDataBySQL('SELECT TOP 1 dc_department_id FROM dbo.sp_emp WHERE sp_emp_id = ?', array($empSel));
    if (($scope === 'dept' && $empDept !== $myDept) || ($scope === 'self' && $empSel !== $myEmp)) {
        $error = 'ไม่มีสิทธิ์ดูข้อมูลของพนักงานที่เลือก';
    }
} elseif ($scope === 'dept') {
    $deptName = (string) $db->GetDataBySQL('SELECT TOP 1 c_name FROM dbo.sp_department WHERE dc_department_id = ?', array($myDept));
    $empName = 'ทั้งสายงาน' . ($deptName !== '' ? ' (' . $deptName . ')' : '');
} elseif ($scope === 'self') {
    $empSel = $myEmp;
    $empName = (string) $db->GetDataBySQL('SELECT TOP 1 c_name FROM dbo.sp_emp WHERE sp_emp_id = ?', array($myEmp));
}

// ---------- SQL (ยกมาจาก jrxml) ----------
// คอลัมน์พนักงานที่ใช้กรอง: รายการท้วง = sp_tor.sp_emp_id (d), รายการเบิกและท้วง = sp_check_period_hdr.sp_emp_id (b)
$empCol = $type === 1 ? 'd.sp_emp_id' : 'b.sp_emp_id';
$cond = '';
$params = array($dateS, $dateE);
if ($empSel > 0) {
    $cond .= " AND {$empCol} = ?";
    $params[] = $empSel;
} elseif ($scope === 'dept') {
    $cond .= " AND {$empCol} IN (SELECT ee.sp_emp_id FROM dbo.sp_emp ee WHERE ee.dc_department_id = ?)";
    $params[] = $myDept;
}
if ($type === 1) {
    $sql = "select
ROW_NUMBER() OVER (ORDER BY aa.c_code_ref,aa.dc_user_create_id ) AS row
,CONVERT(date,a.d_receive_date) as d_receive_date
,CONVERT(date,a.d_doc_date) as d_doc_date
,CONVERT(date,aa.d_create ) as d_create
,b.c_code
,a.po_working_hdr_id
,aa.c_code_ref
,(select c_full_name from dc_user where dc_user_id =  b.dc_user_create_id ) as emp
,(Select c_full_name from NMU_DATACENTER..dc_user where dc_user_id = aa.dc_user_create_id ) as po_emp_name
,(select c_full_name from nmu..dc_user where dc_user_id =  a.dc_user_create_id ) as emp_tt
,(Select inv_name from nmu..dc_creditor where dc_creditor_id = b.dc_creditor_id ) as dc_creditor
,REPLACE(REPLACE(a.c_comment, CHAR(13), ''), CHAR(10), ' ') as c_comment
,a.po_working_item_id
from ( select
aa.po_working_hdr_id
,aa.i_status
,(select top 1    c_comment from NMU_EIS..po_working_item where po_working_item_id = max(aa.po_working_item_id)  ) as c_comment
,(select top 1    po_working_item_id from NMU_EIS..po_working_item where po_working_item_id = max(aa.po_working_item_id)  ) as po_working_item_id
,(select top 1    CONVERT(date,d_doc_date) from NMU_EIS..po_working_item where po_working_item_id = max(aa.po_working_item_id)  ) as d_doc_date
,(select top 1    CONVERT(date,d_receive_date) from NMU_EIS..po_working_item where po_working_item_id = max(aa.po_working_item_id)  ) as d_receive_date
,(select top 1    dc_user_create_id from NMU_EIS..po_working_item where po_working_item_id = max(aa.po_working_item_id)  ) as dc_user_create_id
 from
NMU_EIS..po_working_item aa
where aa.i_status =3
GROUP BY
aa.i_status,
aa.po_working_hdr_id
 ) a
INNER join NMU_EIS..po_working_hdr aa on aa.po_working_hdr_id = a.po_working_hdr_id and aa.i_enable = 1
left join sp_check_period_hdr b on b.po_working_hdr_id = a.po_working_hdr_id
left join sp_tor_contract c on b.sp_tor_contract_id = c.sp_tor_contract_id
left join sp_tor  d on d.tor_id = c.sp_tor_id
where a.i_status = 3
and   d.dc_cost_id = 38
and CONVERT(date,aa.d_create) BETWEEN ? and ?
{$cond}
ORDER by aa.c_code_ref,aa.dc_user_create_id";
    $columns = array(
        array('ลำดับ', 'row', 'num'), array('วันที่ทักท้วง', 'd_doc_date', 'date'), array('วันที่ส่งกลับ', 'd_receive_date', 'date'),
        array('เลขที่ตรวจรับ', 'c_code', ''), array('เลขที่ใบเบิกคลัง', 'c_code_ref', ''), array('ชื่อผู้ทำเบิกในระบบ', 'po_emp_name', ''),
        array('ชื่อที่ใช้เบิก', 'emp', ''), array('ชื่อผู้ทักท้วง', 'emp_tt', ''), array('ผู้ขายผู้รับจ้าง', 'dc_creditor', ''),
        array('เหตุผลในการทักท้วง', 'c_comment', 'wide'),
    );
    $title = 'รายงานข้อมูลการทักท้วง';
} else {
    $sql = "select
ROW_NUMBER() OVER (ORDER BY aa.i_status desc ,a.c_code_ref,aa.dc_user_create_id ) AS row
,CONVERT(date,aa.d_receive_date) as d_receive_date
,CONVERT(date,aa.d_doc_date) as d_doc_date
,CONVERT(date,a.d_create ) as d_create
,isnull(aa.i_status,0) as i_status
,b.c_code
,a.po_working_hdr_id
,a.c_code_ref
,(select c_full_name from dc_user where dc_user_id =  b.dc_user_create_id ) as emp
,(Select c_full_name from NMU_DATACENTER..dc_user where dc_user_id = aa.dc_user_create_id ) as po_emp_name
,(select c_full_name from nmu..dc_user where dc_user_id =  a.dc_user_create_id ) as emp_tt
,(Select inv_name from nmu..dc_creditor where dc_creditor_id = b.dc_creditor_id ) as dc_creditor
,REPLACE(REPLACE(aa.c_comment, CHAR(13), ''), CHAR(10), ' ') as c_comment
,isnull(REPLACE(REPLACE(a.c_comment, CHAR(13), ''), CHAR(10), ' '),'') as c_name
,aa.po_working_item_id
from NMU_EIS..po_working_hdr a
left join ( select
aa.po_working_hdr_id
,aa.i_status
,isnull((select top 1    c_comment from NMU_EIS..po_working_item where po_working_item_id = max(aa.po_working_item_id)  ),'-')  as c_comment
,(select top 1    po_working_item_id from NMU_EIS..po_working_item where po_working_item_id = max(aa.po_working_item_id)  ) as po_working_item_id
,(select top 1    CONVERT(date,d_doc_date) from NMU_EIS..po_working_item where po_working_item_id = max(aa.po_working_item_id)  ) as d_doc_date
,(select top 1    CONVERT(date,d_receive_date) from NMU_EIS..po_working_item where po_working_item_id = max(aa.po_working_item_id)  ) as d_receive_date
,(select top 1    dc_user_create_id from NMU_EIS..po_working_item where po_working_item_id = max(aa.po_working_item_id)  ) as dc_user_create_id
 from
NMU_EIS..po_working_item aa
where aa.i_status =3
GROUP BY
aa.i_status,
aa.po_working_hdr_id
 ) aa
on a.po_working_hdr_id = aa.po_working_hdr_id and a.i_enable = 1
left join sp_check_period_hdr b on b.po_working_hdr_id = a.po_working_hdr_id
left join sp_tor_contract c on b.sp_tor_contract_id = c.sp_tor_contract_id
left join sp_tor  d on d.tor_id = c.sp_tor_id
where
d.dc_cost_id = 38
and CONVERT(date,a.d_create) BETWEEN ? and ?
{$cond}
ORDER by aa.i_status desc ,a.c_code_ref,aa.dc_user_create_id";
    $columns = array(
        array('ลำดับ', 'row', 'num'), array('สถานะ', 'status_txt', ''), array('วันที่ส่งเบิก', 'd_create', 'date'),
        array('เลขที่ตรวจรับ', 'c_code', ''), array('เลขที่ใบเบิกคลัง', 'c_code_ref', ''), array('ชื่อผู้ทำเบิกในระบบ', 'emp_tt', ''),
        array('ชื่อที่ใช้เบิก', 'emp', ''), array('ผู้ขายผู้รับจ้าง', 'dc_creditor', ''), array('ชื่อรายการ', 'c_name', 'wide'),
        array('ชื่อผู้ทักท้วง', 'po_emp_name', ''), array('วันที่ส่งกลับ', 'd_receive_date', 'date'), array('วันที่ทักท้วง', 'd_doc_date', 'date'),
        array('เหตุผลในการทักท้วง', 'c_comment', 'wide'),
    );
    $title = 'รายงานข้อมูลการเบิกและทักท้วง';
}

$rows = array();
$nProtest = 0;
$nPass = 0;
if ($error === '') {
    @set_time_limit(300);
    $stmt = $db->QueryParam($sql, $params);
    if (!$stmt) {
        $error = 'โหลดรายงานไม่สำเร็จ กรุณาลองใหม่';
    } else {
        while ($r = $db->Fetch($stmt)) {
            foreach (array('d_receive_date', 'd_doc_date', 'd_create') as $k) {
                if (isset($r[$k]) && $r[$k] instanceof DateTimeInterface) $r[$k] = $r[$k]->format('Y-m-d');
            }
            if ($type === 2) {
                $isProtest = (int) $r['i_status'] === 3;
                $r['status_txt'] = $isProtest ? 'ทักท้วง' : 'ปกติ';
                $isProtest ? $nProtest++ : $nPass++;
            }
            $rows[] = $r;
        }
    }
}

// ---------- Excel ----------
if ($isXlsx) {
    if ($error !== '') {
        http_response_code($error === 'ไม่มีสิทธิ์ดูข้อมูลของพนักงานที่เลือก' ? 403 : 500);
        header('Content-Type: text/plain; charset=utf-8');
        exit($error);
    }
    // รูปแบบเดียวกับ Export Excel ของรายงาน KPI: แถวแรกเป็นหัวคอลัมน์ (ตรึงแถว + Filter/Sort) แล้วตามด้วยข้อมูล สรุปท้ายนอกช่วง Filter
    $x = array(
        array_map(function ($c) { return $c[0]; }, $columns),
    );
    foreach ($rows as $r) {
        $line = array();
        foreach ($columns as $c) {
            $v = $r[$c[1]] ?? '';
            $line[] = $c[2] === 'num' ? (int) $v : ($c[2] === 'date' ? rpDate($v) : (string) $v);
        }
        $x[] = $line;
    }
    $x[] = array();
    $x[] = $type === 2
        ? array('รายการทักท้วง', $nProtest, 'รายการผ่าน', $nPass, 'รวม', $nProtest + $nPass)
        : array('รวม', count($rows), 'รายการ');
    $x[] = array('ชื่อพนักงาน', $empName, 'วันที่ทักท้วง', rpLongDate($dateS), 'ถึง', rpLongDate($dateE));
    $content = kpiXlsx($x, count($rows));
    header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
    header('Content-Disposition: attachment; filename="' . ($type === 2 ? 'RepProtest2' : 'RepProtest') . '-' . $dateS . '_' . $dateE . '.xlsx"');
    header('Cache-Control: no-store');
    echo $content;
    exit;
}

// ---------- HTML ----------
$thaiDays = array('อาทิตย์', 'จันทร์', 'อังคาร', 'พุธ', 'พฤหัสบดี', 'ศุกร์', 'เสาร์');
$printDate = 'วัน' . $thaiDays[(int) date('w')] . 'ที่ ' . rpLongDate($today);
?>
<!doctype html>
<html lang="th">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title><?= rpH($title) ?></title>
<style>
body{margin:0;padding:12px;font:13px Tahoma,Arial,sans-serif;color:#15428b;background:#f5f5f5}
.toolbar{display:flex;gap:8px;margin-bottom:10px}
.toolbar button{font:12px Tahoma,sans-serif;padding:5px 12px;border:1px solid #99bbe8;background:#dfe8f6;color:#15428b;border-radius:3px;cursor:pointer}
.sheet{background:#fff;border:1px solid #99bbe8;padding:16px;color:#000}
.head{text-align:center;font-size:16px;font-weight:bold;line-height:1.6}
.meta{display:flex;justify-content:space-between;flex-wrap:wrap;gap:6px;margin:10px 0 8px}
.scroll{overflow:auto}
table{border-collapse:collapse;width:100%;font-size:12px}
th,td{border:1px solid #777;padding:4px 6px;vertical-align:top}
th{background:#dfe8f6;white-space:nowrap}
td.num{text-align:center}td.date{white-space:nowrap;text-align:center}td.wide{min-width:260px}
tr.protest td{background:#fff3f3}
.sum{margin-top:8px;display:flex;gap:24px;font-weight:bold}
.error{color:#c00;font-weight:bold}
.note{color:#555;font-size:11px;margin-top:8px}
@media print{body{padding:0;background:#fff}.toolbar,.note{display:none}.sheet{border:0;padding:0}.scroll{overflow:visible}@page{size:A4 landscape;margin:8mm}th{background:#eee!important;-webkit-print-color-adjust:exact;print-color-adjust:exact}}
</style>
</head>
<body>
<div class="toolbar"><button type="button" onclick="window.print()">พิมพ์ / บันทึก PDF</button></div>
<div class="sheet">
  <div class="head">มหาวิทยาลัยนวมินทราธิราช คณะแพทยศาสตร์วชิรพยาบาล<br><?= rpH($title) ?></div>
  <div class="meta">
    <span>ชื่อพนักงาน : <?= rpH($empName) ?> &nbsp; วันที่ทักท้วง <?= rpH(rpLongDate($dateS)) ?> ถึง <?= rpH(rpLongDate($dateE)) ?></span>
    <span><?= rpH($printDate) ?></span>
  </div>
<?php if ($error !== ''): ?>
  <p class="error" role="alert"><?= rpH($error) ?></p>
<?php else: ?>
  <div class="scroll"><table>
    <thead><tr><?php foreach ($columns as $c): ?><th><?= rpH($c[0]) ?></th><?php endforeach ?></tr></thead>
    <tbody>
<?php foreach ($rows as $r): ?>
      <tr<?= $type === 2 && (int) $r['i_status'] === 3 ? ' class="protest"' : '' ?>><?php foreach ($columns as $c): $v = $r[$c[1]] ?? ''; ?><td class="<?= rpH($c[2]) ?>"><?= rpH($c[2] === 'date' ? rpDate($v) : $v) ?></td><?php endforeach ?></tr>
<?php endforeach ?>
<?php if (!$rows): ?>
      <tr><td colspan="<?= count($columns) ?>" style="text-align:center">ไม่พบข้อมูลตามเงื่อนไข</td></tr>
<?php endif ?>
    </tbody>
  </table></div>
  <div class="sum">
<?php if ($type === 2): ?>
    <span>รายการทักท้วง : <?= number_format($nProtest) ?></span><span>รายการผ่าน : <?= number_format($nPass) ?></span><span>รวม : <?= number_format($nProtest + $nPass) ?></span>
<?php else: ?>
    <span>รวม : <?= number_format(count($rows)) ?> รายการ</span>
<?php endif ?>
  </div>
<?php endif ?>
  <p class="note">ขอบเขตข้อมูล: <?= rpH($scope === 'all' ? 'ทั้งฝ่าย' : ($scope === 'dept' ? 'เฉพาะสายงานของผู้ใช้' : 'เฉพาะของผู้ใช้')) ?> · เรียกรายงาน <?= rpH(date('d/m/Y H:i')) ?></p>
</div>
<?php if ($autoPrint && $error === ''): ?><script>window.addEventListener('load',function(){window.print();});</script><?php endif ?>
</body>
</html>
