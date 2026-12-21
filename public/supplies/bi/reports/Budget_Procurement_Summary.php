<?php
// สรุปรายงานยอดปริมาณการจัดซื้อจัดจ้าง — ดึงข้อมูลชุดเดียวกับ Budget_Monitoring_Dashboard
if (!defined('__VPRODUCT_')) define('__VPRODUCT_', time());
?>
<!DOCTYPE html>
<html lang="th">
<head>
	<meta charset="utf-8" />
	<meta name="viewport" content="width=device-width, initial-scale=1" />
	<link rel="shortcut icon" href="../../images/favicon.ico" type="image/x-icon">
	<title>แดชบอร์ดสรุปภาพรวมและประสิทธิภาพการจัดซื้อจัดจ้าง</title>
	<script src="../../ws_user/js/jquery.min.js"></script>
	<script src="../../js/echarts/echarts.js"></script>
	<link rel="stylesheet" type="text/css" href="../bootstrap/bootstrap-4.6.2-dist/css/bootstrap.min.css">
	<link rel="stylesheet" type="text/css" href="../css/Budget_Procurement_Summary.css?_dc<?= __VPRODUCT_; ?>">
</head>
<body>
<div class="ps-wrap">
	<div class="ps-title">
		<span>📊 แดชบอร์ดสรุปภาพรวมและประสิทธิภาพการจัดซื้อจัดจ้าง ประจำปีงบประมาณ <span id="psYearLabel">-</span></span>
		<span id="psPlanBar" class="ps-fundbar"></span>
		<select id="psYear" class="ps-year"></select>
	</div>

	<div id="psLoading" class="ps-loading">กำลังโหลดข้อมูล...</div>

	<div id="psBody" style="display:none">
		<div id="psFundBar" class="ps-fundbar"></div>

		<!-- KPI -->
		<div class="ps-kpis">
			<div class="ps-kpi">
				<div class="ps-kpi-t">1. ยอดงบประมาณจัดสรรรวม</div>
				<div class="ps-kpi-s" id="kpiBudgetSub">-</div>
				<div class="ps-kpi-v" id="kpiBudget">-</div>
			</div>
			<div class="ps-kpi">
				<div class="ps-kpi-t">2. ยอดการจองเงิน</div>
				<div class="ps-kpi-s" id="kpiReserveSub">-</div>
				<div class="ps-kpi-v" id="kpiReserve">-</div>
			</div>
			<div class="ps-kpi ps-kpi-green">
				<div class="ps-kpi-t">3. ยอดคงเหลือหลังขออนุมัติ</div>
				<div class="ps-kpi-s" id="kpiAfterReserveSub">-</div>
				<div class="ps-kpi-v ps-green" id="kpiAfterReserve">-</div>
			</div>
			<div class="ps-kpi">
				<div class="ps-kpi-t">4. ยอดทำสัญญา</div>
				<div class="ps-kpi-s" id="kpiContractSub">-</div>
				<div class="ps-kpi-v" id="kpiContract">-</div>
			</div>
			<div class="ps-kpi ps-kpi-green">
				<div class="ps-kpi-t">5. ยอดคงเหลือหลังการทำสัญญา</div>
				<div class="ps-kpi-s" id="kpiSaveSub">-</div>
				<div class="ps-kpi-v ps-green" id="kpiSave">-</div>
			</div>
			<div class="ps-kpi" id="kpiBox6" style="display:none">
				<div class="ps-kpi-t">6.</div>
				<div class="ps-kpi-s" id="kpiExtraSub">-</div>
				<div class="ps-kpi-v" id="kpiExtra">-</div>
			</div>
			<div class="ps-kpi" id="kpiBox7" style="display:none">
				<div class="ps-kpi-t">7.</div>
				<div class="ps-kpi-s" id="kpiExtra2Sub">-</div>
				<div class="ps-kpi-v" id="kpiExtra2">-</div>
			</div>
			<div class="ps-kpi" id="kpiBox8" style="display:none">
				<div class="ps-kpi-t">8.</div>
				<div class="ps-kpi-s" id="kpiExtra3Sub">-</div>
				<div class="ps-kpi-v" id="kpiExtra3">-</div>
			</div>
		</div>

		<div id="psXlNote" class="ps-xlnote" style="display:none"></div>
		<!-- สถานะรหัสแผน (05/06) : จำนวน PR และจำนวนแผน -->
		<div class="ps-kpis ps-kpis4">
			<div class="ps-kpi ps-st" data-st="0" style="background:#e8edfb;border-color:#3454d1"><div class="ps-kpi-t" style="color:#3454d1;font-weight:bold">ทั้งหมด</div><div class="ps-kpi-s">ทุกสถานะ</div><div class="ps-kpi-v" id="stAll" style="color:#3454d1">-</div></div>
			<div class="ps-kpi ps-st" data-st="1" style="background:#e8f5e9;border-color:#2e7d32"><div class="ps-kpi-t" style="color:#2e7d32;font-weight:bold">1 จองเงินแล้ว</div><div class="ps-kpi-s">สถานะ: จองเงินแล้ว</div><div class="ps-kpi-v" id="stRecv" style="color:#2e7d32">-</div></div>
			<div class="ps-kpi ps-st" data-st="2" style="background:#eeeeee;border-color:#616161"><div class="ps-kpi-t" style="color:#616161;font-weight:bold">2 ยังไม่ได้รับเรื่อง</div><div class="ps-kpi-s">สถานะในไฟล์ Excel: ยังไม่ได้รับเรื่อง</div><div class="ps-kpi-v" id="stNone" style="color:#616161">-</div></div>
			<div class="ps-kpi ps-st" data-st="3" style="background:#fff3e0;border-color:#e65100"><div class="ps-kpi-t" style="color:#e65100;font-weight:bold">3 รอการจองเงิน</div><div class="ps-kpi-s">สถานะ: รอการจองเงิน</div><div class="ps-kpi-v" id="stWait" style="color:#e65100">-</div></div>
			<div class="ps-kpi ps-st" data-st="4" style="background:#ffebee;border-color:#c62828"><div class="ps-kpi-t" style="color:#c62828;font-weight:bold">4 ยกเลิก</div><div class="ps-kpi-s">สถานะในไฟล์ Excel: ยกเลิก</div><div class="ps-kpi-v" id="stCancel" style="color:#c62828">-</div></div>
		</div>
		<div id="stDetail" style="display:none;margin:0 16px 8px"></div>

		<div class="ps-row">
			<div class="ps-col">
				<div class="ps-h">📌 สรุปเปรียบเทียบตามแผนและนอกแผน</div>
				<table class="ps-tbl" id="tblPlan"></table>
				<div class="ps-h ps-h2">📊 กราฟเปรียบเทียบงบประมาณจัดสรรกับยอดทำสัญญาจริง</div>
				<div id="chartPlan" class="ps-chart"></div>
			</div>
			<div class="ps-col">
				<div class="ps-h">📌 สรุปการใช้จ่ายแยกตามแหล่งเงิน</div>
				<table class="ps-tbl" id="tblFund"></table>
				<div class="ps-h ps-h2">🍩 สัดส่วนยอดที่ใช้ (จองแล้ว) แยกตามแหล่งเงิน · คลิกเพื่อกรองกราฟประเภท</div>
				<div id="chartFund" class="ps-chart"></div>
			</div>
		</div>

		<div class="ps-row">
			<div class="ps-col ps-col-wide">
				<div class="ps-h">📌 สรุปการใช้จ่ายตามประเภทค่าใช้จ่าย (คลิกหมวดเพื่อดูรายการ)</div>
				<table class="ps-tbl" id="tblType"></table>
			</div>
			<div class="ps-col ps-col-narrow">
				<div class="ps-h">📊 กราฟยอดที่ใช้แยกตามประเภทค่าใช้จ่าย (ตามแหล่งเงินที่เลือก)</div>
				<div id="chartType" class="ps-chart ps-chart-tall"></div>
			</div>
		</div>
	</div>
</div>
<script type="text/javascript" src="../js/Budget_Procurement_Summary.js?_dc<?= __VPRODUCT_; ?>"></script>
</body>
</html>
