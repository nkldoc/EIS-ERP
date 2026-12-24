<?php
require_once dirname(__DIR__, 4) . '/app/SqlSafe.php'; // C6 sqlInt/sqlStr/sqlNum/sqlIdent
include("../../lib/database/DatabaseServer.php");
$db = new DatabaseServer();

$root	= "data";

if ($_REQUEST['type'] == 'dc_cost') {
	// dc_cost 
	
	$ww_cost = "";
	
	if ($_REQUEST['i_type_user']=="1") $ww_cost = " and dc_cost_id='" . sqlStr($_REQUEST['fix_dc_cost_acc_id'] ?? null) . "'";
	 
	$sqlMain	= "SELECT *,c_code+' : '+c_name as c_full FROM dc_cost WHERE i_last=1 AND i_delete = ? ".$ww_cost." ORDER BY c_code";
	$arrParam	= array(DELETE_FALSE);
	$stmt = $db->QueryParam($sqlMain, $arrParam);
	if($stmt){
		${$root}[] = array(	"id"		=> '0', 
							"c_name"	=> '- เลือกทั้งหมด -');
		while($row =$db->Fetch($stmt))
		{
			$temp = array(	
							"id"		=> $row["dc_cost_id"], 
							"c_name"	=> $row["c_full"]
						);
			${$root}[] = $temp;
		}
	}
} else if ($_REQUEST ['type'] == 'dc_acc') {
	// dc_acc
	$sqlMain = "SELECT * FROM dc_acc
				WHERE
					i_last=1 AND i_group in (1,2,3) AND i_delete = ? and i_enable=".STATUS_ENABLE."
				ORDER BY c_code";
	$arrParam = array (
			DELETE_FALSE 
	);
	$stmt = $db->QueryParam ( $sqlMain, $arrParam );
	if ($stmt) {
		${$root} [] = array (
				"id" => '0',
				"c_name" => '- เลือกทั้งหมด -' 
		);
		while ( $row = $db->Fetch ( $stmt ) ) {
			$temp = array (
					"id" => $row ["dc_acc_id"],
					"c_name" => $row ["c_code"] . ' ' . $row ["c_name"] 
			);
			${$root} [] = $temp;
		}
	}
} else if ($_REQUEST ['type'] == 'dc_acc_main_lv2') {
	// dc_acc
	$sqlMain = "SELECT * FROM dc_acc
				WHERE
					i_last=2 AND i_group in (1,2,3) and i_level=? AND i_delete = ? and i_enable=".STATUS_ENABLE."
				ORDER BY c_code";
	$arrParam = array (
			2,
			DELETE_FALSE 
	);
	$stmt = $db->QueryParam ( $sqlMain, $arrParam );
	if ($stmt) {
		${$root} [] = array (
				"id" => '0',
				"c_name" => '- เลือกทั้งหมด -' 
		);
		while ( $row = $db->Fetch ( $stmt ) ) {
			$temp = array (
					"id" => $row ["dc_acc_id"],
					"c_name" => $row ["c_code"] . ' ' . $row ["c_name"] 
			);
			${$root} [] = $temp;
		}
	}
} else if ($_REQUEST ['type'] == 'dc_acc_main_lv3') {
	// dc_acc
	$sqlMain = "SELECT * FROM dc_acc
				WHERE
					i_last=2 AND i_group in (1,2,3) and i_level=? AND i_delete = ? and i_enable=".STATUS_ENABLE."
				ORDER BY c_code";
	$arrParam = array (
			3,
			DELETE_FALSE 
	);
	$stmt = $db->QueryParam ( $sqlMain, $arrParam );
	if ($stmt) {
		${$root} [] = array (
				"id" => '0',
				"c_name" => '- เลือกทั้งหมด -' 
		);
		while ( $row = $db->Fetch ( $stmt ) ) {
			$temp = array (
					"id" => $row ["dc_acc_id"],
					"c_name" => $row ["c_code"] . ' ' . $row ["c_name"] 
			);
			${$root} [] = $temp;
		}
	}
} else if ($_REQUEST ['type'] == 'dc_acc_main_lv4') {
	// dc_acc
	$sqlMain = "SELECT * FROM dc_acc
				WHERE
					i_last=2 AND i_group in (1,2,3) and i_level=? AND i_delete = ? and i_enable=".STATUS_ENABLE."
				ORDER BY c_code";
	$arrParam = array (
			4,
			DELETE_FALSE 
	);
	$stmt = $db->QueryParam ( $sqlMain, $arrParam );
	if ($stmt) {
		${$root} [] = array (
				"id" => '0',
				"c_name" => '- เลือกทั้งหมด -' 
		);
		while ( $row = $db->Fetch ( $stmt ) ) {
			$temp = array (
					"id" => $row ["dc_acc_id"],
					"c_name" => $row ["c_code"] . ' ' . $row ["c_name"] 
			);
			${$root} [] = $temp;
		}
	}
} else if ($_REQUEST ['type'] == 'dc_acc_main_lv5') {
	// dc_acc
	$sqlMain = "SELECT * FROM dc_acc
				WHERE
					i_last=2 AND i_group in (1,2,3) and i_level=? AND i_delete = ? and i_enable=".STATUS_ENABLE."
				ORDER BY c_code";
	$arrParam = array (
			5,
			DELETE_FALSE 
	);
	$stmt = $db->QueryParam ( $sqlMain, $arrParam );
	if ($stmt) {
		${$root} [] = array (
				"id" => '0',
				"c_name" => '- เลือกทั้งหมด -' 
		);
		while ( $row = $db->Fetch ( $stmt ) ) {
			$temp = array (
					"id" => $row ["dc_acc_id"],
					"c_name" => $row ["c_code"] . ' ' . $row ["c_name"] 
			);
			${$root} [] = $temp;
		}
	}
}
echo json_encode(array("debug"=>true,$root=>${$root}));
exit;
?>