<?php
require_once dirname(__DIR__, 4) . '/app/SqlSafe.php'; // C6 sqlInt/sqlStr/sqlNum/sqlIdent
include("../../conf/config.php"); 
include("../../lib/database/DatabaseServer.php");
include("../../lib/database/apiUtil.php");
include("../../lib/date/i_date.class.php");

###################
$db 	= new DatabaseServer();
$date 	= new i_date();
$util	= new apiUtil();
############################################################################################################
$mode	= @$_REQUEST["mode"];
$filter = @$_REQUEST["filter"];
$value	= @$_REQUEST["value"];
$i_read	= @$_REQUEST["i_read"];
###################
$root	= "data";
$data	= array();
###################
$limit 	= @$_REQUEST["limit"];
$dir 	= @$_REQUEST["dir"];
$sort 	= @$_REQUEST["sort"];
$start 	= @$_REQUEST["start"];
###################
if (!$util->get($start)) { $start = 0; }
if (!$util->get($limit)) { $limit = 100; }else{ $limit=($limit+$start); }
if (!$util->get($dir))	{ $dir 	= "ASC"; }
if (!$util->get($sort)) { $sort = "i_row"; }

#################################
 function getAccDtl($hdrID){
	global $db;
	$ret = $db->GetDataBySQL("select isnull(sum(b.gl_rep_conf_id),0) as dtl_id 
	from gl_rep_conf a 
	inner join gl_rep_conf_dtl b on a.gl_rep_conf_id=b.gl_rep_conf_id
	where a.gl_rep_conf_id=?", array($hdrID));  
	if ($ret>0) return true; 
	else return false; 
}
$arrParam = array();
$arrCountParam = array();
$sqlTempTable = "select gl_rep_conf_id
					, gl_dc_activity_id
					, c_name
					, i_row
					, i_source
					, i_source_item
					, i_level
					, i_show
					, isnull(f_total,0) as f_total
                    , c_comment
                    , i_enable
                    ,(select top 1 c_full_name from dc_user where dc_user_id=a.dc_user_create_id) as c_create_name
                    ,(select top 1 c_name from dc_cost where dc_cost_id=a.dc_user_create_cost_id) as c_cost_creat_name
                    , convert(varchar, d_create, 120) as d_create
                    ,(select top 1 c_full_name from dc_user where dc_user_id=a.dc_user_update_id) as c_update_name
                    ,(select top 1 c_name from dc_cost where dc_cost_id=a.dc_user_update_cost_id) as c_cost_update_name
                    , convert(varchar, [d_update], 120) as d_update 
                    , row_number() over (order by $sort $dir) as row 
                from gl_rep_conf a
                where 1 = ?".$util->viewAcc($i_read);
                
    $arrParam[] = 1;
    if($mode=="SEARCH"){
        if (isset($filter)&&$filter!="")
        {
            $sqlTempTable .= " and " . sqlIdent($filter) . " like ?";
            $arrParam[] = "%{$value}%";
        }
    }
    
    $arrCountParam = $arrParam;
    $arrParam[] = $start;
    $arrParam[] = $limit;
    
    $sqlMain = "select * from ({$sqlTempTable}) a WHERE a.row > ? and a.row <= ?"; 
    $stmt = $db->QueryParam($sqlMain, $arrParam);
    $i = $start + 1;
	while($row =$db->Fetch($stmt))				
	{
 
		
		$temp = array("no" => ($i++), 
                                "id"                        => $row["gl_rep_conf_id"],
								"gl_dc_activity_id"         => $row["gl_dc_activity_id"], 
                                "c_name"                    => $row["c_name"], 
								"i_source"                  => $row["i_source"],
								"i_source_item"             => $row["i_source_item"],
								"i_source_item1"             => $row["i_source"]==1?$row["i_source_item"]:1,
								"i_source_item2"             	=> $row["i_source"]==2?$row["i_source_item"]:1,
								"i_is_acc"             			=> getAccDtl($row["gl_rep_conf_id"])?true:false,
								"i_level"                  		=> $row["i_level"],
								"i_row"                  		=> $row["i_row"],
								"i_show"                  	=> $row["i_show"], 
								"f_total"                  	=> number_format($row["f_total"],2),
                                "c_comment"                 => $row["c_comment"], 
                                "i_enable"                  => $row["i_enable"],
                                "dc_user_create_id"         => $row["c_create_name"],
                                "dc_user_create_cost_id"    => $row["c_cost_creat_name"],
                                "d_create"                  => $date->extDateBuddha($row["d_create"]),
                                "dc_user_update_id"         => $row["c_update_name"],
                                "dc_user_update_cost_id"    => $row["c_cost_update_name"],
                                "d_update"                  => $date->extDateBuddha($row["d_update"])
                            );
		${$root}[] = $temp;
	}
    $sqlCount = "select count(*) as totalCount from ({$sqlTempTable}) a";
    $totalCount = $db->GetDataBySQL($sqlCount, $arrCountParam);
    echo json_encode(array("debug"=>true,"totalCount"=>$totalCount,$root=>${$root}));

    function get($a){ return isset($a) && !empty($a)?$a:null; }
?>