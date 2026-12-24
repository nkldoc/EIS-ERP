<?php
require_once dirname(__DIR__, 4) . '/app/SqlSafe.php'; // C6 sqlInt/sqlStr/sqlNum/sqlIdent
include("../../conf/config.php");
include("../../lib/database/DatabaseServer.php"); 
include("../../lib/date/i_date.class.php");
include("../conf/configDc.php");

$db 		= new DatabaseServer();
$date		= new i_date();

$root		= "data";
$data		= array();
$con		= null;

function List_QueryParam() {
	
	global $db, $date, $root, $data, $con, $arr_status;
 
	$totalCount		= 0;
	
	if($_REQUEST["i_enable"] > 0) { $con .= " AND a.i_enable = " . sqlInt($_REQUEST["i_enable"] ?? null); }
	if($_REQUEST["i_main"] > 0) { $con .= " AND a.i_main = " . sqlInt($_REQUEST["i_main"] ?? null); }
	
	$sqlMain = "SET NOCOUNT ON
				SELECT a.* FROM dc_bank a
				WHERE i_delete = ".DELETE_FALSE."
					{$con}
				ORDER BY c_code;";

	$stmt = $db->QueryParam( $sqlMain, array() );
	
	if( $stmt ) {
		while($row =$db->Fetch($stmt)) {
			$temp = array(	"no"				=> ++$totalCount,
							"c_code"			=> $row["c_code"],
							"name_shot"			=> $row["name_shot"],
							"c_name"			=> $row["c_name"],
							"i_main"			=> $row["i_main"],
							"i_enable"			=> $row["i_enable"],
							"c_comment"			=> $row["c_comment"] );
			
			${$root}[] = $temp;
		}
	}

	return json_encode(array("debug"=>true, "totalCount"=>$totalCount, $root=>${$root}));
}
?>
