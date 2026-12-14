<?php
// สถานะจัดซื้อจัดจ้างของ PR ที่ผูกกับรหัสแผน (หน้า Budget_Procurement_Summary: คลิกรายการแผน)
// อ่านอย่างเดียว - แหล่งสถานะตาม docs/report-status-data-map.md
include("../../conf/config.php");
include("../../lib/database/DatabaseServer.php");

$db = new DatabaseServer();

function ps_rows($db, $sql, $params)
{
	$out = array();
	$stmt = $db->QueryParam($sql, $params);
	while ($stmt && ($r = $db->Fetch($stmt))) {
		$out[] = $r;
	}
	if (!$stmt) {
		throw new Exception("query failed");
	}
	return $out;
}

// วันที่จาก SQL (string/DateTime) -> วว/ดด/พ.ศ.
function ps_date($d)
{
	if ($d === null || $d === "") return null;
	$t = $d instanceof DateTime ? $d->getTimestamp() : strtotime(substr((string) $d, 0, 10));
	return $t ? date("d/m/", $t) . (intval(date("Y", $t)) + 543) : null;
}

// วันที่ ค.ศ. YYYY-MM-DD ใช้เรียง/จัดกลุ่มฝั่งหน้าจอ
function ps_ymd($d)
{
	if ($d === null || $d === "") return "";
	return $d instanceof DateTime ? $d->format("Y-m-d") : substr((string) $d, 0, 10);
}

function ps_days($from, $to = null)
{
	if ($from === null || $from === "") return null;
	$a = strtotime($from instanceof DateTime ? $from->format("Y-m-d") : substr((string) $from, 0, 10));
	$b = $to === null ? strtotime(date("Y-m-d")) : strtotime($to instanceof DateTime ? $to->format("Y-m-d") : substr((string) $to, 0, 10));
	return ($a && $b) ? max(0, (int) round(($b - $a) / 86400)) : null;
}

