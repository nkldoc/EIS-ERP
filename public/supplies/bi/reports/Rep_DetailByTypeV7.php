<?php
include("../api/List_DetailBgV6.php");
include("../../lib/export/exportUtil.php");

$export = new exportUtil();
$title = defined('CUSTOMER_NAME_TH') ? CUSTOMER_NAME_TH : 'รายงาน';
$year_en = (int)($_REQUEST['yearEn'] ?? $_REQUEST['year_en'] ?? date('Y'));
$year_th = $year_en + 543;
$summaryStatusLabels = array('unassigned'=>'ยังไม่จ่ายงาน (ปกติ)', 'assigned'=>'จ่ายงานแล้ว (ปกติ)', 'continuing'=>'โครงการต่อเนื่อง', 'other'=>'อื่น ๆ');
$summaryStatus = $summaryStatusLabels[$_REQUEST['assignment_status'] ?? ''] ?? 'ทุกสถานะที่เลือก';
$summaryPeriod = ($_REQUEST['all_summary_years'] ?? '') === '1' ? 'ทุกปีงบประมาณตั้งแต่ 2566' : 'ปีงบประมาณ ' . $year_th;
$isYearlyDrilldown = (string)($_REQUEST['Performance_Summary'] ?? '') === '1';
$monthNames=array(1=>'มกราคม',2=>'กุมภาพันธ์',3=>'มีนาคม',4=>'เมษายน',5=>'พฤษภาคม',6=>'มิถุนายน',7=>'กรกฎาคม',8=>'สิงหาคม',9=>'กันยายน',10=>'ตุลาคม',11=>'พฤศจิกายน',12=>'ธันวาคม');
$summaryMonthLabel='ทุกเดือน';
if(isset($_REQUEST['fiscal_months'])){
    $monthLabels=array();
    foreach(explode(',',(string)$_REQUEST['fiscal_months']) as $month){
        if(!ctype_digit($month)||(int)$month<1||(int)$month>12)continue;
        $m=(int)$month;$m=$m<=3?$m+9:$m-3;$monthLabels[]=$monthNames[$m];
    }
    $summaryMonthLabel=$monthLabels?implode(', ',array_unique($monthLabels)):'ไม่เลือกเดือน';
}elseif(($_REQUEST['all_months']??'')!=='1'&&isset($_REQUEST['month'])){
    $summaryMonthLabel=$monthNames[(int)$_REQUEST['month']]??'ไม่ระบุเดือน';
}

// ดึงข้อมูล
$data_json = List_QueryParam();
$data_arr = json_decode($data_json, true);
$data = $data_arr["data"] ?? [];
$selectedWorkline=is_scalar($_REQUEST['workline_id']??'')?(string)($_REQUEST['workline_id']??''):'';
$summaryWorklineLabel='รวมทุกสายงาน';
if($selectedWorkline!==''){
    $summaryWorklineLabel=$selectedWorkline==='0'?'ยังไม่ระบุสายงาน':'สายงานที่เลือก';
    foreach($data as $worklineRow){if((string)($worklineRow['workline_id']??0)===$selectedWorkline){$summaryWorklineLabel=$worklineRow['dc_department']?:'ยังไม่ระบุสายงาน';break;}}
}

// คำนวณยอดรวมสำหรับ Summary Cards
$total_count = count($data);
$total_amount = 0;
foreach ($data as $row) {
	$total_amount += isset($row['f_amt']) ? floatval($row['f_amt']) : 0;
}

function thaiDate($dateStr)
{
	if (!$dateStr || $dateStr === '0000-00-00') return '-';
	$months = ["", "ม.ค.", "ก.พ.", "มี.ค.", "เม.ย.", "พ.ค.", "มิ.ย.", "ก.ค.", "ส.ค.", "ก.ย.", "ต.ค.", "พ.ย.", "ธ.ค."];
	$date = new DateTime($dateStr);
	return (int)$date->format("j") . " " . $months[(int)$date->format("n")] . " " . ((int)$date->format("Y") + 543);
}
?>
<!DOCTYPE html>
<html lang="th">

