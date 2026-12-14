<?php
// นำเข้าไฟล์แผนงบประมาณ (Excel ทะเบียนคุมการใช้จ่ายงปม.) -> sp_plan_budget  เพื่อให้แดชบอร์ดตรงกับ Excel
// ใช้ API ../api/mnBudgetPlanImport.php (สิทธิ์: ผู้ดูแลระบบ / จัดสรรงบประมาณพัสดุ)
if (!defined('__VPRODUCT_')) define('__VPRODUCT_', time());
?>
<!DOCTYPE html>
<html lang="th">
<head>
	<meta charset="utf-8" />
	<meta name="viewport" content="width=device-width, initial-scale=1" />
	<link rel="shortcut icon" href="../../images/favicon.ico" type="image/x-icon">
	<title>นำเข้าไฟล์แผนงบประมาณ</title>
	<link rel="stylesheet" type="text/css" href="../bootstrap/bootstrap-4.6.2-dist/css/bootstrap.min.css">
	<style>
		body { background:#f4f6fb; font-family:"Tahoma","Sarabun",sans-serif; }
		.pi-wrap { max-width:1100px; margin:18px auto; padding:0 14px; }
		.pi-card { background:#fff; border:1px solid #dfe3ec; border-radius:8px; padding:16px 18px; margin-bottom:14px; }
		.pi-card h5 { font-size:16px; margin:0 0 10px; color:#1a3d8f; }
		.pi-k { display:inline-block; min-width:150px; margin:4px 10px 4px 0; padding:8px 12px; border:1px solid #cfd6e6; border-radius:6px; background:#f8faff; }
		.pi-k small { display:block; color:#6c757d; }
		.pi-k b { font-size:15px; }
		.pi-n { text-align:right; font-variant-numeric:tabular-nums; }
		.pi-warn { color:#b71c1c; }
		table.pi-t { width:100%; font-size:13px; border-collapse:collapse; }
		table.pi-t th, table.pi-t td { border:1px solid #dfe3ec; padding:4px 8px; }
		table.pi-t th { background:#eef2fb; }
		#piMsg { margin-top:8px; }
	</style>
</head>
<body>
<div class="pi-wrap">
	<h4>📥 นำเข้าไฟล์แผนงบประมาณ (Excel ทะเบียนคุมการใช้จ่ายงปม.)</h4>
	<div class="text-muted mb-2" style="font-size:13px">อัปโหลดไฟล์ .xlsx ล่าสุด เลือกชีต ดูตัวอย่างเทียบกับข้อมูลในระบบ แล้วกดนำเข้า — แดชบอร์ดจะตรงกับ Excel ทันที (ระบบสำรองข้อมูลเดิมให้ก่อนนำเข้าทุกครั้ง)
		&nbsp;<a href="Budget_Procurement_Summary.php?year_th=2570&year_en=2027&asset_plan=06">← กลับแดชบอร์ด</a></div>

	<div class="pi-card">
		<h5>1) อัปโหลดไฟล์</h5>
		<input type="file" id="piFile" accept=".xlsx" class="mr-2">
		<button class="btn btn-primary btn-sm" id="piUpload">อัปโหลดและอ่านรายชื่อชีต</button>
		<div id="piMsg"></div>
	</div>

	<div class="pi-card" id="piStep2" style="display:none">
		<h5>2) เลือกชีตและปีงบประมาณ</h5>
		<div class="form-inline">
			<label class="mr-2">ชีต:</label>
			<select id="piSheet" class="form-control form-control-sm mr-3" style="max-width:480px"></select>
			<label class="mr-2">ปีงบประมาณ (พ.ศ.):</label>
			<input id="piYear" class="form-control form-control-sm mr-3" style="width:90px" value="2570">
			<button class="btn btn-info btn-sm" id="piPreview">ดูตัวอย่าง (ยังไม่แก้ข้อมูล)</button>
		</div>
		<div id="piCand" class="mt-3"></div>
	</div>

	<div id="piPreviewBox" style="display:none">
		<div class="pi-card">
			<h5>3) ตัวอย่างผลนำเข้า</h5>
			<div id="piSummary"></div>
		</div>
		<div class="pi-card" id="piDiffCard">
			<h5>ตัวอย่างรายการที่จะเปลี่ยน (สูงสุด 25 แผน)</h5>
			<div id="piDiff"></div>
		</div>
		<div class="pi-card">
			<button class="btn btn-success" id="piApply">✔ นำเข้าลงระบบ</button>
			<span class="text-muted ml-2" style="font-size:12px">ระบบสำรอง sp_plan_budget ของปีนั้นเป็นตาราง bak_plan_budget_import_วันเวลา ก่อนนำเข้า และทำเป็น transaction เดียว</span>
			<div id="piApplyMsg" class="mt-2"></div>
		</div>
	</div>

	<div class="pi-card">
		<h5>ประวัติการนำเข้า (10 ครั้งล่าสุด)</h5>
		<div id="piLog" style="font-size:13px">กำลังโหลด...</div>
	</div>
</div>
<script src="../js/Budget_Plan_Import.js?_dc=<?= __VPRODUCT_; ?>"></script>
</body>
</html>
