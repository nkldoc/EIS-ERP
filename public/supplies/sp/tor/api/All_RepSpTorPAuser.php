<?php
include("../../lib/database/DatabaseServer.php");
include("../../lib/database/apiUtil.php");
require_once dirname(__DIR__, 3) . '/sp/api/SpEmpList.php';

$db		= new DatabaseServer();
$util	= new apiUtil();

$root	= "data";
$data	= array();
$con	= null;

if ($_REQUEST["type"] == "sp_user") {

	$sqlMain	= "select * from sp_emp a inner join dc_user b on b.dc_emp_id = a.dc_emp_id   where a.dc_emp_id>1  " ;
	$arrParam	= array(STATUS_ENABLE);
	$stmt = $db->QueryParam($sqlMain, $arrParam);
	if ($stmt) {

		if (@$_REQUEST["all"] == "all") {
			${$root}[] = array(
				"id"		=> "0",
				"c_name"	=> "- เลือกทั้งหมด -"
			);
		}

		while ($row = $db->Fetch($stmt)) {
			$temp = array(
				"id"		=> "{$row["dc_user_id"]}",
				"c_name"	=> "{$row["c_name"]}"
			);
			${$root}[] = $temp;
		}
	}

} else if ($_REQUEST["type"] == "sp_emp") {
	// ขอบเขตเดิม: หัวหน้าฝ่าย (i_level 1) / sp_emp 32, 46 = ทุกคน ; หัวหน้าสายงาน = สายงานตน ; ผู้ปฏิบัติงาน = ตนเอง (ยกเว้น sp_emp 40)
	$i_level = (int) ($_SESSION['i_level'] ?? 0);
	$dc_department = (int) ($_SESSION['dc_department_id'] ?? 0);
	$sp_emp_id = (int) ($_SESSION['sp_emp_id'] ?? 0);
	$where = '';
	$params = array();
	if ($i_level == 1 || $sp_emp_id == 32 || $sp_emp_id == 46) {
		$where = '';
	} else if ($i_level == 2) {
		$where = ' AND a.dc_department_id = ?';
		$params[] = $dc_department;
	} else if ($i_level == 3) {
		if ($sp_emp_id != 40) {
			$where = ' AND a.sp_emp_id = ?';
			$params[] = $sp_emp_id;
		}
	}
	if (@$_REQUEST["all"] == "all" && $i_level == 1 || $sp_emp_id == 32 || $sp_emp_id == 40) {
		${$root}[] = array("id" => "0", "c_name" => "- เลือกทั้งหมด -");
	} else if ($i_level == 2) {
		${$root}[] = array("id" => "0", "c_name" => "เลือกทั้งสายงาน");
	}
	foreach (spEmpListRows($db, $where, $params) as $temp) {
		${$root}[] = $temp;
	}

} else if ($_REQUEST["type"] == "sp_emp_show") {
	// ทุกคนในฝ่าย (ขอบเขตเดิม)
	$i_level = (int) ($_SESSION['i_level'] ?? 0);
	if (@$_REQUEST["all"] == "all") {
		${$root}[] = array("id" => "0", "c_name" => "- เลือกทั้งหมด -");
	} else if ($i_level == 2) {
		${$root}[] = array("id" => "0", "c_name" => "เลือกทั้งสายงาน");
	}
	foreach (spEmpListRows($db) as $temp) {
		${$root}[] = $temp;
	}

} else if ($_REQUEST["type"] == "sp_emp_department") {
	// ทุกคน รวมคนที่ยังไม่มีสายงาน (ขอบเขตเดิม)
	if (@$_REQUEST["all"] == "all") {
		${$root}[] = array("id" => "0", "c_name" => "- เลือกทั้งหมด -");
	}
	foreach (spEmpListRows($db, "", array(), false) as $temp) {
		${$root}[] = $temp;
	}

}
echo json_encode(array("debug" => true, $root => ${$root}));
exit;