function PrStatus()
{
	global $db;

	$plan = trim((string) ($_REQUEST['plan_code'] ?? ''));
	if (!preg_match('/^0[56]-[A-Za-z0-9-]{3,40}$/', $plan)) {
		echo json_encode(array("success" => false, "message" => "รหัสแผนไม่ถูกต้อง"));
		return;
	}
	$mm = array();
	preg_match_all('/PR\d{8,}/', substr((string) ($_REQUEST['pr'] ?? ''), 0, 600), $mm);
	$listed = array_slice(array_values(array_unique($mm[0])), 0, 30);

	// PR ที่ผูกรหัสแผนในระบบ (ตารางผูกแผน หรือ sp_tor.plan_code) + PR ตามที่แสดงในรายการ
	$cond = "EXISTS (SELECT 1 FROM NMU_ERP..sp_tor_plan p WHERE p.tor_id = t.tor_id AND p.i_enabled = 1 AND p.plan_code = ?)
			OR (t.i_enabled = 1 AND CHARINDEX(?, ISNULL(t.plan_code, '')) > 0)";
	$params = array($plan, $plan, $plan, $plan);
	if ($listed) {
		$cond .= " OR t.c_code IN (" . implode(",", array_fill(0, count($listed), "?")) . ")";
		$params = array_merge($params, $listed);
	}
	$tors = ps_rows($db, "
		SELECT t.tor_id, t.c_code, t.c_name, t.i_enabled, t.f_total_amt, t.d_create, t.tor_status_id
			, s.c_code AS status_code, s.c_name AS status_name
			, (SELECT c_name FROM NMU_ERP..sp_type_status WHERE sp_type_status_id = t.tor_type_id) AS method_name
			, (SELECT c_name FROM NMU_ERP..sp_emp WHERE sp_emp_id = t.sp_emp_id) AS emp_name
			, (SELECT c_name FROM NMU_DATACENTER..dc_cost WHERE dc_cost_id = t.dc_cost2_id) AS cost_name
			, CASE WHEN EXISTS (SELECT 1 FROM NMU_ERP..sp_tor_plan p WHERE p.tor_id = t.tor_id AND p.i_enabled = 1 AND p.plan_code = ?)
				OR CHARINDEX(?, ISNULL(t.plan_code, '')) > 0 THEN 1 ELSE 0 END AS is_linked
		FROM NMU_ERP..sp_tor t
			LEFT JOIN NMU_ERP..sp_status_hdr s ON s.sp_status_hdr_id = t.tor_status_id
		WHERE t.i_enabled IN (1, 2) AND ({$cond})
		ORDER BY t.i_enabled, t.c_code", $params);

	$data = array();
	foreach ($tors as $t) {
		$id = intval($t["tor_id"]);

		$rsv = ps_rows($db, "
			SELECT COUNT(*) AS n, SUM(f_amt) AS amt, MIN(d_create) AS d_first
			FROM NMU_EIS..bg_reserve_money
			WHERE pr_id = ? AND i_sys = 1 AND i_enable = 1 AND i_reserve = 1 AND ISNULL(i_last, 0) = 1", array($id));
		$rsv = $rsv[0];

		$hist = ps_rows($db, "
			SELECT s.c_code, s.c_name, ISNULL(i.act_date_dt, i.d_tor_status_date) AS d_at, i.i_backword
			FROM NMU_ERP..sp_tor_item i
				INNER JOIN NMU_ERP..sp_status_hdr s ON s.sp_status_hdr_id = i.sp_status_hdr_id
			WHERE i.tor_id = ?
			ORDER BY i.id", array($id));
		$history = array();
		foreach ($hist as $k => $h) {
			$next = isset($hist[$k + 1]) ? $hist[$k + 1]["d_at"] : null;
			$history[] = array(
				"name" => $h["c_name"],
				"date" => ps_date($h["d_at"]),
				"ymd" => ps_ymd($h["d_at"]),
				"days" => ps_days($h["d_at"], $next),
				"back" => intval($h["i_backword"]) === 1 ? 1 : 0,
			);
		}
		$last = $hist ? $hist[count($hist) - 1]["d_at"] : $t["d_create"];

		$cons = ps_rows($db, "
			SELECT c.sp_tor_contract_id, c.c_code, c.d_doc_date, c.f_total_amt
				, COUNT(DISTINCT p.sp_tor_hdr_period_id) AS n_period
				, COUNT(DISTINCT k.sp_tor_hdr_period_id) AS n_check
				, COUNT(DISTINCT CASE WHEN w.po_working_hdr_id IS NOT NULL THEN k.sp_tor_hdr_period_id END) AS n_withdraw
				, COUNT(DISTINCT CASE WHEN w.i_status_last >= 11 THEN k.sp_tor_hdr_period_id END) AS n_paid
			FROM NMU_ERP..sp_tor_contract c
				LEFT JOIN NMU_ERP..sp_tor_hdr_period p ON p.sp_tor_contract_id = c.sp_tor_contract_id AND p.i_enabled = 1
				LEFT JOIN NMU_ERP..sp_check_period_hdr k ON k.sp_tor_hdr_period_id = p.sp_tor_hdr_period_id AND k.i_enabled = 1
				LEFT JOIN NMU_EIS..po_working_hdr w ON w.po_working_hdr_id = k.po_working_hdr_id AND w.i_enable = 1
			WHERE c.sp_tor_id = ? AND c.i_enabled = 1
			GROUP BY c.sp_tor_contract_id, c.c_code, c.d_doc_date, c.f_total_amt
			ORDER BY c.sp_tor_contract_id", array($id));
		$contracts = array();
		$sum = array("period" => 0, "check" => 0, "withdraw" => 0, "paid" => 0);
		foreach ($cons as $c) {
			$row = array(
				"code" => $c["c_code"], "date" => ps_date($c["d_doc_date"]), "amount" => (float) $c["f_total_amt"],
				"period" => intval($c["n_period"]), "check" => intval($c["n_check"]),
				"withdraw" => intval($c["n_withdraw"]), "paid" => intval($c["n_paid"]),
			);
			foreach ($sum as $key => $v) {
				$sum[$key] += $row[$key];
			}
			$contracts[] = $row;
		}

		$ev = ps_rows($db, "
			SELECT TOP 100 e.event_date, e.event_title, e.event_detail
				, (SELECT c_name FROM NMU_ERP..sp_type_event WHERE sp_type_event_id = e.event_type) AS type_name
			FROM NMU_ERP..sp_tor_event e
			WHERE e.sp_tor_id = ? AND e.i_enabled = 1
			ORDER BY e.event_date DESC, e.sp_tor_event_id DESC", array($id));
		$events = array();
		foreach ($ev as $e) {
			$events[] = array("date" => ps_date($e["event_date"]), "ymd" => ps_ymd($e["event_date"]), "type" => $e["type_name"], "title" => $e["event_title"], "detail" => $e["event_detail"]);
		}

		// ขั้นภาพรวม: done = ผ่านแล้ว, part = ทำบางงวด
		$part = function ($n, $all) {
			return $n <= 0 ? "" : ($n >= $all ? "done" : "part");
		};
		$steps = array(
			array("name" => "ออก PR", "state" => "done", "note" => ps_date($t["d_create"])),
			array("name" => "จองเงิน", "state" => intval($rsv["n"]) > 0 ? "done" : "", "note" => ps_date($rsv["d_first"])),
			array("name" => "ทำสัญญา", "state" => $contracts ? "done" : "", "note" => $contracts ? count($contracts) . " ฉบับ" : null),
			array("name" => "ตรวจรับ", "state" => $part($sum["check"], $sum["period"]), "note" => $sum["period"] ? $sum["check"] . "/" . $sum["period"] . " งวด" : null),
			array("name" => "ขอเบิก", "state" => $part($sum["withdraw"], $sum["period"]), "note" => $sum["period"] ? $sum["withdraw"] . "/" . $sum["period"] . " งวด" : null),
			array("name" => "เบิกจ่ายแล้ว", "state" => $part($sum["paid"], $sum["period"]), "note" => $sum["period"] ? $sum["paid"] . "/" . $sum["period"] . " งวด" : null),
		);

		$data[] = array(
			"pr_code" => $t["c_code"],
			"subject" => $t["c_name"],
			"cancelled" => intval($t["i_enabled"]) === 2 ? 1 : 0,
			"linked" => intval($t["is_linked"]),
			"amount" => (float) $t["f_total_amt"],
			"method" => $t["method_name"],
			"emp" => $t["emp_name"],
			"cost" => $t["cost_name"],
			"status_name" => $t["status_name"],
			"status_date" => ps_date($last),
			"status_days" => ps_days($last),
			"reserve_amt" => intval($rsv["n"]) > 0 ? (float) $rsv["amt"] : null,
			"steps" => $steps,
			"contracts" => $contracts,
			"history" => $history,
			"events" => $events,
		);
	}

	$missing = array_values(array_diff($listed, array_column($data, "pr_code")));
	echo json_encode(array("success" => true, "plan_code" => $plan, "data" => $data, "missing" => $missing));
}

header("Content-Type: application/json; charset=utf-8");
if (($_GET['fn'] ?? '') === 'PrStatus') {
	try {
		PrStatus();
	} catch (Exception $e) {
		echo json_encode(array("success" => false, "message" => "ดึงข้อมูลสถานะไม่สำเร็จ"));
	}
} else {
	echo json_encode(array("success" => false, "message" => "invalid fn"));
}
