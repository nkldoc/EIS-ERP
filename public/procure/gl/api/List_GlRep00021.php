<?php
require_once dirname(__DIR__, 4) . '/app/SqlSafe.php'; // C6 sqlInt/sqlStr/sqlNum/sqlIdent
include ("../../conf/config.php");
include ("../../lib/database/DatabaseServer.php");
include ("../../lib/date/i_date.class.php");
include("../conf/configGl.php");

$db = new DatabaseServer ();
$date = new i_date ();

$root = "data";
$data = array ();
$con = null;

function List_QueryParam() {
	
	global $db, $date, $root, $data, $con, $arr_status;
	
	$totalCount = 0;

	$c_year		= (string)(@$_REQUEST["year"]);
	$c_mm		= (string)sprintf("%02d%",@$_REQUEST["month"],"");
	
	// dc_cost
	$for_id = explode ( ";", $_REQUEST ["dc_cost_id"] );
	if (! in_array ( "0", $for_id )) {
		$in = "";
		if (is_array ( $for_id )) {
			foreach ( $for_id as $val ) {
				$in .= ($in == "") ? $val : ", " . $val;
			}
			$con .= ($in != "") ? " AND aa.dc_cost_id IN (" . $in . ")" : "";
		}
	}
	
	//dc_acc
	if ($_REQUEST ["i_show_acc"] == 1) {
		$for_id = explode ( ";", $_REQUEST ["dc_acc_id_parent"] );
		if (! in_array ( "0", $for_id )) {
			$in = "";
			if (is_array ( $for_id )) {
				foreach ( $for_id as $val ) {
					$in .= ($in == "") ? $val : ", " . $val;
				}
				$con .= ($in != "") ? " AND cc.dc_acc_lv4_id IN (" . $in . ")" : "";
			}
		}
	} else if ($_REQUEST ["i_show_acc"] == 3) {
		$for_id = explode ( ";", $_REQUEST ["dc_acc_id_parent_lv5"] );
		if (! in_array ( "0", $for_id )) {
			$in = "";
			if (is_array ( $for_id )) {
				foreach ( $for_id as $val ) {
					$in .= ($in == "") ? $val : ", " . $val;
				}
				$con .= ($in != "") ? " AND cc.dc_acc_lv5_id IN (" . $in . ")" : "";
			}
		}
	} else if ($_REQUEST ["i_show_acc"] == 2) {
		$for_id = explode ( ";", $_REQUEST ["dc_acc_id"] );
		if (! in_array ( "0", $for_id )) {
			$in = "";
			if (is_array ( $for_id )) {
				foreach ( $for_id as $val ) {
					$in .= ($in == "") ? $val : ", " . $val;
				}
				$con .= ($in != "") ? " AND cc.dc_acc_id IN (" . $in . ")" : "";
			}
		}
	}
	
	if($_REQUEST["i_show"] == 2) {
		$i_show	= "AND ((ISNULL(b.f_begin_dr,0)!=0) OR (ISNULL(f_begin_cr,0)!=0)
					OR (ISNULL(f_dr,0)!=0) OR (ISNULL(f_cr,0)!=0)
					OR (ISNULL(f_end_dr,0)!=0) OR (ISNULL(f_end_cr,0)!=0))";
	} else { $i_show = ""; }

	$year_begin		= $_REQUEST["year"]-1;
	$year_end		= $_REQUEST["year"];
	$c_yyyymm_begin = $c_yyyymm_end = "";

	switch ($_REQUEST["month"])
	{
		case "10" :
		case "11" :
		case "12" :		$c_yyyymm_begin 		= $year_begin."" . sqlInt($_REQUEST["month"] ?? null);
 				break;
		default   :		$c_yyyymm_begin 		= $year_end."" . sqlInt($_REQUEST["month"] ?? null);
 				break; 
	}
	
 	switch ($_REQUEST["month2"])
	{
		case "10" :
		case "11" :
		case "12" :		$c_yyyymm_end 		= $year_begin."" . sqlInt($_REQUEST["month2"] ?? null);
 				break;
		default   :		$c_yyyymm_end 		= $year_end."" . sqlInt($_REQUEST["month2"] ?? null);
 				break; 
	}


	$sqlMain = "DECLARE @c_yyyy varchar(4) = '".$c_year."';
				DECLARE @c_mm varchar(2) = '".$c_mm."';

				DECLARE @c_yyyy_mm1 varchar(6) = '".$c_yyyymm_begin."'; 
				DECLARE @c_yyyy_mm2 varchar(6) = '".$c_yyyymm_end."'; 
			
				SET NOCOUNT ON
				SELECT
					a.*
					,CASE WHEN SUM(b.f_begin_dr-b.f_begin_cr) > 0 THEN SUM(b.f_begin_dr-b.f_begin_cr) ELSE 0 END AS begin_dr
					,CASE WHEN SUM(b.f_begin_cr-b.f_begin_dr) > 0 THEN SUM(b.f_begin_cr-b.f_begin_dr) ELSE 0 END AS begin_cr
					,CASE WHEN SUM(b.f_dr) > 0 THEN SUM(b.f_dr) ELSE 0 END AS dr
					,CASE WHEN SUM(b.f_cr) > 0 THEN SUM(b.f_cr) ELSE 0 END AS cr
					,CASE WHEN SUM(b.f_end_dr-b.f_end_cr) > 0 THEN SUM(b.f_end_dr-b.f_end_cr) ELSE 0 END AS end_dr
					,CASE WHEN SUM(b.f_end_cr-b.f_end_dr) > 0 THEN SUM(b.f_end_cr-b.f_end_dr) ELSE 0 END AS end_cr
				FROM (
					SELECT
						aa.dc_cost_id AS cost_id
						,aa.c_code AS cost_code
						,aa.c_name AS cost_name
						,cc.dc_acc_lv4_id AS lv4_id
						,cc.c_code_lv4 AS code_lv4
						,cc.c_name_lv4 AS name_lv4
						,cc.dc_acc_lv5_id AS lv5_id
						,cc.c_code_lv5 AS code_lv5
						,cc.c_name_lv5 AS name_lv5
						,cc.dc_acc_id
						,cc.c_code
						,cc.c_name
					FROM dc_cost aa
						CROSS JOIN dc_acc bb
						LEFT JOIN vw_dc_acc_with_parent cc ON bb.dc_acc_id = cc.dc_acc_id
					WHERE bb.i_level = 6 AND aa.i_last = 1
						AND bb.i_delete = ".DELETE_FALSE."
						AND bb.i_enable = ".STATUS_ENABLE."
						{$con}
				) a
					LEFT JOIN 	(SELECT 
										 (SELECT SUM(b1.f_begin_dr) FROM gl_balance_cost b1 WHERE b1.dc_acc_id=aa.dc_acc_id AND b1.dc_cost_acc_id=aa.dc_cost_acc_id AND b1.i_is_post=".BOOK_ACC_GL." AND b1.i_is_close_year = ".GL_CLOSE_YEAR_NONE." AND b1.c_yyyy_mm=@c_yyyy_mm1 GROUP BY b1.dc_cost_acc_id,b1.dc_acc_id) AS f_begin_dr
										,(SELECT SUM(b2.f_begin_cr) FROM gl_balance_cost b2 WHERE b2.dc_acc_id=aa.dc_acc_id AND b2.dc_cost_acc_id=aa.dc_cost_acc_id AND b2.i_is_post=".BOOK_ACC_GL." AND b2.i_is_close_year = ".GL_CLOSE_YEAR_NONE." AND b2.c_yyyy_mm=@c_yyyy_mm1 GROUP BY b2.dc_cost_acc_id,b2.dc_acc_id) AS f_begin_cr
										,SUM(aa.f_dr) as f_dr
										,SUM(aa.f_cr) as f_cr
										,(SELECT SUM(b3.f_end_dr) FROM gl_balance_cost b3 WHERE b3.dc_acc_id=aa.dc_acc_id AND b3.dc_cost_acc_id=aa.dc_cost_acc_id AND b3.i_is_post=".BOOK_ACC_GL." AND b3.i_is_close_year = ".GL_CLOSE_YEAR_NONE." AND b3.c_yyyy_mm=@c_yyyy_mm2 GROUP BY b3.dc_cost_acc_id,b3.dc_acc_id) AS f_end_dr
										,(SELECT SUM(b4.f_end_cr) FROM gl_balance_cost b4 WHERE b4.dc_acc_id=aa.dc_acc_id AND b4.dc_cost_acc_id=aa.dc_cost_acc_id AND b4.i_is_post=".BOOK_ACC_GL." AND b4.i_is_close_year = ".GL_CLOSE_YEAR_NONE." AND b4.c_yyyy_mm=@c_yyyy_mm2 GROUP BY b4.dc_cost_acc_id,b4.dc_acc_id) AS f_end_cr										 
										,aa.dc_cost_acc_id
										,aa.dc_acc_id
								FROM gl_balance_cost aa
								WHERE aa.i_is_post=".BOOK_ACC_GL."
									AND aa.i_is_close_year = ".GL_CLOSE_YEAR_NONE."
									AND (aa.c_yyyy_mm between @c_yyyy_mm1 AND @c_yyyy_mm2)
								GROUP BY aa.dc_cost_acc_id,aa.dc_acc_id
								) b
						ON a.cost_id = b.dc_cost_acc_id
						AND a.dc_acc_id = b.dc_acc_id
					WHERE 1=1 
						{$i_show}
				GROUP BY a.cost_id
						,a.cost_code
						,a.cost_name
						,a.lv4_id
						,a.code_lv4
						,a.name_lv4
						,a.lv5_id
						,a.code_lv5
						,a.name_lv5
						,a.dc_acc_id
						,a.c_code
						,a.c_name
				ORDER BY a.code_lv4, a.code_lv5, a.c_code,a.cost_code;";
		
	$arrParam	= array();