<head>
	<meta charset="UTF-8">
	<meta name="viewport" content="width=device-width, initial-scale=1" />
	<link rel="shortcut icon" href="../../images/favicon.ico" type="image/x-icon">
	<link rel="icon" href="../../images/favicon.ico" type="image/x-icon">
	<title>Pie Dashboard - ฝ่ายพัสดุ</title>

	<?php include("../lib/loadJs.php"); ?>
	<script src="../../ws_user/js/jquery.min.js"></script>
	<script src="../../js/echarts/echarts.js"></script>
	<script src="../bootstrap/bootstrap-4.6.2-dist/js/bootstrap.bundle.min.js"></script>
	<script src="../bootstrap/bootstrap-select-1.13.14/dist/js/bootstrap-select.min.js"></script>
	<script src="../../js/echarts/macarons.js"></script>
	<script src="../lib/xlsx.full.min.js"></script>
	<meta http-equiv="Content-Type" content="text/html; charset=utf-8" />
	<title><?php echo COMPANY_NAME; ?></title>

	<link rel="stylesheet" type="text/css" href="../../css/report_css.css" />
	<link rel="stylesheet" type="text/css" href="../css/report-style.css">

	<link rel="stylesheet" type="text/css" href="../bootstrap/bootstrap-4.6.2-dist/css/bootstrap.min.css">
	<link rel="stylesheet" type="text/css" href="../bootstrap/bootstrap-select-1.13.14/dist/css/bootstrap-select.min.css">

	<link rel="stylesheet" type="text/css" href="../css/report-style-table.css">
    <link rel="stylesheet" href="../css/ProcurementYearlyDrilldown.css?v=20261208-workline">


	<script type="text/javascript" src="../js/storeRep/storeRep.js?_dc<?= __VPRODUCT_; ?>"></script>

</head>

