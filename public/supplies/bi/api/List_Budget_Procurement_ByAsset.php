<?php
// รายการแผน 05-/06- สำหรับหน้า Budget_Procurement_ByAsset
// ข้อมูลแผน (ชื่อรายการ/งบ/ภาควิชา/สถานะ) อยู่ที่ NMU_ERP..sp_plan_budget
//   (นำเข้าจากไฟล์ แผน 06 ปี 2570 ดู dc/scriptBaseUpdate/sp_plan_budget_06_2570.sql)
// ส่งแผนทั้งหมด (ทุกสถานะ) พร้อมสถานะ 1 รับเรื่องแล้ว / 2 ยังไม่ได้รับเรื่อง / 3 รอดำเนินการ / 4 ยกเลิก ให้หน้าจอกรองเอง
// ข้อมูล PR (เลข PR/เลขที่หนังสือ/ยอด) ใช้ค่าจากระบบก่อน ถ้าไม่มีใช้ค่าจากไฟล์
include("../../conf/config.php");
include("../../lib/database/DatabaseServer.php");

$db = new DatabaseServer();

function List_ByAsset()
{
	global $db;

	$yearTh = isset($_REQUEST['year_th']) ? intval($_REQUEST['year_th']) : (date('Y') + 543);
	$yearEn = isset($_REQUEST['year_en']) ? intval($_REQUEST['year_en']) : ($yearTh - 543);

	// คอลัมน์จากไฟล์ Excel (ติดตั้งด้วย dc/scriptBaseUpdate/sp_plan_budget_excel_import.sql) ถ้ายังไม่มีให้เป็น NULL
	$hasXl = intval($db->GetDataBySQL("select case when col_length('NMU_ERP.dbo.sp_plan_budget', 'i_seq') is not null then 1 else 0 end", array())) === 1;
	$xlSel = $hasXl
		? ", b.f_approve_amt AS xl_approve, b.f_remain AS xl_remain, b.i_seq, b.f_remain_wip, b.f_remain_notstart, b.f_cancel_amt"
		: ", CAST(NULL AS decimal(18,2)) AS xl_approve, CAST(NULL AS decimal(18,2)) AS xl_remain, CAST(NULL AS int) AS i_seq, CAST(NULL AS decimal(18,2)) AS f_remain_wip, CAST(NULL AS decimal(18,2)) AS f_remain_notstart, CAST(NULL AS decimal(18,2)) AS f_cancel_amt";

	// หมายเหตุจากชีตแผน 05/06 (เช่น รอวาระเงินบริจาค) ใช้เมื่อมีคอลัมน์แล้ว (migration 2026-12-03_sp_plan_budget_sheet_remark.sql)
	$hasRemark = intval($db->GetDataBySQL("select case when col_length('NMU_ERP.dbo.sp_plan_budget', 'c_sheet_remark') is not null then 1 else 0 end", array())) === 1;
	$remarkSel = $hasRemark ? ", b.c_sheet_remark AS sheet_remark" : ", CAST(NULL AS nvarchar(500)) AS sheet_remark";
	// วันที่จองเงินตามชีต (คอลัมน์ "วันที่จองเงิน") เก็บเป็น ค.ศ. แสดงผลเป็น พ.ศ.
	$hasRdate = intval($db->GetDataBySQL("select case when col_length('NMU_ERP.dbo.sp_plan_budget', 'd_sheet_reserve_date') is not null then 1 else 0 end", array())) === 1;
	$remarkSel .= $hasRdate ? ", b.d_sheet_reserve_date AS sheet_reserve_date" : ", CAST(NULL AS date) AS sheet_reserve_date";
	// วันที่จองจริงจากระบบ (วันที่สร้างรายการจองของ PR ที่ผูกแผนนี้) ใช้เสริมเมื่อชีตไม่มีวันที่
	// หมวดเงินตามชีต (เช่น ครุภัณฑ์การแพทย์ / ครุภัณฑ์การศึกษา)
	$hasCat = intval($db->GetDataBySQL("select case when col_length('NMU_ERP.dbo.sp_plan_budget', 'c_sheet_category') is not null then 1 else 0 end", array())) === 1;
	$remarkSel .= $hasCat ? ", b.c_sheet_category AS sheet_category" : ", CAST(NULL AS nvarchar(100)) AS sheet_category";
	$remarkSel .= ", (SELECT CAST(MIN(r.d_create) AS date) FROM NMU_EIS..bg_reserve_money r INNER JOIN NMU_ERP..sp_tor_plan p ON p.tor_id = r.pr_id AND p.i_enabled = 1 AND p.plan_code = b.plan_code WHERE r.i_sys = 1 AND r.i_enable = 1 AND r.i_reserve = 1 AND ISNULL(r.i_last, 0) = 1 AND r.i_year = {$yearEn}) AS sys_reserve_date";
	$hasSplit = intval($db->GetDataBySQL("select case when col_length('NMU_ERP.dbo.sp_plan_budget', 'c_fund_split') is not null then 1 else 0 end", array())) === 1;
	$remarkSel .= $hasSplit ? ", b.c_fund_split AS fund_split_json" : ", CAST(NULL AS nvarchar(max)) AS fund_split_json";
	// plan_prefix=05- ใช้ให้ตัวซิงก์ชีตเรียกเร็ว (ดึงเฉพาะแผน 05) ค่าอื่นหรือไม่ส่ง = ทั้ง 05 และ 06 เหมือนเดิม
	$xPlanFilter = (($_REQUEST['plan_prefix'] ?? '') === '05-') ? "p.plan_code LIKE '05-%'" : "1 = 1";
		$planFilter = (($_REQUEST['plan_prefix'] ?? '') === '05-') ? "b.plan_code LIKE '05-%'" : "(b.plan_code LIKE '05-%' OR b.plan_code LIKE '06-%')";
	$sql = "SET NOCOUNT ON
-- PR ที่มีรหัส 05/06 เท่านั้น (ย่อจากตาราง sp_tor ทั้งหมดเพื่อให้ subquery ด้าน CHARINDEX เร็วขึ้น)
-- รหัสแผนที่ตัว PR พิมพ์มีเว้นวรรคหลังขีด (เช่น 06- BMS-000-001-2570) ยังนับว่าตรงรหัสแผน: ตัดเว้นวรรคส่วนนี้ทิ้งตอนเทียบ
SELECT tor_id, c_code, REPLACE(REPLACE(plan_code, '05- ', '05-'), '06- ', '06-') AS plan_code, i_enabled, i_type_bg INTO #tor_pc FROM NMU_ERP..sp_tor WHERE plan_code LIKE '%05-%' OR plan_code LIKE '%06-%';
SELECT
	b.plan_code
	, b.c_group_name
	, b.c_name AS plan_name
	, b.f_budget
	-- แผน 06 ใช้แหล่งเงินตาม Excel (ตรงกับกราฟแยกแหล่งเงิน) / แผน 05 ใช้แหล่งเงินที่ PR จองก่อน
	, CASE WHEN b.plan_code LIKE '06-%' THEN b.dc_expense_budget_type_id ELSE ISNULL(NULLIF(x.fund_id, 0), b.dc_expense_budget_type_id) END AS fund_id
	, (SELECT c_name FROM NMU_DATACENTER..dc_expense_budget_type WHERE dc_expense_budget_type_id =
		CASE WHEN b.plan_code LIKE '06-%' THEN b.dc_expense_budget_type_id ELSE ISNULL(NULLIF(x.fund_id, 0), b.dc_expense_budget_type_id) END) AS fund_name
	, (SELECT c_code + ' : ' + c_name FROM NMU_EIS..bg_expense WHERE bg_expense_id = x.bg_expense_id) AS bg_expense
	, b.c_expense_type
	{$remarkSel}
	, ISNULL(x.doc_refs, b.c_doc_ref) AS doc_ref
	, ISNULL(x.pr_codes, ISNULL((SELECT STUFF((SELECT ', ' + t8.c_code FROM #tor_pc t8
			WHERE t8.i_enabled = 1 AND CHARINDEX(b.plan_code, ISNULL(t8.plan_code, '')) > 0 FOR XML PATH('')), 1, 2, '')), b.c_pr_code)) AS pr_code
	, CASE WHEN x.plan_code IS NOT NULL THEN x.amt ELSE b.f_approve_amt END AS amount
	, b.c_status AS file_status
	, b.c_pr_code AS xl_pr_code
	{$xlSel}
	, CASE WHEN x.plan_code IS NOT NULL THEN 1 ELSE 0 END AS has_sys_amt
	-- มี PR ที่ใช้งานอยู่ผูกรหัสแผนนี้ (รวม PR ที่ผูกหลายรหัสแผน) / มี PR ที่ถูกยกเลิกผูกอยู่ (sp_tor.i_enabled 1 = ใช้งาน, 2 = ยกเลิก)
	, CASE WHEN EXISTS (SELECT 1 FROM NMU_ERP..sp_tor_plan p2 INNER JOIN NMU_ERP..sp_tor t2 ON t2.tor_id = p2.tor_id
			WHERE p2.plan_code = b.plan_code AND p2.i_enabled = 1 AND t2.i_enabled = 1) THEN 1
		-- PR ที่ใช้งานอยู่ซึ่งระบุรหัสแผนไว้ที่ตัว PR (sp_tor.plan_code) แม้ยังไม่ได้ผูกในตารางผูกแผน
		WHEN EXISTS (SELECT 1 FROM #tor_pc t6 WHERE t6.i_enabled = 1 AND CHARINDEX(b.plan_code, ISNULL(t6.plan_code, '')) > 0) THEN 1
		ELSE 0 END AS has_pr
	, CASE WHEN EXISTS (SELECT 1 FROM NMU_ERP..sp_tor_plan p3 INNER JOIN NMU_ERP..sp_tor t3 ON t3.tor_id = p3.tor_id
			WHERE p3.plan_code = b.plan_code AND p3.i_enabled = 1 AND t3.i_enabled = 2) THEN 1
		-- PR ที่ถูกยกเลิกและระบุรหัสแผนไว้ที่ตัว PR (sp_tor.plan_code อาจมีต่อท้าย เช่น 06-ODE-loc-002-2570 (ลำดับที่ 554)) แม้ยังไม่ได้ผูกในตารางผูกแผน
		WHEN EXISTS (SELECT 1 FROM #tor_pc t5 WHERE t5.i_enabled = 2
			AND (LTRIM(RTRIM(t5.plan_code)) = b.plan_code OR t5.plan_code LIKE b.plan_code + ' %')) THEN 1
		ELSE 0 END AS has_cancel
	-- PR ที่ใช้งานอยู่ของรหัสแผนนี้ มีการจองเงินแล้ว (ผ่านขั้นจัดสรรเงินงบประมาณ) อย่างน้อย 1 ใบ
	, CASE WHEN EXISTS (SELECT 1 FROM NMU_ERP..sp_tor_plan p4 INNER JOIN NMU_ERP..sp_tor t4 ON t4.tor_id = p4.tor_id AND t4.i_enabled = 1
			INNER JOIN NMU_EIS..bg_reserve_money r4 ON r4.pr_id = t4.tor_id AND r4.i_sys = 1 AND r4.i_enable = 1 AND r4.i_reserve = 1 AND ISNULL(r4.i_last, 0) = 1
			WHERE p4.plan_code = b.plan_code AND p4.i_enabled = 1) THEN 1
		WHEN EXISTS (SELECT 1 FROM #tor_pc t7
			INNER JOIN NMU_EIS..bg_reserve_money r7 ON r7.pr_id = t7.tor_id AND r7.i_sys = 1 AND r7.i_enable = 1 AND r7.i_reserve = 1 AND ISNULL(r7.i_last, 0) = 1
			WHERE t7.i_enabled = 1 AND CHARINDEX(b.plan_code, ISNULL(t7.plan_code, '')) > 0) THEN 1
		-- [ผู้ใช้สั่ง 2569-12-18] แผน 06: PR แบบหลักโครงการต่อเนื่อง (ไม่จองเงิน) (i_type_bg = 2) นับเป็นรับเรื่องแล้วโดยไม่ต้องมีใบจองเงิน
		WHEN b.plan_code LIKE '06-%' AND EXISTS (SELECT 1 FROM NMU_ERP..sp_tor_plan p10 INNER JOIN NMU_ERP..sp_tor t10 ON t10.tor_id = p10.tor_id AND t10.i_enabled = 1 AND t10.i_type_bg = 2
			WHERE p10.plan_code = b.plan_code AND p10.i_enabled = 1) THEN 1
		WHEN b.plan_code LIKE '06-%' AND EXISTS (SELECT 1 FROM #tor_pc t11 WHERE t11.i_enabled = 1 AND t11.i_type_bg = 2 AND CHARINDEX(b.plan_code, ISNULL(t11.plan_code, '')) > 0) THEN 1
		ELSE 0 END AS has_reserve
	-- จำนวน PR ที่ใช้งานอยู่ของรหัสแผนนี้ (แผนใหญ่ที่ซื้อหลาย PR = อยู่ระหว่างดำเนินการ)
	, (SELECT COUNT(DISTINCT u.tor_id) FROM (SELECT p8.tor_id FROM NMU_ERP..sp_tor_plan p8 INNER JOIN NMU_ERP..sp_tor t8x ON t8x.tor_id = p8.tor_id AND t8x.i_enabled = 1
			WHERE p8.plan_code = b.plan_code AND p8.i_enabled = 1
		UNION SELECT t9.tor_id FROM #tor_pc t9 WHERE t9.i_enabled = 1 AND CHARINDEX(b.plan_code, ISNULL(t9.plan_code, '')) > 0) u) AS n_pr
FROM NMU_ERP..sp_plan_budget b
	LEFT JOIN (
		SELECT plan_code
			, SUM(amt) AS amt
			, MIN(bg_expense_id) AS bg_expense_id
			, MIN(fund_id) AS fund_id
			, STRING_AGG(c_code, ', ') AS pr_codes
			, STRING_AGG(d_doc_ref, ', ') AS doc_refs
		FROM (
			SELECT REPLACE(REPLACE(p.plan_code, '05- ', '05-'), '06- ', '06-') AS plan_code, t.tor_id, t.c_code, t.d_doc_ref
				, ISNULL(SUM(r.f_amt), ISNULL(t.f_total_amt, 0)) AS amt
				, ISNULL(MIN(r.bg_expense_id), t.po_expense_id) AS bg_expense_id
				, ISNULL(MIN(r.dc_budget_type_id), t.dc_expense_budget_type_id) AS fund_id
			FROM NMU_ERP..sp_tor t
				INNER JOIN NMU_ERP..sp_tor_plan p ON p.tor_id = t.tor_id AND p.i_enabled = 1
				LEFT JOIN NMU_EIS..bg_reserve_money r
					ON r.pr_id = t.tor_id AND r.i_sys = 1 AND r.i_enable = 1 AND r.i_reserve = 1
					AND r.i_year = {$yearEn} AND ISNULL(r.i_last, 0) = 1
			WHERE t.i_enabled = 1 AND p.plan_code LIKE '%-{$yearTh}' AND {$xPlanFilter}
				-- PR ที่ผูกหลายรหัสแผน แยกยอดต่อแผนจากระบบไม่ได้ (ยอด PR เป็นยอดรวมทั้งใบ) ให้ใช้ยอดต่อแผนจากไฟล์แทน
				AND t.tor_id NOT IN (SELECT tor_id FROM NMU_ERP..sp_tor_plan WHERE i_enabled = 1 GROUP BY tor_id HAVING COUNT(*) > 1)
			GROUP BY REPLACE(REPLACE(p.plan_code, '05- ', '05-'), '06- ', '06-'), t.tor_id, t.c_code, t.d_doc_ref, t.f_total_amt, t.po_expense_id, t.dc_expense_budget_type_id
		) pr
		GROUP BY plan_code
	) x ON x.plan_code = b.plan_code
WHERE b.i_enabled = 1
	AND b.i_year = {$yearTh}
	AND {$planFilter}
ORDER BY b.sp_plan_budget_id";

	$rows = array();
	$stmt = $db->QueryParam($sql, array());
	if ($stmt) {
		while ($row = $db->Fetch($stmt)) {
			$budget = (float) $row["f_budget"];
			$amount = $row["amount"] !== null ? (float) $row["amount"] : 0.0;
			$hasPr = intval($row["has_pr"]) === 1;
			$hasCancel = intval($row["has_cancel"]) === 1;
			$fileReceived = (bool) preg_match('/^ได้รับเรื่อง/u', (string) $row["file_status"]);
			$hasReserve = intval($row["has_reserve"]) === 1;
			// สถานะรหัสแผน 4 แบบ (ระบบตัดสินจาก PR ที่ผูกรหัสแผน ไม่ดูว่ายอดครบวงเงินหรือไม่ - ยอดคงเหลือดูที่คอลัมน์ "คงเหลือ")
			//  4 ยกเลิก            = มี PR ผูกแต่ถูกยกเลิกหมด (ไม่มี PR ที่ใช้งานอยู่)
			//  2 ยังไม่ได้รับเรื่อง = ไม่มี PR ที่ใช้งานอยู่ และสถานะในไฟล์ยังไม่ได้รับเรื่อง
			//  3 รอดำเนินการ      = มี PR ผูกแล้ว แต่ยังไม่จองเงิน (ยังไม่ผ่านขั้นจัดสรรเงินงบประมาณ)
			//  1 รับเรื่องแล้ว     = มี PR ผูกและจองเงินแล้ว หรือ สถานะในไฟล์ว่าได้รับเรื่องแล้ว (ยังไม่มี PR ในระบบ)
			// สถานะตามไฟล์ Excel (ชีตนำเข้า) ใช้เสริมตอนยังไม่มี PR: ยกเลิก / อยู่ระหว่างดำเนินการ (แผนใหญ่ซื้อหลายรอบ)
			$excelSt = trim((string) ($row["file_status"] ?? ""));
			// ชีตพิมพ์สะกดผิดได้ ("ดำเนิการ" / "ยังไม่ได้เรื่อง") จึงรับทั้งสองแบบ
			$excelWip = (preg_match('/^อยู่ระหว่างดำเนิ(น)?การ/u', $excelSt) === 1);
			$excelCancel = (mb_strpos($excelSt, 'ยกเลิก') === 0);
			$nPr = intval($row["n_pr"]);
			// [ผู้ใช้ยืนยัน 2569-11-19] ให้การ์ดสถานะตามสถานะใน Excel ก่อน (385/297/11/3 ตรงกับไฟล์) แผนที่ไม่มีสถานะใน Excel
			// (เช่นกลุ่ม 05-) ยังใช้กฎเดิมจาก PR + การจองเงินในระบบด้านล่าง
			$excelCode = 0;
			if (preg_match('/^ยังไม่ได้(รับ)?เรื่อง/u', $excelSt) === 1) {
				$excelCode = 2;
			} elseif (mb_strpos($excelSt, 'ได้รับเรื่อง') === 0) {
				$excelCode = 1;
			} elseif ($excelWip) {
				$excelCode = 3;
			} elseif ($excelCancel) {
				$excelCode = 4;
			}
			// [ผู้ใช้ยืนยัน 2569-12-02] ระบบมีผลก่อนชีต: PR ที่ใช้งานอยู่ 1 ใบ ผูกรหัสแผนและจองเงินแล้ว = รับเรื่องแล้ว (ชีตต้องปรับตาม)
			// [ผู้ใช้สั่ง 2569-12-18] แผน 06 ที่สถานะในตารางแผนเป็น "อยู่ระหว่างดำเนินการ" ให้คงรอดำเนินการ แม้จอง PR แล้ว (จองแล้วไม่ได้แปลว่ารับเรื่องเสร็จ)
			$sysReceived = $hasPr && $hasReserve && ($nPr === 1 || strpos((string) $row["plan_code"], "06-") === 0) && !(strpos((string) $row["plan_code"], "06-") === 0 && $excelCode === 3);
			if ($sysReceived) {
				$status = 1;
			// [ผู้ใช้สั่ง 2569-12-18] แผน 06: สถานะ "ยกเลิก" ดูจากสถานะของแผน (sp_plan_budget.c_status) ไม่ใช่จาก PR ที่ถูกยกเลิก
			// เพราะ PR ถูกยกเลิกแล้วแผนอาจยังไม่ยกเลิก (เช่น 06-FAM-000-070 รอออก PR ใหม่) ดูด้านล่าง: ไม่มี PR ใช้งาน + c_status ยกเลิก = 4
			} elseif ((strpos((string) $row["plan_code"], "05-") === 0 || strpos((string) $row["plan_code"], "06-") === 0) && $hasPr && !$hasReserve && $excelCode !== 3 && $excelCode !== 4) {
				// [ผู้ใช้ขอ 2569-12-14 เพื่อทดสอบ] แผน 05 ที่มี PR ใช้งานอยู่แต่ไม่มีการจองเงิน (เช่น ยกเลิกการจอง) = ยังไม่ได้รับเรื่อง (รับเรื่อง = จองเงินแล้ว)
				// ยกเว้นชีตเป็น "อยู่ระหว่างดำเนินการ" (รอเงินเพื่อจอง) ให้คงเป็นรอดำเนินการ
				$status = 2;
			} elseif ($excelCode > 0) {
				$status = $excelCode;
			} elseif (!$hasPr && ($hasCancel || $excelCancel)) {
				$status = 4;
			} elseif (!$hasPr && $excelWip) {
				$status = 3;
			} elseif (!$hasPr && !$fileReceived) {
				$status = 2;
			} elseif ($hasPr && ($nPr >= 2 || !$hasReserve)) {
				// มี PR แล้ว: แผนใหญ่ที่มีหลาย PR หรือยังไม่จองเงิน = รอดำเนินการ/อยู่ระหว่างดำเนินการ
				$status = 3;
			} else {
				// มี PR และจองเงินแล้ว (แม้ใน Excel ยังเป็น "ยังไม่ได้รับเรื่อง") หรือ Excel ว่าได้รับเรื่องแล้ว = รับเรื่องแล้ว
				$status = 1;
			}
			// แผนที่ PR ถูกยกเลิกทั้งหมด: ไม่นับยอดที่ใช้ (ยอดในไฟล์เป็นของ PR ที่ยกเลิกแล้ว) คงเหลือ = วงเงินเต็ม
			if ($status === 4) {
				$amount = 0.0;
			}
			// [ผู้ใช้ยืนยัน 2569-11-19] แผนที่มีสถานะใน Excel ให้เลข PR ตามคอลัมน์เลข PR ของ Excel (c_pr_code) ไม่ใช้ PR ที่ระบบผูกไว้
			// จำนวน PR ในแต่ละการ์ดจะตรงกับ Excel (แผนที่ไม่มีสถานะใน Excel เช่นกลุ่ม 05- ใช้ PR จากระบบตามเดิม)
			$prCodeOut = $row["pr_code"];
			if ($excelCode > 0) {
				$mmPr = array();
				preg_match_all('/PR\d{8,}/', (string) ($row["xl_pr_code"] ?? ""), $mmPr);
				$prCodeOut = !empty($mmPr[0]) ? implode(", ", $mmPr[0]) : null;
				// [ผู้ใช้สั่ง 2569-12-18] แผน 06 ไม่นำเข้า Excel แล้ว ข้อมูลจริงอยู่ในระบบ: ถ้าไม่มีเลข PR จาก Excel ให้ใช้ PR ที่ระบบผูกกับแผนนี้
				// [ผู้ใช้สั่ง 2569-12-25] แผน 05 ใช้กติกาเดียวกัน (ข้อมูลนำเข้าเก่ากว่า PR ที่ออกภายหลัง)
				$planCodeStr = (string) $row["plan_code"];
				if ($prCodeOut === null && (strpos($planCodeStr, "06-") === 0 || strpos($planCodeStr, "05-") === 0) && $hasPr) {
					$prCodeOut = $row["pr_code"];
				}
			}
			// หมายเหตุจากชีต "ยังไม่มีเลข PR" ล้าสมัยเมื่อระบบพบ PR แล้ว: ตัดส่วนนั้นออก
			$sheetRemark = $row["sheet_remark"];
			if ($sheetRemark !== null && $sheetRemark !== "" && $prCodeOut !== null && $prCodeOut !== "") {
				$parts = array_filter(array_map('trim', explode('|', (string) $sheetRemark)), function ($p) {
					return $p !== "" && !preg_match('/^ยังไม่มีเลข\s*PR$/u', $p);
				});
				$sheetRemark = implode(' | ', $parts);
			}
			$rows[] = array(
				"_xl"        => $excelCode > 0 ? 1 : 0,
				// PR ที่ระบบผูกกับแผน 06 นี้ (ยอดที่ใช้นับจากใบเหล่านี้) ไว้เติมใบที่ Excel ยังไม่ได้กรอก
				"_linked_pr" => (intval($row["has_sys_amt"]) === 1 && strpos($row["plan_code"], "06-") === 0) ? $row["pr_code"] : null,
				"_split"     => $row["fund_split_json"] ? json_decode($row["fund_split_json"], true) : null,
				// แผน 06 ที่ระบบรับเรื่องแล้ว (มี PR + จองเงิน) แต่ Excel ยังไม่ได้กรอกเลข PR: เลข PR จากระบบ ไว้เติมด้านล่าง
				"_sys_pr"    => ($excelCode > 0 && $prCodeOut === null && $sysReceived && strpos($row["plan_code"], "06-") === 0) ? $row["pr_code"] : null,
				"status"     => $status,
				"has_pr"     => $hasPr ? 1 : 0,
				"has_reserve" => $hasReserve ? 1 : 0,
				"plan_code"  => $row["plan_code"],
				"group_name" => preg_replace('/^\d+\.\s*/u', '', (string) $row["c_group_name"]),
				"plan_name"  => $row["plan_name"],
				"fund_id"    => $row["fund_id"] !== null ? intval($row["fund_id"]) : null,
				"fund_name"  => $row["fund_name"],
				"bg_expense" => $row["bg_expense"] ?: $row["c_expense_type"],
				"sheet_remark" => $sheetRemark !== null && $sheetRemark !== "" ? $sheetRemark : null,
				"category" => $row["sheet_category"] !== null && $row["sheet_category"] !== "" ? $row["sheet_category"] : null,
				// วันที่จองเงิน: ใช้ตามการจองในระบบเท่านั้น (ไม่ดูวันที่ในชีต) ยังไม่จอง = null -> หน้าจอแสดง "-"
				"sheet_reserve_date" => (function ($d) {
					if ($d === null || $d === "") return null;
					$t = $d instanceof DateTime ? $d->getTimestamp() : strtotime(substr((string) $d, 0, 10));
					return $t ? date("d/m/", $t) . (intval(date("Y", $t)) + 543) : null;
				})($row["sys_reserve_date"]),
				"budget"     => $budget,
				"doc_ref"    => $row["doc_ref"],
				"pr_code"    => $prCodeOut,
				// ยอด/ลำดับจากไฟล์ Excel (NULL ถ้ายังไม่เคยนำเข้า) + จำนวน PR ที่ผูกแผนนี้
				"seq"        => $row["i_seq"] !== null ? intval($row["i_seq"]) : null,
				"approve"    => $row["xl_approve"] !== null ? (float) $row["xl_approve"] : null,
				"xl_remain"  => $row["xl_remain"] !== null ? (float) $row["xl_remain"] : null,
				"remain_wip" => $row["f_remain_wip"] !== null ? (float) $row["f_remain_wip"] : null,
				"remain_notstart" => $row["f_remain_notstart"] !== null ? (float) $row["f_remain_notstart"] : null,
				"cancel_amt" => $row["f_cancel_amt"] !== null ? (float) $row["f_cancel_amt"] : null,
				"n_pr"       => $nPr,
				"excel_status" => $excelSt,
				"amount"     => $amount,
				"remain"     => $budget - $amount,
				// ภายใน: แผนที่มี PR ผูกแต่ไม่มียอดจากระบบ (ผูกกับ PR ที่มีหลายรหัสแผน) ใช้ตรวจ "กลุ่ม PR ครบ" ด้านล่าง
				"_multi"     => ($hasPr && intval($row["has_sys_amt"]) === 0),
			);
		}

		// เติมเลข PR จากระบบ เฉพาะใบที่ Excel ไม่ได้ใส่ไว้ใต้แผนอื่น (กัน PR ใบเดียวแสดง 2 แผน)
		$listedPr = array();
		foreach ($rows as $r) {
			preg_match_all('/PR\d{8,}/', (string) $r["pr_code"], $mmL);
			foreach ($mmL[0] as $c) {
				$listedPr[$c] = 1;
			}
		}
		foreach ($rows as $i => $r) {
			if ($r["_sys_pr"] !== null) {
				preg_match_all('/PR\d{8,}/', $r["_sys_pr"], $mmS);
				$fill = array_filter($mmS[0], function ($c) use ($listedPr) { return !isset($listedPr[$c]); });
				if ($fill) {
					$rows[$i]["pr_code"] = implode(", ", $fill);
				}
			}
		}

		// แผน 06: ระบบมี PR มากกว่าที่ Excel กรอก (ออก PR เพิ่มหลังอัปเดตไฟล์) ให้แสดงครบ ตรงกับยอดที่ใช้
		foreach ($rows as $i => $r) {
			if ($r["_linked_pr"] === null || !$r["pr_code"]) {
				continue;
			}
			preg_match_all('/PR\d{8,}/', (string) $r["pr_code"], $mmHave);
			preg_match_all('/PR\d{8,}/', (string) $r["_linked_pr"], $mmLink);
			$extra = array();
			foreach ($mmLink[0] as $c) {
				if (!in_array($c, $mmHave[0]) && !isset($listedPr[$c])) {
					$extra[] = $c;
				}
			}
			if ($extra) {
				$rows[$i]["pr_code"] = implode(", ", array_merge($mmHave[0], $extra));
			}
		}

		// [ผู้ใช้สั่ง 2569-12-18] แผน 06: PR ที่ระบุรหัสแผนไว้ที่ตัว PR แต่ไม่ได้ผูกในตารางผูกแผนเลย (เช่น 06-BMS-000-001 มี 5 ใบแบบนี้)
		// ต้องนับในเลข PR และยอดที่ใช้ด้วย (เดิมนับเฉพาะ PR ที่ผูกในตาราง) เฉพาะ PR ที่ระบุรหัสแผน 06 เพียงรหัสเดียว กันนับยอดซ้ำ
		$unlinkedPr = array();
		$stmtU = $db->QueryParam("SET NOCOUNT ON
SELECT LTRIM(RTRIM(t.c_code)) AS c_code, REPLACE(REPLACE(CAST(t.plan_code AS nvarchar(300)), '05- ', '05-'), '06- ', '06-') AS pc
	, ISNULL((SELECT SUM(r.f_amt) FROM NMU_EIS..bg_reserve_money r WHERE r.pr_id = t.tor_id AND r.i_sys = 1 AND r.i_enable = 1 AND r.i_reserve = 1 AND ISNULL(r.i_last, 0) = 1 AND r.i_year = {$yearEn}), 0) AS amt
FROM NMU_ERP..sp_tor t
WHERE t.i_enabled = 1 AND t.plan_code LIKE '%06-%' AND t.c_code LIKE 'PR%'
	AND NOT EXISTS (SELECT 1 FROM NMU_ERP..sp_tor_plan p WHERE p.tor_id = t.tor_id AND p.i_enabled = 1)", array());
		while ($stmtU && ($u = $db->Fetch($stmtU))) {
			if (preg_match_all('/06-[A-Za-z0-9-]+-[0-9]{4}/', (string) $u["pc"], $mmPc) === 1) {
				$u["code06"] = $mmPc[0][0];
				$unlinkedPr[] = $u;
			}
		}
		foreach ($rows as $i => $r) {
			if ($r["_linked_pr"] === null) {
				// แผน 06 ที่มี PR ระบุรหัสแผนที่ตัว PR อย่างเดียว (ไม่มีแถวผูกแผนเลย) ยอดที่ใช้ยังเป็น 0 ให้นับยอดจองของ PR เหล่านั้นด้วย
				if (strpos((string) $r["plan_code"], "06-") === 0 && $r["has_pr"] === 1 && (float) $r["amount"] <= 0.005) {
					$onlyAmt = 0.0;
					foreach ($unlinkedPr as $u) {
						if (strcasecmp($u["code06"], $r["plan_code"]) === 0) {
							$onlyAmt += (float) $u["amt"];
						}
					}
					if ($onlyAmt > 0) {
						$rows[$i]["amount"] += $onlyAmt;
						$rows[$i]["remain"] -= $onlyAmt;
					}
				}
				continue;
			}
			preg_match_all('/PR\d{8,}/', (string) $r["pr_code"], $mmHave2);
			$add = array();
			$addAmt = 0.0;
			foreach ($unlinkedPr as $u) {
				if (strcasecmp($u["code06"], $r["plan_code"]) === 0 && !in_array($u["c_code"], $mmHave2[0]) && !in_array($u["c_code"], $add)) {
					$add[] = $u["c_code"];
					$addAmt += (float) $u["amt"];
				}
			}
			if ($add) {
				$rows[$i]["pr_code"] = implode(", ", array_merge($mmHave2[0], $add));
				$rows[$i]["amount"] += $addAmt;
				$rows[$i]["remain"] -= $addAmt;
			}
		}

		// PR หนึ่งใบต้องอยู่ได้แผนเดียว: PR ที่ระบบผูกกับแผนหนึ่งแล้ว (has_pr) ถ้าไปปรากฏในคอลัมน์เลข PR ของ Excel
		// ของแผนอื่นที่ระบบไม่ได้ผูก ให้ตัดออกจากแผนนั้น กันการนับ PR ซ้ำข้ามสถานะ (เคสรหัสแผนที่ตัว PR ไม่ตรงกับ Excel)
		$sysPr = array();
		foreach ($rows as $r) {
			if ($r["has_pr"] === 1 && $r["pr_code"] && empty($r["_xl"])) {
				foreach (preg_split('/,s*/', $r["pr_code"]) as $c) {
					$c = trim($c);
					if ($c !== '') {
						$sysPr[$c] = 1;
					}
				}
			}
		}
		foreach ($rows as $i => $r) {
			if ($r["has_pr"] === 1 || !$r["pr_code"] || !empty($r["_xl"])) {
				continue;
			}
			$keep = array();
			foreach (preg_split('/,s*/', $r["pr_code"]) as $c) {
				$c = trim($c);
				if ($c !== '' && !isset($sysPr[$c])) {
					$keep[] = $c;
				}
			}
			$rows[$i]["pr_code"] = $keep ? implode(", ", $keep) : null;
		}

		// PR ที่ผูกหลายรหัสแผน: ยอด PR เป็นยอดรวมทั้งใบ แยกต่อแผนไม่ได้ จึงตัดสิน "ทั้งกลุ่ม" - ถ้ายอด PR ถึงผลรวมวงเงินของทุกรหัสแผนใน PR นั้น
		// ถือว่าทุกรหัสในกลุ่มครบ (รับเรื่องแล้ว) ตรงกับที่แสดงในหน้า ST0001.1 (ยอดต่อรหัส = วงเงินของรหัสนั้น)
		$idx = array();
		foreach ($rows as $i => $r) {
			$idx[$r["plan_code"]] = $i;
		}
		$sqlMulti = "SET NOCOUNT ON
SELECT p.tor_id, p.plan_code, ISNULL(SUM(r.f_amt), ISNULL(t.f_total_amt, 0)) AS amt
FROM NMU_ERP..sp_tor t
	INNER JOIN NMU_ERP..sp_tor_plan p ON p.tor_id = t.tor_id AND p.i_enabled = 1
	LEFT JOIN NMU_EIS..bg_reserve_money r
		ON r.pr_id = t.tor_id AND r.i_sys = 1 AND r.i_enable = 1 AND r.i_reserve = 1 AND ISNULL(r.i_last, 0) = 1
WHERE t.i_enabled = 1
	AND t.tor_id IN (SELECT tor_id FROM NMU_ERP..sp_tor_plan WHERE i_enabled = 1 GROUP BY tor_id HAVING COUNT(*) > 1)
	AND t.tor_id IN (SELECT tor_id FROM NMU_ERP..sp_tor_plan WHERE i_enabled = 1 AND plan_code LIKE '%-{$yearTh}')
GROUP BY p.tor_id, p.plan_code, t.f_total_amt";
		$torCodes = array();
		$torAmt = array();
		$stmtM = $db->QueryParam($sqlMulti, array());
		if ($stmtM) {
			while ($m = $db->Fetch($stmtM)) {
				$torCodes[intval($m["tor_id"])][] = $m["plan_code"];
				$torAmt[intval($m["tor_id"])] = (float) $m["amt"];
			}
		}
		foreach ($torCodes as $tid => $codes) {
			$sumBudget = 0.0;
			foreach ($codes as $c) {
				if (isset($idx[$c])) {
					$sumBudget += $rows[$idx[$c]]["budget"];
				}
			}
			if ($sumBudget > 0 && $torAmt[$tid] >= $sumBudget - 0.005) {
				foreach ($codes as $c) {
					if (isset($idx[$c]) && $rows[$idx[$c]]["_multi"]) {
						$rows[$idx[$c]]["amount"] = $rows[$idx[$c]]["budget"];
						$rows[$idx[$c]]["remain"] = 0.0;
					}
				}
			}
		}
		foreach ($rows as $i => $r) {
			unset($rows[$i]["_multi"], $rows[$i]["_xl"], $rows[$i]["_sys_pr"], $rows[$i]["_linked_pr"]);
		}
	}

	// แผนที่จองเงินมากกว่า 1 แหล่งเงิน (ครอบคลุมเต็มวงเงินแผน): แยกเป็นแถวต่อแหล่งเงิน ใช้รหัสแผนเดิม พร้อมหมายเหตุ * จอง N แหล่งเงิน
	// PR ของแผน = ผูกในตารางผูกแผน / ระบุรหัสแผนที่ตัว PR / เลข PR ใน Excel (c_pr_code) ไม่นับ PR ที่ผูกหลายแผนกันนับซ้ำ
	// ส่วนแบ่งต่อแหล่ง = ยอดจองของแหล่งนั้น (ปรับให้รวมเท่าวงเงินแผน) จำนวนแผนที่นับบนหน้าจอยังนับแผนละ 1 (นับตามรหัสแผนที่ไม่ซ้ำ)
	$sqlSplit = "SET NOCOUNT ON
SELECT b.plan_code, r.dc_budget_type_id AS fund_id, SUM(ISNULL(r.f_amt, 0)) AS amt
	, (SELECT TOP 1 c_name FROM NMU_DATACENTER..dc_expense_budget_type WHERE dc_expense_budget_type_id = r.dc_budget_type_id) AS fund_name
FROM NMU_ERP..sp_plan_budget b
	INNER JOIN NMU_ERP..sp_tor t ON t.i_enabled = 1
		AND (t.tor_id IN (SELECT p.tor_id FROM NMU_ERP..sp_tor_plan p WHERE p.plan_code = b.plan_code AND p.i_enabled = 1)
			OR CHARINDEX(b.plan_code, ISNULL(t.plan_code, '')) > 0
			OR t.c_code = b.c_pr_code)
	INNER JOIN NMU_EIS..bg_reserve_money r
		ON r.pr_id = t.tor_id AND r.i_sys = 1 AND r.i_enable = 1 AND r.i_reserve = 1 AND ISNULL(r.i_last, 0) = 1 AND r.i_year = {$yearEn}
WHERE b.i_enabled = 1 AND b.i_year = {$yearTh} AND (b.plan_code LIKE '05-%' OR b.plan_code LIKE '06-%')
	AND (SELECT COUNT(*) FROM NMU_ERP..sp_tor_plan q WHERE q.tor_id = t.tor_id AND q.i_enabled = 1) <= 1
GROUP BY b.plan_code, r.dc_budget_type_id";
	$splitMap = array();
	$stmtSplit = $db->QueryParam($sqlSplit, array());
	if ($stmtSplit) {
		while ($sp = $db->Fetch($stmtSplit)) {
			if ($sp["fund_id"] === null || (float) $sp["amt"] <= 0) {
				continue;
			}
			$splitMap[$sp["plan_code"]][intval($sp["fund_id"])] = array("amt" => (float) $sp["amt"], "name" => $sp["fund_name"]);
		}
	}
	$fundNames = array();
	$stmtF = $db->QueryParam("SELECT dc_expense_budget_type_id AS id, c_name FROM NMU_DATACENTER..dc_expense_budget_type", array());
	while ($stmtF && ($f = $db->Fetch($stmtF))) {
		$fundNames[intval($f["id"])] = $f["c_name"];
	}
	// ยอดจองและแหล่งเงินของแต่ละ PR (ใช้กับแผนที่แยกแหล่งเงิน เมื่อมี PR ที่ Excel ยังไม่ได้กรอก)
	$resByPr = array();   // เลข PR => array(fund_id => ยอดจอง)
	$stmtR = $db->QueryParam("SET NOCOUNT ON
SELECT LTRIM(RTRIM(t.c_code)) AS c_code, r.dc_budget_type_id AS fund_id, SUM(ISNULL(r.f_amt, 0)) AS amt
FROM NMU_EIS..bg_reserve_money r INNER JOIN NMU_ERP..sp_tor t ON t.tor_id = r.pr_id AND t.i_enabled = 1
WHERE r.i_sys = 1 AND r.i_enable = 1 AND r.i_reserve = 1 AND ISNULL(r.i_last, 0) = 1 AND r.i_year = {$yearEn}
GROUP BY LTRIM(RTRIM(t.c_code)), r.dc_budget_type_id", array());
	while ($stmtR && ($x = $db->Fetch($stmtR))) {
		$resByPr[$x["c_code"]][intval($x["fund_id"])] = (float) $x["amt"];
	}
	$rowsOut = array();
	foreach ($rows as $r) {
		$xlSplit = $r["_split"] ?? null;
		unset($r["_split"]);
		// แถวย่อยใน Excel ใช้หลายแหล่งเงิน: แยกแถวตามยอดของแต่ละแหล่งใน Excel
		if ($xlSplit) {
			// PR ของแผนที่ไม่อยู่ในแถวย่อยของ Excel
			preg_match_all('/PR\d{8,}/', (string) $r["pr_code"], $mmAll);
			preg_match_all('/PR\d{8,}/', implode(" ", array_column($xlSplit, "pr")), $mmXl);
			$newPr = array_diff($mmAll[0], $mmXl[0]);
			foreach ($xlSplit as $fid => $p) {
				$c = $r;
				$c["fund_id"] = intval($fid);
				$c["fund_name"] = $fundNames[intval($fid)] ?? "ไม่ระบุแหล่งเงิน";
				$c["budget"] = (float) $p["budget"];
				$c["amount"] = $r["status"] === 4 ? 0.0 : (float) $p["approve"];
				$c["remain"] = $c["budget"] - $c["amount"];
				$c["approve"] = (float) $p["approve"];
				$c["xl_remain"] = (float) $p["remain"];
				$c["remain_wip"] = (float) $p["remain_wip"];
				$c["remain_notstart"] = (float) $p["remain_notstart"];
				$c["cancel_amt"] = (float) $p["cancel"];
				$c["pr_code"] = $p["pr"] !== "" ? $p["pr"] : null;
				// เติม PR ใหม่เข้าแถวของแหล่งเงินที่จอง พร้อมยอด
				foreach ($newPr as $pr) {
					$amt = $resByPr[$pr][intval($fid)] ?? 0;
					if ($amt > 0 && $r["status"] !== 4) {
						$c["pr_code"] = $c["pr_code"] ? $c["pr_code"] . ", " . $pr : $pr;
						$c["amount"] += $amt;
						$c["remain"] -= $amt;
					}
				}
				$c["fund_split"] = count($xlSplit);
				$c["fund_note"] = "* แบ่ง " . count($xlSplit) . " แหล่งเงิน";
				$rowsOut[] = $c;
			}
			continue;
		}
		$parts = isset($splitMap[$r["plan_code"]]) ? $splitMap[$r["plan_code"]] : null;
		$is06 = strpos($r["plan_code"], "06-") === 0;
		// แผน 06 ที่ Excel ระบุแหล่งเงินแล้ว ไม่แยกตามการจอง
		if ($is06 && $r["fund_id"] !== null) {
			$parts = null;
		}
		// แผน 06 ที่ Excel ไม่ระบุแหล่งเงินเดียว (เช่น "1, 3"): แบ่งตามยอดที่จองจริง ส่วนที่ยังไม่จองเป็น "ไม่ระบุแหล่งเงิน" (เหมือนกราฟแยกแหล่งเงิน)
		if ($is06 && $r["fund_id"] === null && $r["budget"] > 0) {
			$parts = $parts ?: array();
			ksort($parts);
			$sumR = 0.0;
			foreach ($parts as $pp) {
				$sumR += $pp["amt"];
			}
			$scale = $sumR > $r["budget"] ? $r["budget"] / $sumR : 1.0;
			$unknown = $r["budget"] - $sumR * $scale;
			if ($unknown > 0.005) {
				$parts[0] = array("amt" => $unknown / $scale, "name" => "ไม่ระบุแหล่งเงิน");
			}
			foreach ($parts as $fid => $pp) {
				$share = $pp["amt"] * $scale;
				$ratio = $share / $r["budget"];
				$c = $r;
				$c["fund_id"] = $fid;
				$c["fund_name"] = $pp["name"];
				$c["budget"] = $share;
				$c["amount"] = $fid === 0 ? 0.0 : $share;
				$c["remain"] = $fid === 0 ? $share : 0.0;
				foreach (array("approve", "xl_remain", "remain_wip", "remain_notstart", "cancel_amt") as $k) {
					if ($c[$k] !== null) {
						$c[$k] = $c[$k] * $ratio;
					}
				}
				$c["fund_split"] = count($parts);
				// นับเฉพาะแหล่งเงินจริง (ไม่นับแถว "คงเหลือยังไม่ได้จอง" ที่ fid = 0)
				$nRealFunds = count($parts) - (isset($parts[0]) ? 1 : 0);
				$c["fund_note"] = $nRealFunds >= 2 ? "* แบ่ง " . $nRealFunds . " แหล่งเงิน" : "";
				$rowsOut[] = $c;
			}
			continue;
		}
		if ($parts && count($parts) >= 2 && $r["budget"] > 0 && $r["status"] !== 4) {
			$sumR = 0.0;
			foreach ($parts as $pp) {
				$sumR += $pp["amt"];
			}
			if ($sumR + 0.005 >= $r["budget"]) {
				ksort($parts);
				$scale = $sumR > $r["budget"] ? $r["budget"] / $sumR : 1.0;
				foreach ($parts as $fid => $pp) {
					$share = $pp["amt"] * $scale;
					$ratio = $share / $r["budget"];
					$c = $r;
					$c["fund_id"] = $fid;
					$c["fund_name"] = $pp["name"];
					$c["budget"] = $share;
					$c["amount"] = $share;
					$c["remain"] = 0.0;
					foreach (array("approve", "xl_remain", "remain_wip", "remain_notstart", "cancel_amt") as $k) {
						if ($c[$k] !== null) {
							$c[$k] = $c[$k] * $ratio;
						}
					}
					$c["fund_split"] = count($parts);
					$c["fund_note"] = "* จอง " . count($parts) . " แหล่งเงิน";
					$rowsOut[] = $c;
				}
				continue;
			}
		}
		$r["fund_split"] = 1;
		$r["fund_note"] = "";
		$rowsOut[] = $r;
	}
	$rows = $rowsOut;

	// แผน 06 ที่ยังไม่มีวันที่จอง (PR ระบุรหัสแผนที่ตัว PR แต่ไม่มีในตารางผูกแผน): ใช้วันที่จองของเลข PR ที่แสดงในแถว
	$resDate = array();   // เลข PR => วันที่จองแรกสุด (Y-m-d)
	$stmtD = $db->QueryParam("SET NOCOUNT ON
SELECT LTRIM(RTRIM(t.c_code)) AS c_code, CONVERT(varchar(10), MIN(r.d_create), 120) AS d
FROM NMU_EIS..bg_reserve_money r INNER JOIN NMU_ERP..sp_tor t ON t.tor_id = r.pr_id AND t.i_enabled = 1
WHERE r.i_sys = 1 AND r.i_enable = 1 AND r.i_reserve = 1 AND ISNULL(r.i_last, 0) = 1 AND r.i_year = {$yearEn}
GROUP BY LTRIM(RTRIM(t.c_code))", array());
	while ($stmtD && ($d = $db->Fetch($stmtD))) {
		$resDate[$d["c_code"]] = $d["d"];
	}
	foreach ($rows as $i => $r) {
		if ($r["sheet_reserve_date"] !== null || strpos($r["plan_code"], "06-") !== 0) {
			continue;
		}
		preg_match_all('/PR\d{8,}/', (string) $r["pr_code"], $mmD);
		$dates = array();
		foreach ($mmD[0] as $c) {
			if (isset($resDate[$c])) {
				$dates[] = $resDate[$c];
			}
		}
		if ($dates) {
			$t = strtotime(min($dates));
			$rows[$i]["sheet_reserve_date"] = date("d/m/", $t) . (intval(date("Y", $t)) + 543);
		}
	}

	// แผน 06 ที่มีตั้งแต่ 2 PR: ส่งรายละเอียดต่อใบ (pr_items) ให้หน้าจอแสดงเป็นแถวย่อยใต้แผน
	// ชื่อรายการใช้ตามแถวย่อยใน Excel ก่อน ไม่มีใช้ชื่อ PR ในระบบ / ยอดและวันที่ = การจองเงินในระบบ
	$subNames = array();   // plan_code => array(เลข PR => ชื่อรายการ)
	if (intval($db->GetDataBySQL("select case when col_length('NMU_ERP.dbo.sp_plan_budget', 'c_sub_items') is not null then 1 else 0 end", array())) === 1) {
		$stmtS = $db->QueryParam("SELECT plan_code, c_sub_items FROM NMU_ERP..sp_plan_budget WHERE i_enabled = 1 AND i_year = ? AND c_sub_items IS NOT NULL", array($yearTh));
		while ($stmtS && ($s = $db->Fetch($stmtS))) {
			$subNames[$s["plan_code"]] = (array) json_decode($s["c_sub_items"], true);
		}
	}
	$multiPr = array();   // index แถว => รายการเลข PR
	$needPr = array();
	foreach ($rows as $i => $r) {
		if (strpos($r["plan_code"], "06-") !== 0) {
			continue;
		}
		preg_match_all('/PR\d{8,}/', (string) $r["pr_code"], $mmI);
		$prs = array_values(array_unique($mmI[0]));
		// แถวที่แยกแหล่งเงินแสดงแถวย่อยแม้เหลือใบเดียว ถ้าทั้งแผนมีหลายใบ
		// [ผู้ใช้สั่ง 2569-12-18] แผนรอดำเนินการที่ยังมียอดคงเหลือ แสดงแถวย่อยแม้มี PR ใบเดียว (จะเห็นยอดที่ยังรออยู่ ไม่ใช่แค่เลข PR)
			$wipRemain = (count($prs) === 1 && intval($r["status"]) === 3 && $r["remain"] > 0.005);
			if (count($prs) >= 2 || (count($prs) === 1 && $r["fund_split"] > 1 && $r["n_pr"] >= 2) || $wipRemain) {
			$multiPr[$i] = $prs;
			foreach ($prs as $p) {
				$needPr[$p] = 1;
			}
		}
	}
	$prName = array();
	$prCancel = array();   // เลข PR ที่ถูกยกเลิก (ไม่มีใบที่ใช้งานอยู่) => หมายเหตุวันที่/ผู้ยกเลิก
	if ($needPr) {
		// เลข PR ผ่าน regex แล้ว (ตัวอักษร PR + ตัวเลข) จึงต่อเป็นรายการ IN ได้
		// [ผู้ใช้สั่ง 2569-12-28] ดึงใบที่ยกเลิกด้วย (i_enabled = 2) เพื่อแสดงแถวย่อยว่า "ยกเลิก" สีแดง
		$in = "'" . implode("','", array_keys($needPr)) . "'";
		$stmtN = $db->QueryParam("SELECT LTRIM(RTRIM(t.c_code)) AS c_code, t.c_name, t.i_enabled
				, CONVERT(varchar(10), t.d_update, 120) AS d_update
				, (SELECT TOP 1 u.c_full_name FROM NMU_ERP..dc_user u WHERE u.dc_user_id = t.dc_user_update_id) AS update_name
			FROM NMU_ERP..sp_tor t WHERE t.c_code IN ({$in})
			ORDER BY CASE WHEN t.i_enabled = 1 THEN 0 ELSE 1 END, t.tor_id DESC", array());
		$activePr = array();
		while ($stmtN && ($n = $db->Fetch($stmtN))) {
			$code = $n["c_code"];
			if (intval($n["i_enabled"]) === 1) {
				$activePr[$code] = 1;
				if (!isset($prName[$code])) {
					$prName[$code] = $n["c_name"];
				}
			} elseif (!isset($activePr[$code]) && !isset($prCancel[$code])) {
				$note = "ยกเลิก PR";
				if (!empty($n["d_update"])) {
					$t = strtotime($n["d_update"]);
					$note .= " เมื่อ " . date("d/m/", $t) . (intval(date("Y", $t)) + 543);
				}
				if (!empty($n["update_name"])) {
					$note .= " โดย " . $n["update_name"];
				}
				$prCancel[$code] = $note;
				if (!isset($prName[$code])) {
					$prName[$code] = $n["c_name"];
				}
			}
		}
	}
	foreach ($multiPr as $i => $prs) {
		$r = $rows[$i];
		$items = array();
		foreach ($prs as $p) {
			$amt = null;
			if (isset($resByPr[$p])) {
				$amt = $r["fund_split"] > 1 ? ($resByPr[$p][intval($r["fund_id"])] ?? null) : array_sum($resByPr[$p]);
			}
			$date = null;
			if (isset($resDate[$p])) {
				$t = strtotime($resDate[$p]);
				$date = date("d/m/", $t) . (intval(date("Y", $t)) + 543);
			}
			$items[] = array(
				"pr"     => $p,
				"name"   => $subNames[$r["plan_code"]][$p] ?? ($prName[$p] ?? "-"),
				"amount" => $amt,
				"date"   => $date,
				"cancelled"   => isset($prCancel[$p]) ? 1 : 0,
				"cancel_note" => $prCancel[$p] ?? null,
			);
		}
		$rows[$i]["pr_items"] = $items;
	}

	// ยอดรวม "รวมทั้งสิ้น" ของ Excel ที่นำเข้าล่าสุด (คอลัมน์ D, L-P) ใช้แสดงกล่องบน 5 กล่องให้ตรงกับ Excel (รวมแถวที่ไม่มีรหัสแผน)
	$xlTotals = null;
	$hasLog = intval($db->GetDataBySQL("select case when col_length('NMU_ERP.dbo.sp_plan_budget_import_log', 'f_total_l') is not null then 1 else 0 end", array())) === 1;
	if ($hasLog) {
		$stmtT = $db->QueryParam("SELECT TOP 1 c_file_name, c_sheet_name, d_import, n_rows, n_seq_max, f_total_d, f_total_l, f_total_m, f_total_n, f_total_o, f_total_p, f_total_i
			FROM NMU_ERP.dbo.sp_plan_budget_import_log WHERE i_year = ? AND f_total_l IS NOT NULL ORDER BY sp_plan_budget_import_log_id DESC", array($yearTh));
		if ($stmtT && ($t = $db->Fetch($stmtT))) {
			$xlTotals = array(
				"file" => $t["c_file_name"], "sheet" => $t["c_sheet_name"],
				"d_import" => $t["d_import"] instanceof DateTime ? $t["d_import"]->format("d/m/Y H:i") : $t["d_import"],
				"n_plans" => intval($t["n_rows"]), "seq_max" => intval($t["n_seq_max"]),
				"d" => (float) $t["f_total_d"], "i" => (float) $t["f_total_i"], "l" => (float) $t["f_total_l"], "m" => (float) $t["f_total_m"],
				"n" => (float) $t["f_total_n"], "o" => (float) $t["f_total_o"], "p" => (float) $t["f_total_p"],
			);
		}
	}

	echo json_encode(array("data" => $rows, "year_th" => $yearTh, "year_en" => $yearEn, "totalCount" => count($rows), "xl_totals" => $xlTotals));
}

$fn = $_GET['fn'] ?? '';
if ($fn === 'List_ByAsset') {
	List_ByAsset();
} else {
	echo json_encode(['success' => false, 'message' => 'invalid fn']);
}
