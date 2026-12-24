<?php
require_once dirname(__DIR__, 4) . '/app/SqlSafe.php'; // C6 sqlInt/sqlStr/sqlNum/sqlIdent
include("../../conf/config.php");
include("../../lib/database/DatabaseServer.php");
include("../../lib/date/i_date.class.php");

$db		= new DatabaseServer();
$date 	= new i_date();

$root		= "data";
$data		= array();

$mode		= $_REQUEST["mode"];
$arrParam	= array();
$addField	= null;
$addValue	= null;
$arrValue	= array();

switch ($mode) {

	case "ADD":
	case "EDIT":

		$msg	= "";

		$data["c_name"]									= $_REQUEST["c_name"];
		$data["c_comment"]								= $_REQUEST["c_comment"];
		$data["i_enable"]								= $_REQUEST["i_enable"];
		$data["i_delete"]								= 2;
		$data["dc_user_update_id"]						= $_SESSION["user_id"];
		$data["dc_user_update_cost_id"]					= $_SESSION["dc_cost_id"];
		$data["d_update"]								= date("Y-m-d H:i:s");

		if ($mode == "ADD") {
			$data["dc_user_create_id"]						= $_SESSION["user_id"];
			$data["dc_user_create_cost_id"]					= $_SESSION["dc_cost_id"];
			$data["d_create"]								= date("Y-m-d H:i:s");

			foreach ($data as $fld => $value) {
				$arrValue[] = ($value != "") ? $value : null;
				$addField .= ", {$fld}";
				$addValue .= ", ?";
			}

			$sql = "
				SET NOCOUNT ON
				INSERT INTO po_reason_protest (" . substr($addField, 1) . ",i_row) VALUES (" . substr($addValue, 1) . ",(select isnull(MAX(isnull(i_row,0)),0)+1 from po_reason_protest));
				SELECT @@IDENTITY as id;";

			$para	= $db->QueryParam($sql, $arrValue);
			$ss_id	= $db->Fetch($para);
			$id		= $ss_id["id"];

			// ============== //
			$addField	= null;
			$addValue	= null;
			unset($data);
			unset($arrValue);
			// ============== //

		} else if ($mode == "EDIT") {

			foreach ($data as $fld => $value) {
				$arrValue[]	= ($value != "") ? $value : null;
				$addField	.= ", {$fld} = ?";
			}

			$arrValue[] = $_REQUEST["id"];
			$sql		= "UPDATE po_reason_protest SET " . substr($addField, 1) . " WHERE po_reason_protest_id = ?";
			$para		= $db->QueryParam($sql, $arrValue);
			$id			= sqlIdSafe($_REQUEST["id"]);
		}

		// ============== //
		$addField	= null;
		$addValue	= null;
		unset($data);
		unset($arrValue);
		// ============== //

		if (@$para) {
			$re = array(
				"success"					=> true,
				"id"						=> $id,
				"msg"						=> ""
			);
		} else {
			$re = array(
				"success"					=> false,
				"msg"						=> $msg
			);
		}

		break;

	case "DELETE":

		$data["i_enable"]								= STATUS_DISABLE;
		$data["i_delete"]								= DELETE_TRUE;
		$data["dc_user_update_id"]						= $_SESSION["user_id"];
		$data["dc_user_update_cost_id"]					= $_SESSION["dc_cost_id"];
		$data["d_update"]								= date("Y-m-d H:i:s");

		foreach ($data as $fld => $value) {
			$arrValue[]	= ($value != "") ? $value : null;
			$addField	.= ", {$fld} = ?";
		}

		$arrValue[] = $_REQUEST["id"];
		$sql		= "UPDATE po_reason_protest SET i_row = i_row-1 where i_row > (SELECT i_row FROM po_reason_protest WHERE po_reason_protest_id = " . sqlInt($_REQUEST["id"] ?? null) . ");";
		$sql		.= "UPDATE po_reason_protest SET " . substr($addField, 1) . ",i_row = NULL WHERE po_reason_protest_id = ?;";
		//echo $sql ;exit;
		$para		= $db->QueryParam($sql, $arrValue);
		$id			= sqlIdSafe($_REQUEST["id"]);

		if (@$para) {
			$re = array(
				"success"					=> true,
				"id"						=> $id,
				"msg"						=> "ลบรายการเรียบร้อย"
			);
		} else {
			$re = array(
				"success"					=> false,
				"msg"						=> ""
			);
		}

		break;
}
echo json_encode($re);
exit;