// echo $sqlMain;exit;
	$stmt = $db->QueryParam ( $sqlMain, $arrParam );
	
	if ($stmt) 
	{
		while ( $row = $db->Fetch ( $stmt ) ) 
		{
			
			if(@$ArrSum["begin_dr"]) { $ArrSum["begin_dr"] += $row["begin_dr"]; }
			else { $ArrSum["begin_dr"] = $row["begin_dr"]; }
			
			if(@$ArrSum["begin_cr"]) { $ArrSum["begin_cr"] += $row["begin_cr"]; }
			else { $ArrSum["begin_cr"] = $row["begin_cr"]; }
			
			if(@$ArrSum["dr"]) { $ArrSum["dr"] += $row["dr"]; }
			else { $ArrSum["dr"]	= $row["dr"]; }
			
			if(@$ArrSum["cr"]) { $ArrSum["cr"] += $row["cr"]; }
			else { $ArrSum["cr"] = $row["cr"]; }
			
			if(@$ArrSum["end_dr"]) { $ArrSum["end_dr"] += $row["end_dr"]; }
			else { $ArrSum["end_dr"] = $row["end_dr"]; }
			
			if(@$ArrSum["end_cr"]) { $ArrSum["end_cr"] += $row["end_cr"]; }
			else { $ArrSum["end_cr"] = $row["end_cr"]; }
			
			//======================== ACC LV4 ========================//
			$Arr[$row["lv4_id"]]["c_code"]			= $row ["code_lv4"];
			$Arr[$row["lv4_id"]]["c_name"]			= $row ["name_lv4"]; 
 
				if(@$Arr[$row["lv4_id"]]["begin_dr"]) { $Arr[$row["lv4_id"]]["begin_dr"] += $row["begin_dr"]; }
				else { $Arr[$row["lv4_id"]]["begin_dr"] = $row["begin_dr"]; }
				
				if(@$Arr[$row["lv4_id"]]["begin_cr"]) { $Arr[$row["lv4_id"]]["begin_cr"] += $row["begin_cr"]; }
				else { $Arr[$row["lv4_id"]]["begin_cr"] = $row["begin_cr"]; }
				
				if(@$Arr[$row["lv4_id"]]["dr"]) { $Arr[$row["lv4_id"]]["dr"] += $row["dr"]; }
				else { $Arr[$row["lv4_id"]]["dr"]	= $row["dr"]; }
				
				if(@$Arr[$row["lv4_id"]]["cr"]) { $Arr[$row["lv4_id"]]["cr"] += $row["cr"]; }
				else { $Arr[$row["lv4_id"]]["cr"] = $row["cr"]; }
				
				if(@$Arr[$row["lv4_id"]]["end_dr"]) { $Arr[$row["lv4_id"]]["end_dr"] += $row["end_dr"]; }
				else { $Arr[$row["lv4_id"]]["end_dr"] = $row["end_dr"]; }
				
				if(@$Arr[$row["lv4_id"]]["end_cr"]) { $Arr[$row["lv4_id"]]["end_cr"] += $row["end_cr"]; }
				else { $Arr[$row["lv4_id"]]["end_cr"] = $row["end_cr"]; }
 

			//======================== ACC LV 5 ========================//
			$Arr[$row["lv4_id"]]["data"][$row["lv5_id"]]["c_code"]			= $row ["code_lv5"];
			$Arr[$row["lv4_id"]]["data"][$row["lv5_id"]]["c_name"]			= $row ["name_lv5"]; 
 				
				if(@$Arr[$row["lv4_id"]]["data"][$row["lv5_id"]]["begin_dr"]) { $Arr[$row["lv4_id"]]["data"][$row["lv5_id"]]["begin_dr"] += $row["begin_dr"]; }
				else { $Arr[$row["lv4_id"]]["data"][$row["lv5_id"]]["begin_dr"] = $row["begin_dr"]; }
					
				if(@$Arr[$row["lv4_id"]]["data"][$row["lv5_id"]]["begin_cr"]) { $Arr[$row["lv4_id"]]["data"][$row["lv5_id"]]["begin_cr"] += $row["begin_cr"]; }
				else { $Arr[$row["lv4_id"]]["data"][$row["lv5_id"]]["begin_cr"] = $row["begin_cr"]; }
					
				if(@$Arr[$row["lv4_id"]]["data"][$row["lv5_id"]]["dr"]) { $Arr[$row["lv4_id"]]["data"][$row["lv5_id"]]["dr"] += $row["dr"]; }
				else { $Arr[$row["lv4_id"]]["data"][$row["lv5_id"]]["dr"]	= $row["dr"]; }
					
				if(@$Arr[$row["lv4_id"]]["data"][$row["lv5_id"]]["cr"]) { $Arr[$row["lv4_id"]]["data"][$row["lv5_id"]]["cr"] += $row["cr"]; }
				else { $Arr[$row["lv4_id"]]["data"][$row["lv5_id"]]["cr"] = $row["cr"]; }
					
				if(@$Arr[$row["lv4_id"]]["data"][$row["lv5_id"]]["end_dr"]) { $Arr[$row["lv4_id"]]["data"][$row["lv5_id"]]["end_dr"] += $row["end_dr"]; }
				else { $Arr[$row["lv4_id"]]["data"][$row["lv5_id"]]["end_dr"] = $row["end_dr"]; }
					
				if(@$Arr[$row["lv4_id"]]["data"][$row["lv5_id"]]["end_cr"]) { $Arr[$row["lv4_id"]]["data"][$row["lv5_id"]]["end_cr"] += $row["end_cr"]; }
				else { $Arr[$row["lv4_id"]]["data"][$row["lv5_id"]]["end_cr"] = $row["end_cr"]; }
			 	
			//======================== ACC LV 6 ========================//
			$Arr[$row["lv4_id"]]["data"][$row["lv5_id"]]["data"][$row["dc_acc_id"]]["c_code"]			= $row ["c_code"];
			$Arr[$row["lv4_id"]]["data"][$row["lv5_id"]]["data"][$row["dc_acc_id"]]["c_name"]			= $row ["c_name"];

				if(@$Arr[$row["lv4_id"]]["data"][$row["lv5_id"]]["data"][$row["dc_acc_id"]]["begin_dr"]) { $Arr[$row["lv4_id"]]["data"][$row["lv5_id"]]["data"][$row["dc_acc_id"]]["begin_dr"] += $row["begin_dr"]; }
				else { $Arr[$row["lv4_id"]]["data"][$row["lv5_id"]]["data"][$row["dc_acc_id"]]["begin_dr"] = $row["begin_dr"]; }
				
				if(@$Arr[$row["lv4_id"]]["data"][$row["lv5_id"]]["data"][$row["dc_acc_id"]]["begin_cr"]) { $Arr[$row["lv4_id"]]["data"][$row["lv5_id"]]["data"][$row["dc_acc_id"]]["begin_cr"] += $row["begin_cr"]; }
				else { $Arr[$row["lv4_id"]]["data"][$row["lv5_id"]]["data"][$row["dc_acc_id"]]["begin_cr"] = $row["begin_cr"]; }
				
				if(@$Arr[$row["lv4_id"]]["data"][$row["lv5_id"]]["data"][$row["dc_acc_id"]]["dr"]) { $Arr[$row["lv4_id"]]["data"][$row["lv5_id"]]["data"][$row["dc_acc_id"]]["dr"] += $row["dr"]; }
				else { $Arr[$row["lv4_id"]]["data"][$row["lv5_id"]]["data"][$row["dc_acc_id"]]["dr"]	= $row["dr"]; }
				
				if(@$Arr[$row["lv4_id"]]["data"][$row["lv5_id"]]["data"][$row["dc_acc_id"]]["cr"]) { $Arr[$row["lv4_id"]]["data"][$row["lv5_id"]]["data"][$row["dc_acc_id"]]["cr"] += $row["cr"]; }
				else { $Arr[$row["lv4_id"]]["data"][$row["lv5_id"]]["data"][$row["dc_acc_id"]]["cr"] = $row["cr"]; }
				
				if(@$Arr[$row["lv4_id"]]["data"][$row["lv5_id"]]["data"][$row["dc_acc_id"]]["end_dr"]) { $Arr[$row["lv4_id"]]["data"][$row["lv5_id"]]["data"][$row["dc_acc_id"]]["end_dr"] += $row["end_dr"]; }
				else { $Arr[$row["lv4_id"]]["data"][$row["lv5_id"]]["data"][$row["dc_acc_id"]]["end_dr"] = $row["end_dr"]; }
				
				if(@$Arr[$row["lv4_id"]]["data"][$row["lv5_id"]]["data"][$row["dc_acc_id"]]["end_cr"]) { $Arr[$row["lv4_id"]]["data"][$row["lv5_id"]]["data"][$row["dc_acc_id"]]["end_cr"] += $row["end_cr"]; }
				else { $Arr[$row["lv4_id"]]["data"][$row["lv5_id"]]["data"][$row["dc_acc_id"]]["end_cr"] = $row["end_cr"]; }					
			
		
			//======================== LAST LOOP @ DC_COST ========================//
			$Arr[$row["lv4_id"]]["data"][$row["lv5_id"]]["data"][$row["dc_acc_id"]]["data"][$row["cost_id"]]["c_code"]			= $row ["cost_code"];
			$Arr[$row["lv4_id"]]["data"][$row["lv5_id"]]["data"][$row["dc_acc_id"]]["data"][$row["cost_id"]]["c_name"]			= $row ["cost_name"];
		
				if(@$Arr[$row["lv4_id"]]["data"][$row["lv5_id"]]["data"][$row["dc_acc_id"]]["data"][$row["cost_id"]]["begin_dr"]) { $Arr[$row["lv4_id"]]["data"][$row["lv5_id"]]["data"][$row["dc_acc_id"]]["data"][$row["cost_id"]]["begin_dr"] += $row["begin_dr"]; }
				else { $Arr[$row["lv4_id"]]["data"][$row["lv5_id"]]["data"][$row["dc_acc_id"]]["data"][$row["cost_id"]]["begin_dr"] = $row["begin_dr"]; }
					
				if(@$Arr[$row["lv4_id"]]["data"][$row["lv5_id"]]["data"][$row["dc_acc_id"]]["data"][$row["cost_id"]]["begin_cr"]) { $Arr[$row["lv4_id"]]["data"][$row["lv5_id"]]["data"][$row["dc_acc_id"]]["data"][$row["cost_id"]]["begin_cr"] += $row["begin_cr"]; }
				else { $Arr[$row["lv4_id"]]["data"][$row["lv5_id"]]["data"][$row["dc_acc_id"]]["data"][$row["cost_id"]]["begin_cr"] = $row["begin_cr"]; }
					
				if(@$Arr[$row["lv4_id"]]["data"][$row["lv5_id"]]["data"][$row["dc_acc_id"]]["data"][$row["cost_id"]]["dr"]) { $Arr[$row["lv4_id"]]["data"][$row["lv5_id"]]["data"][$row["dc_acc_id"]]["data"][$row["cost_id"]]["dr"] += $row["dr"]; }
				else { $Arr[$row["lv4_id"]]["data"][$row["lv5_id"]]["data"][$row["dc_acc_id"]]["data"][$row["cost_id"]]["dr"]	= $row["dr"]; }
					
				if(@$Arr[$row["lv4_id"]]["data"][$row["lv5_id"]]["data"][$row["dc_acc_id"]]["data"][$row["cost_id"]]["cr"]) { $Arr[$row["lv4_id"]]["data"][$row["lv5_id"]]["data"][$row["dc_acc_id"]]["data"][$row["cost_id"]]["cr"] += $row["cr"]; }
				else { $Arr[$row["lv4_id"]]["data"][$row["lv5_id"]]["data"][$row["dc_acc_id"]]["data"][$row["cost_id"]]["cr"] = $row["cr"]; }
					
				if(@$Arr[$row["lv4_id"]]["data"][$row["lv5_id"]]["data"][$row["dc_acc_id"]]["data"][$row["cost_id"]]["end_dr"]) { $Arr[$row["lv4_id"]]["data"][$row["lv5_id"]]["data"][$row["dc_acc_id"]]["data"][$row["cost_id"]]["end_dr"] += $row["end_dr"]; }
				else { $Arr[$row["lv4_id"]]["data"][$row["lv5_id"]]["data"][$row["dc_acc_id"]]["data"][$row["cost_id"]]["end_dr"] = $row["end_dr"]; }
					
				if(@$Arr[$row["lv4_id"]]["data"][$row["lv5_id"]]["data"][$row["dc_acc_id"]]["data"][$row["cost_id"]]["end_cr"]) { $Arr[$row["lv4_id"]]["data"][$row["lv5_id"]]["data"][$row["dc_acc_id"]]["data"][$row["cost_id"]]["end_cr"] += $row["end_cr"]; }
				else { $Arr[$row["lv4_id"]]["data"][$row["lv5_id"]]["data"][$row["dc_acc_id"]]["data"][$row["cost_id"]]["end_cr"] = $row["end_cr"]; }

		} // end While $row
  
		if (isset ( $Arr )) 
		{
			switch ($_REQUEST ["i_show_acc"])
			{
				case "1" : //---------------------บัญชีคุม LV4  = บัญชีคุม LV4  + หน่วยงาน 
							foreach ( $Arr as $dc_acc_lv4_id => $ArrAccCONT4 ) 
							{ 
								// DC_ACC LEVEL 4 
								$temp	= array();
								
								$temp["i_type"] = 1; 
								$temp["c_code"] = $ArrAccCONT4["c_code"];
								$temp["c_name"] = $ArrAccCONT4["c_name"];
								
								$temp["f_begin_dr"]	= number_format($ArrAccCONT4["begin_dr"],2);
								$temp["f_begin_cr"]	= number_format($ArrAccCONT4["begin_cr"],2);
								$temp["f_dr"]		= number_format($ArrAccCONT4["dr"],2);
								$temp["f_cr"]		= number_format($ArrAccCONT4["cr"],2);
								$temp["f_end_dr"]	= number_format($ArrAccCONT4["end_dr"],2);
								$temp["f_end_cr"] 	= number_format($ArrAccCONT4["end_cr"],2);
								
								${$root} [] = $temp;

								if(is_array(@$ArrAccCONT4["data"])) {
									$lv4_no	= 0;
									foreach ( $ArrAccCONT4["data"] as $lv4_id => $ArrAccCONT5 ) 
									{ // DC_ACC LEVEL 5 
										if(is_array(@$ArrAccCONT5["data"])) 
										{ 
											foreach ( $ArrAccCONT5["data"] as $lv6_id => $ArrAccLastLV6 ) 
											{ // DC_ACC LEVEL 6 
												if(is_array(@$ArrAccLastLV6["data"])) {
													$lv6_no	= 0;
													$temp	= array();
													foreach ( $ArrAccLastLV6["data"] as $dc_cost_id => $ArrCOST ) 
													{	// DC_COST LAST LOOP 
														 
														$panda_r["i_type"] 			= 4; 
														$panda_r["no"] 				="";
														$panda_r["dc_acc_lv4_id"] 	= $dc_acc_lv4_id;
														$panda_r["c_code"] 			= $ArrCOST["c_code"];
														$panda_r["c_name"] 			= $ArrCOST["c_name"];   
														
														if(@$panda_r["f_begin_dr"]) { $panda_r["f_begin_dr"] += $ArrCOST["begin_dr"]; }
														else { $panda_r["f_begin_dr"] = $ArrCOST["begin_dr"]; }

														if(@$panda_r["f_begin_cr"]) { $panda_r["f_begin_cr"] += $ArrCOST["begin_cr"]; }
														else { $panda_r["f_begin_cr"] = $ArrCOST["begin_cr"]; }

														if(@$panda_r["f_dr"]) { $panda_r["f_dr"] += $ArrCOST["dr"]; }
														else { $panda_r["f_dr"] = $ArrCOST["dr"]; }

														if(@$panda_r["f_cr"]) { $panda_r["f_cr"] += $ArrCOST["cr"]; }
														else { $panda_r["f_cr"] = $ArrCOST["cr"]; }
														
														if(@$panda_r["f_end_dr"]) { $panda_r["f_end_dr"] += $ArrCOST["end_dr"]; }
														else { $panda_r["f_end_dr"] = $ArrCOST["end_dr"]; }

														if(@$panda_r["f_end_cr"]) { $panda_r["f_end_cr"] += $ArrCOST["end_cr"]; }
														else { $panda_r["f_end_cr"] = $ArrCOST["end_cr"]; }
																												
 												
													}
													$temp = $panda_r; 
												}

											}
										}
									}
								} 
								${$root} [] = $panda_r; 
								unset($panda_r); 
							}					
						break;
				case "3" : //---------------------บัญชีคุม LV5  = บัญชีคุม LV5  + หน่วยงาน
							foreach ( $Arr as $dc_acc_lv4_id => $ArrAccCONT4 ) 
							{ 
								// DC_ACC LEVEL 4  

								if(is_array(@$ArrAccCONT4["data"])) {
									$lv4_no	= 0;
									foreach ( $ArrAccCONT4["data"] as $lv4_id => $ArrAccCONT5 ) 
									{ // DC_ACC LEVEL 5 
										$temp	= array();
								
										$temp["i_type"] = 1; 
										$temp["c_code"] = $ArrAccCONT5["c_code"];
										$temp["c_name"] = $ArrAccCONT5["c_name"];
										
										$temp["f_begin_dr"]	= number_format($ArrAccCONT5["begin_dr"],2);
										$temp["f_begin_cr"]	= number_format($ArrAccCONT5["begin_cr"],2);
										$temp["f_dr"]		= number_format($ArrAccCONT5["dr"],2);
										$temp["f_cr"]		= number_format($ArrAccCONT5["cr"],2);
										$temp["f_end_dr"]	= number_format($ArrAccCONT5["end_dr"],2);
										$temp["f_end_cr"] 	= number_format($ArrAccCONT5["end_cr"],2);
										
										${$root} [] = $temp;                                    
										if(is_array(@$ArrAccCONT5["data"])) 
										{ 
											foreach ( $ArrAccCONT5["data"] as $lv6_id => $ArrAccLastLV6 ) 
											{ // DC_ACC LEVEL 6 
												if(is_array(@$ArrAccLastLV6["data"])) {
													$lv6_no	= 0;
													$temp	= array();
													foreach ( $ArrAccLastLV6["data"] as $dc_cost_id => $ArrCOST ) 
													{	// DC_COST LAST LOOP 
														
														$panda_q["i_type"] 			= 4; 
														$panda_q["no"] 				="";
														$panda_q["dc_acc_lv4_id"] 	= $lv4_id;
														$panda_q["c_code"] 			= $ArrCOST["c_code"];
														$panda_q["c_name"] 			= $ArrCOST["c_name"];   
														
														if(@$panda_q["f_begin_dr"]) { $panda_q["f_begin_dr"] += $ArrCOST["begin_dr"]; }
														else { $panda_q["f_begin_dr"] = $ArrCOST["begin_dr"]; }

														if(@$panda_q["f_begin_cr"]) { $panda_q["f_begin_cr"] += $ArrCOST["begin_cr"]; }
														else { $panda_q["f_begin_cr"] = $ArrCOST["begin_cr"]; }

														if(@$panda_q["f_dr"]) { $panda_q["f_dr"] += $ArrCOST["dr"]; }
														else { $panda_q["f_dr"] = $ArrCOST["dr"]; }

														if(@$panda_q["f_cr"]) { $panda_q["f_cr"] += $ArrCOST["cr"]; }
														else { $panda_q["f_cr"] = $ArrCOST["cr"]; }
														
														if(@$panda_q["f_end_dr"]) { $panda_q["f_end_dr"] += $ArrCOST["end_dr"]; }
														else { $panda_q["f_end_dr"] = $ArrCOST["end_dr"]; }

														if(@$panda_q["f_end_cr"]) { $panda_q["f_end_cr"] += $ArrCOST["end_cr"]; }
														else { $panda_q["f_end_cr"] = $ArrCOST["end_cr"]; }
																												
												
													}
													$temp = $panda_q; 
												}

											}
										}

										${$root} [] = $panda_q; 
										unset($panda_q); 										
										
									}
								} 
							//	${$root} [] = $panda_q; 
							//	unset($panda_q); 
							}

						break;		
				case "2" :  // บัญชีย่อย LV6  = บัญชีย่อย LV6  + หน่วยงาน
							foreach ( $Arr as $dc_acc_lv4_id => $ArrAccCONT4 ) 
							{ 
								// DC_ACC LEVEL 4  
								//echo "<br>ACC4=".$dc_acc_lv4_id;
								if(is_array(@$ArrAccCONT4["data"])) {
									$lv4_no	= 0;
									foreach ( $ArrAccCONT4["data"] as $lv4_id => $ArrAccCONT5 ) 
									{ // DC_ACC LEVEL 5               
										if(is_array(@$ArrAccCONT5["data"])) 
										{ 
											foreach ( $ArrAccCONT5["data"] as $lv6_id => $ArrAccLastLV6 ) 
											{ // DC_ACC LEVEL 6 
												$temp	= array();
								
												$temp["i_type"] = 3; 
												$temp["c_code"] = $ArrAccLastLV6["c_code"];
												$temp["c_name"] = $ArrAccLastLV6["c_name"];
												
												//echo "<br>Acc6 Name=".$ArrAccLastLV6["c_code"];

												$temp["f_begin_dr"]	= number_format($ArrAccLastLV6["begin_dr"],2);
												$temp["f_begin_cr"]	= number_format($ArrAccLastLV6["begin_cr"],2);
												$temp["f_dr"]		= number_format($ArrAccLastLV6["dr"],2);
												$temp["f_cr"]		= number_format($ArrAccLastLV6["cr"],2);
												$temp["f_end_dr"]	= number_format($ArrAccLastLV6["end_dr"],2);
												$temp["f_end_cr"] 	= number_format($ArrAccLastLV6["end_cr"],2);
												
												${$root} [] = $temp;                                                
												if(is_array(@$ArrAccLastLV6["data"])) {
													$lv6_no	= 0;
													$temp	= array();
													foreach ( $ArrAccLastLV6["data"] as $dc_cost_id => $ArrCOST ) 
													{	// DC_COST LAST LOOP 
														
														$panda_y["i_type"] 			= 4; 
														$panda_y["no"] 				="";
														$panda_y["dc_acc_lv4_id"] 	= $lv4_id;
														$panda_y["c_code"] 			= $ArrCOST["c_code"];
														$panda_y["c_name"] 			= $ArrCOST["c_name"];   
														
														if(@$panda_y["f_begin_dr"]) { $panda_y["f_begin_dr"] += $ArrCOST["begin_dr"]; }
														else { $panda_y["f_begin_dr"] = $ArrCOST["begin_dr"]; }

														if(@$panda_y["f_begin_cr"]) { $panda_y["f_begin_cr"] += $ArrCOST["begin_cr"]; }
														else { $panda_y["f_begin_cr"] = $ArrCOST["begin_cr"]; }

														if(@$panda_y["f_dr"]) { $panda_y["f_dr"] += $ArrCOST["dr"]; }
														else { $panda_y["f_dr"] = $ArrCOST["dr"]; }

														if(@$panda_y["f_cr"]) { $panda_y["f_cr"] += $ArrCOST["cr"]; }
														else { $panda_y["f_cr"] = $ArrCOST["cr"]; }
														
														if(@$panda_y["f_end_dr"]) { $panda_y["f_end_dr"] += $ArrCOST["end_dr"]; }
														else { $panda_y["f_end_dr"] = $ArrCOST["end_dr"]; }

														if(@$panda_y["f_end_cr"]) { $panda_y["f_end_cr"] += $ArrCOST["end_cr"]; }
														else { $panda_y["f_end_cr"] = $ArrCOST["end_cr"]; }
																												
												
													}
													$temp = $panda_y; 
													${$root} [] = $panda_y; 
													unset($panda_y); 													
												}

											}
										}
									}
								} 
								//${$root} [] = $panda_y; 
								//unset($panda_y); 
							}
						break;
				case "1" : //---------------------บัญชีคุม LV4  = บัญชีคุม LV4  + หน่วยงานcase "9" : //--------------------- ทั้งหมด  = บัญชีคุม LV4  + บัญชีคุม LV5  + บัญชีคุม LV6  + หน่วยงาน
				default  : 
							$lv4_no = 0;
							foreach ( $Arr as $dc_acc_lv4_id => $ArrAccCONT4 ) 
							{
								// DC_ACC LEVEL 4 
								$temp	= array();
								
								$temp["i_type"] 	= 1; 
								$temp["c_code"] 	= $ArrAccCONT4["c_code"];
								$temp["c_name"] 	= $ArrAccCONT4["c_name"];
								$temp["no"] 		= $lv4_no+1;
								$temp["f_begin_dr"]	= number_format($ArrAccCONT4["begin_dr"],2);
								$temp["f_begin_cr"]	= number_format($ArrAccCONT4["begin_cr"],2);
								$temp["f_dr"]		= number_format($ArrAccCONT4["dr"],2);
								$temp["f_cr"]		= number_format($ArrAccCONT4["cr"],2);
								$temp["f_end_dr"]	= number_format($ArrAccCONT4["end_dr"],2);
								$temp["f_end_cr"] 	= number_format($ArrAccCONT4["end_cr"],2); 
								
								${$root} [] = $temp;

								
								if(is_array(@$ArrAccCONT4["data"])) {
									$lv4_no	= 0;
									foreach ( $ArrAccCONT4["data"] as $lv4_id => $ArrAccCONT5 ) {
										// DC_ACC LEVEL 5
										$temp	= array();
										
										$temp["i_type"] = 2; 
										$temp["no"] 	= ($_REQUEST["i_show_acc"] == 1)? ++$lv4_no : "";
										$temp["c_code"] = $ArrAccCONT5["c_code"];
										$temp["c_name"] = $ArrAccCONT5["c_name"];
				
										$temp["f_begin_dr"]	= number_format($ArrAccCONT5["begin_dr"],2);
										$temp["f_begin_cr"]	= number_format($ArrAccCONT5["begin_cr"],2);
										$temp["f_dr"]		= number_format($ArrAccCONT5["dr"],2);
										$temp["f_cr"]		= number_format($ArrAccCONT5["cr"],2);
										$temp["f_end_dr"]	= number_format($ArrAccCONT5["end_dr"],2);
										$temp["f_end_cr"] 	= number_format($ArrAccCONT5["end_cr"],2);
					
											
										${$root} [] = $temp;
										
										if(is_array(@$ArrAccCONT5["data"])) {
											$lv5_no	= 0;
											foreach ( $ArrAccCONT5["data"] as $lv6_id => $ArrAccLastLV6 ) {
												// DC_ACC LEVEL 6
												$temp	= array();
												
												$temp["i_type"] = 3;
												$temp["no"] 	= ($_REQUEST["i_show_acc"] == 3)? ++$lv5_no : "";
												$temp["c_code"] = $ArrAccLastLV6["c_code"];
												$temp["c_name"] = $ArrAccLastLV6["c_name"];
						
												$temp["f_begin_dr"]	= number_format($ArrAccLastLV6["begin_dr"],2);
												$temp["f_begin_cr"]	= number_format($ArrAccLastLV6["begin_cr"],2);
												$temp["f_dr"]		= number_format($ArrAccLastLV6["dr"],2);
												$temp["f_cr"]		= number_format($ArrAccLastLV6["cr"],2);
												$temp["f_end_dr"]	= number_format($ArrAccLastLV6["end_dr"],2);
												$temp["f_end_cr"] 	= number_format($ArrAccLastLV6["end_cr"],2);
												 
												${$root} [] = $temp;
												
												if(is_array(@$ArrAccLastLV6["data"])) {
													$lv6_no	= 0;
													foreach ( $ArrAccLastLV6["data"] as $dc_cost_id => $ArrCOST ) {
														// DC_COST LAST LOOP
														$temp	= array();
														
														$temp["i_type"] = 4;
														$temp["no"] 	= ($_REQUEST["i_show_acc"] == 2)? ++$lv6_no : "";
														$temp["c_code"] = $ArrCOST["c_code"];
														$temp["c_name"] = $ArrCOST["c_name"]; 
														
														$temp["f_begin_dr"]	= number_format($ArrCOST["begin_dr"],2);
														$temp["f_begin_cr"]	= number_format($ArrCOST["begin_cr"],2);
														$temp["f_dr"]		= number_format($ArrCOST["dr"],2);
														$temp["f_cr"]		= number_format($ArrCOST["cr"],2);
														$temp["f_end_dr"]	= number_format($ArrCOST["end_dr"],2);
														$temp["f_end_cr"] 	= number_format($ArrCOST["end_cr"],2);
														
															
														${$root} [] = $temp;
													}
												}
											}
										}
									}
								}	 		
							} //end foreach
						break;
			} // end switch i_show_acc
			// SUM TOTAL
			$temp = array (
					"i_type"			=> 5,
					"f_begin_dr"		=> number_format($ArrSum["begin_dr"],2),
					"f_begin_cr"		=> number_format($ArrSum["begin_cr"],2),
					"f_dr"				=> number_format($ArrSum["dr"],2),
					"f_cr"				=> number_format($ArrSum["cr"],2),
					"f_end_dr"			=> number_format($ArrSum["end_dr"],2),
					"f_end_cr"			=> number_format($ArrSum["end_cr"],2)
				);
			 	
				${$root} [] = $temp;
		} // end if ARR
	
	} // end $stmt
		 
 
		return json_encode ( array ( "debug" => true, "totalCount" => $totalCount, $root => ${$root} ) );
		
} // end function List_QueryParam
	?>
	