<body>
	<div class="container-fluid pt-4 pb-5">

		<div class="row mb-4">
			<div class="col-12 mb-3">
				<h4 class="font-weight-bold">รายละเอียดข้อมูล PR (<?= htmlspecialchars($summaryPeriod, ENT_QUOTES, 'UTF-8') ?>)</h4>
				<p class="text-muted"><?= isset($_REQUEST['Performance_Summary']) ? htmlspecialchars($summaryStatus . ' · ' . $summaryMonthLabel . ' · สายงาน: ' . $summaryWorklineLabel, ENT_QUOTES, 'UTF-8') : 'รายการใบขอซื้อ/ขอจ้างทั้งหมดในระบบ' ?></p>
			</div>

			<div class="col-md-3 col-sm-6 mb-3">
				<div class="stat-card" style="border-left-color: #4e73df;">
					<div class="stat-title">จำนวนรายการ (PR)</div>
					<div class="stat-value"><span id="yearlyDetailTotalCount"><?= number_format($total_count) ?></span> <small style="font-size:1rem;">รายการ</small></div>
				</div>
			</div>
			<div class="col-md-3 col-sm-6 mb-3">
				<div class="stat-card" style="border-left-color: #1cc88a;">
					<div class="stat-title">ยอดเงินรวม (บาท)</div>
					<div class="stat-value text-success" id="yearlyDetailTotalAmount"><?= number_format($total_amount, 2) ?></div>
				</div>
			</div>
		</div>

        <?php if ($isYearlyDrilldown): ?>
        <section id="yearlyDrilldown" class="yearly-drilldown-panel" aria-labelledby="yearlyDrilldownTitle">
            <div class="yearly-drilldown-heading"><div><span class="yearly-drilldown-breadcrumb">รายปี → สายงาน → วิธีการดำเนินงาน → PR</span><h2 id="yearlyDrilldownTitle">สรุป PR แยกสายงานและวิธีการดำเนินงาน</h2><p>คลิกจำนวนของสายงานหรือวิธีการดำเนินงานเพื่อดูรายการ PR · ใช้ช่วงปี เดือน และสถานะจากช่องที่เลือกในรายงาน</p></div><button type="button" id="showAllYearlyPrs" class="yearly-primary-button">ดู PR ทั้งหมด ↗</button></div>
            <div class="yearly-basic-filters" role="search" aria-label="ค้นหารายละเอียด PR">
                <label>สายงาน<select data-yearly-filter="workline"><option value="">รวมทุกสายงาน</option></select></label>
                <label>วิธีการดำเนินงาน<select data-yearly-filter="method"><option value="">รวมทุกวิธีดำเนินงาน</option></select></label>
                <label>เลข PR<input type="search" data-yearly-filter="pr" placeholder="เช่น PR25691000113"></label>
                <label>ชื่อเรื่อง / โครงการ<input type="search" data-yearly-filter="title" placeholder="ค้นหาชื่อเรื่อง PR"></label>
                <label>รายการพัสดุ / งาน<input type="search" data-yearly-filter="item" placeholder="ค้นหารายการย่อยใน PR"></label>
                <label>ชื่อพนักงาน<input type="search" data-yearly-filter="employee" placeholder="ชื่อเจ้าหน้าที่ผู้รับผิดชอบ"></label>
                <label class="yearly-global-filter">ค้นหาเพิ่มเติม<input type="search" data-yearly-filter="all" placeholder="สายงาน วิธีดำเนินงาน เลขสัญญา รับของ ตรวจรับ / AP"></label>
                <button type="button" id="resetYearlyPrFilters">ล้างตัวกรอง</button>
            </div>
            <p id="yearlyDrilldownCount" class="yearly-drilldown-count" role="status"></p>
            <div id="yearlyWorklineSummary" class="yearly-workline-grid"></div>
        </section>
        <?php endif; ?>
		<div class="card-custom" id="yearlyPrDetailPanel" <?= $isYearlyDrilldown ? 'hidden' : '' ?>>
            <?php if ($isYearlyDrilldown): ?>
            <div class="yearly-pr-selection"><div><h2 id="yearlySelectedScope">รายการ PR</h2><p id="yearlyPrResultCount" role="status"></p></div><button type="button" id="backToYearlyWorklines">← กลับไปสรุปสายงาน</button></div>
            <?php endif; ?>

			<div class="toolbar">
				<div class="d-flex align-items-center">
					<div class="search-box">
						<i class="search-icon">🔍</i>
						<input type="text" id="searchInput" class="form-control" placeholder="ค้นหา เลขที่ PR, รายการ, ผู้รับผิดชอบ...">
					</div>
				</div>
				<div>
					<button id="exportYearlyPrDetails" class="btn btn-success btn-sm rounded-pill px-3" onclick="exportToExcel()">
						<i class="mr-1">📊</i> Export Excel
					</button>
				</div>
			</div>

			<div class="table-responsive">
				<table class="table-modern" id="prTable">
					<thead>
						<tr>
							<th class="text-center" width="50">#</th>
							<th>เลขที่ PR</th>
							<th>ชื่อเรื่อง / โครงการ</th>
                            <th>รายการพัสดุ / งาน</th>
							<th>ประเภทความก้าวหน้า</th>
							<th>หน่วยงาน</th>
							<th>สถานะ</th>
							<th>แหล่งเงิน</th>
							<th>ผู้รับผิดชอบ</th>
							<th>สายงาน</th>
                            <th>วิธีการดำเนินงาน</th>
							<th class="text-right">เงินจอง PR (บาท)</th>
							<th class="text-right">เงินจองสัญญา</th>
						</tr>
					</thead>
					<tbody id="prTableBody">
						<?php if (count($data) > 0): ?>
							<?php foreach ($data as $i => $row):
								// Logic เลือกสี Badge ตามสถานะ (ตัวอย่าง)
								$status = $row['sp_status_hdr'] ?? '-';
                                $isContractReservation = (int)($row['i_type_bg'] ?? 0) === 10 && trim((string)($row['c_code'] ?? '')) === '';
                                if ($isContractReservation) $status = 'ขอออกเลขสัญญาก่อน (ยังไม่มี PR)';
                                $displayCode = trim((string)($row['c_code'] ?? '')) ?: (trim((string)($row['contract_code'] ?? '')) ?: 'ยังไม่ออกเลข PR');
                                $displayName = trim((string)($row['c_name'] ?? '')) ?: ($isContractReservation ? 'รายการขอออกเลขสัญญาก่อน' : 'ยังไม่ระบุชื่อรายการ');
								$badgeClass = 'bg-status-gray';
								if (strpos($status, 'e-GP') !== false) $badgeClass = 'bg-status-blue';
								elseif (strpos($status, 'อนุมัติ') !== false) $badgeClass = 'bg-status-green';
								elseif (strpos($status, 'รอ') !== false) $badgeClass = 'bg-status-orange';
							?>
								<tr>
									<td class="text-center text-muted"><?= $i + 1 ?></td>
									<td class="font-weight-bold text-primary <?= (int)($row['i_enabled'] ?? 1) === 2 ? 'pr-cancelled-code' : '' ?>"><?= htmlspecialchars($displayCode, ENT_QUOTES, 'UTF-8') ?><?php if ($isContractReservation): ?><small class="d-block text-muted">เลขสัญญา · ยังไม่มีเลข PR</small><?php endif; ?></td>
									<td style="vertical-align: top;">
										<div class="text-left" style="min-width: 350px; white-space: normal; word-wrap: break-word; line-height: 1.4;">
											<?= htmlspecialchars($displayName, ENT_QUOTES, 'UTF-8') ?>
										</div>
									</td>
                                    <td class="yearly-item-names"><?php if (!empty($row['item_names'])): ?><details><summary><?= count($row['item_names']) ?> รายการ</summary><ul><?php foreach ($row['item_names'] as $itemName): ?><li><?= htmlspecialchars($itemName, ENT_QUOTES, 'UTF-8') ?></li><?php endforeach; ?></ul></details><?php else: ?>—<?php endif; ?></td>
									<td>
										<small class="d-block text-muted"><?= $row['event_type'] ?? '-' ?></small>
										<?= $row['sp_event_detail'] ?? '' ?>
									</td>
									<td>
										<div style="font-size:0.9rem;"><?= $row['dc_cost_id2'] ?? '-' ?></div>
										<small class="text-muted"><?= $row['dc_sub_cost'] ?? '' ?></small>
									</td>
									<td>
										<span class="badge-custom <?= $badgeClass ?>"><?= htmlspecialchars($status, ENT_QUOTES, 'UTF-8') ?></span>
									</td>
									<td>
										<div style="font-size:0.9rem;"><?= $row['dc_expense_budget_type'] ?? '-' ?></div>
										<small class="text-muted"><?= $row['bg_expense'] ?? '' ?></small>
									</td>
									<td><?= $row['sp_emp'] ?? '-' ?></td>
									<td><?= $row['dc_department'] ?? '-' ?></td>
                                    <td><?= htmlspecialchars($row['method_name'] ?? 'ไม่ระบุวิธีดำเนินงาน', ENT_QUOTES, 'UTF-8') ?></td>
									<td class="text-right font-weight-bold"><?= number_format((float)$row['f_amt'], 2) ?></td>
									<td class="text-right text-muted">-</td>
								</tr>
							<?php endforeach; ?>
						<?php else: ?>
							<tr>
								<td colspan="17" class="text-center py-5">ไม่พบข้อมูล</td>
							</tr>
						<?php endif; ?>
					</tbody>
				</table>
			</div>

			<p id="yearlyPrNoResults" class="yearly-drilldown-empty" hidden>ไม่พบ PR ในสายงาน / วิธีดำเนินงานและตัวกรองที่เลือก</p>
			<div class="p-3 text-right text-muted small border-top">
				ข้อมูล ณ วันที่ <?= date("d/m/Y H:i") ?>
			</div>
		</div>
	</div>

	<script>
		// 1. Search Function
		$(document).ready(function() {
			$("#searchInput").on("keyup", function() {
				var value = $(this).val().toLowerCase();
				$("#prTableBody tr").filter(function() {
					$(this).toggle($(this).text().toLowerCase().indexOf(value) > -1)
				});
			});
		});

		// 2. Export Excel Function
		function exportToExcel() {
            if(<?= $isYearlyDrilldown ? 'true' : 'false' ?> && window.procurementYearlyDrilldown){window.procurementYearlyDrilldown.exportVisible();return;}
			var wb = XLSX.utils.table_to_book(document.getElementById('prTable'), {
				display: true,
				sheet: "PR Data"
			});
			var wbout = XLSX.write(wb, {
				bookType: 'xlsx',
				bookSST: true,
				type: 'binary'
			});

			function s2ab(s) {
				var buf = new ArrayBuffer(s.length);
				var view = new Uint8Array(buf);
				for (var i = 0; i < s.length; i++) view[i] = s.charCodeAt(i) & 0xFF;
				return buf;
			}
			// สร้าง Blob และ Download
			var blob = new Blob([s2ab(wbout)], {
				type: "application/octet-stream"
			});
			var url = window.URL.createObjectURL(blob);
			var anchor = document.createElement("a");
			anchor.href = url;
			anchor.download = "PR_Report_<?= date('Ymd_Hi') ?>.xlsx";
			anchor.click();
			window.URL.revokeObjectURL(url);
		}
	</script>
    <link rel="stylesheet" href="../css/ProcurementDetailTools.css?v=20261209-cancelled">
    <script src="../js/ProcurementReportFilters.js?v=20261208-1"></script>
    <script src="../js/ProcurementDetailTools.js?v=20261209-cancelled"></script>
    <script src="../js/ProcurementYearlyDrilldown.js?v=20261208-workline"></script>
    <script>
    (function(){
        var rows=<?= json_encode($data, JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT|JSON_UNESCAPED_UNICODE) ?>;
        window.procurementDetailTools.appendDocuments('prTableBody',rows);
        if(<?= $isYearlyDrilldown ? 'true' : 'false' ?>)window.procurementYearlyDrilldown.mount(rows,{workline:<?= json_encode($selectedWorkline, JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT) ?>});
        else window.procurementDetailTools.attach('prTableBody',rows);
        var legacy=document.getElementById('searchInput');
        if(legacy&&legacy.closest('.search-box'))legacy.closest('.search-box').hidden=true;
    }());
    </script>
</body>

</html>
