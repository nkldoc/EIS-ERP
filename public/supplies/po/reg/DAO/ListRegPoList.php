<?php
require_once dirname(__DIR__, 5) . '/app/SqlSafe.php'; // C6 sqlInt/sqlStr/sqlNum/sqlIdent
include("../../../conf/config.php") ;
include("../../conf/configDc.php") ;
include("../../../lib/database/DatabaseServer.php") ;
include("../../../lib/database/apiUtil.php") ;
include("../../../lib/date/i_date.class.php") ;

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
$rt     = "data" ;
$data	= array();
###################
$limit 	= @$_REQUEST["limit"];
$dir 	= @$_REQUEST["dir"];
$sort 	= @$_REQUEST["sort"];
$start 	= @$_REQUEST["start"];
###################
if (!$util->get($start)) { $start = 0; }
if (!$util->get($limit)) { $limit = 20; }else{ $limit=($limit+$start); }
 if ( ! $util -> get ( $dir ) ) {
    $dir = "DESC" ;
}
if ( ! $util -> get ( $sort ) ) {
    $sort = "dc_emp_id,i_enable, c_code" ;
}

#################################
$arrParam = array();
$arrCountParam = array();
$sqlTempTable = "select dc_emp_id
                    , dc_cost_id
                    , (select top 1 c_code+' '+c_name from vw_dc_cost where dc_cost_id=a.dc_cost_id) as c_cost_name
                    , dc_title_id
                    , c_code
                    , c_title
                    , c_name
                    , case when c_title = '-ไม่ระบุ-' then '' else c_title end+' '+c_name as c_full_name
                    , c_ref_value
                    , c_tax_value
                    , c_tel_home
                    , c_tel_office
                    , c_mobile
                    , c_email
                    , c_address
                    , c_address_card
                    , c_comment
                    , isnull(convert(varchar(10),d_birth,120), '') as d_birth
                    , isnull(convert(varchar(10),d_begin,120), '') as d_begin
                    , isnull(convert(varchar(10),d_resign,120), '') as d_resign
                    , i_enable
                    ,(select top 1 c_full_name from dc_user where dc_user_id=a.dc_user_create_id) as c_create_name
                    ,(select top 1 c_name from dc_cost where dc_cost_id=a.dc_user_create_cost_id) as c_cost_creat_name
                    , convert(varchar, d_create, 120) as d_create
                    ,(select top 1 c_full_name from dc_user where dc_user_id=a.dc_user_update_id) as c_update_name
                    ,(select top 1 c_name from dc_cost where dc_cost_id=a.dc_user_update_cost_id) as c_cost_update_name
                    , convert(varchar, d_update, 120) as d_update 
                    , row_number() over (order by $sort $dir) as row 
                from vw_dc_emp a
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
            $d_birth = ($row["d_birth"] != "")? $date->extDateBuddha($row["d_birth"]) : "";
            $d_begin = ($row["d_begin"] != "")? $date->extDateBuddha($row["d_begin"]) : "";
            $d_resign = ($row["d_resign"] != "")? $date->extDateBuddha($row["d_resign"]) : "";
            $temp = array("no" => ($i++), 
                            "id"                        => $row["dc_emp_id"],
                            "dc_cost_id"                => $row["dc_cost_id"],
                            "txtdc_cost_idID"           => $row["c_cost_name"],
                            "dc_title_id"               => $row["dc_title_id"],
                            "c_code"                    => $row["c_code"],
                            "c_title"                   => $row["c_title"],
                            "c_name"                    => $row["c_name"],
                            "c_full_name"               => $row["c_full_name"],
                            "c_ref_value"               => $row["c_ref_value"],
                            "c_tax_value"               => $row["c_tax_value"],
                            "c_tel_home"                => $row["c_tel_home"],
                            "c_tel_office"              => $row["c_tel_office"],
                            "c_mobile"                  => $row["c_mobile"],
                            "c_email"                   => $row["c_email"],
                            "c_address"                 => $row["c_address"],
                            "c_address_card"            => $row["c_address_card"],
                            "c_comment"                 => $row["c_comment"],
                            "d_birth"                   => $d_birth,
                            "d_begin"                   => $d_begin,
                            "d_resign"                  => $d_resign,
                            "i_enable"                  => $row["i_enable"],
                            "dc_user_create_id"         => $row["c_create_name"],
                            "dc_user_create_cost_id"    => $row["c_cost_creat_name"],
                            "d_create"                  => $date->extDateBuddha($row["d_create"]),
                            "dc_user_update_id"         => $row["c_update_name"],
                            "dc_user_update_cost_id"    => $row["c_cost_update_name"],
                            "d_update"                  => $date->extDateBuddha($row["d_update"])
                        );
		${$rt}[] = $temp;
	}
    $sqlCount = "select count(*) as totalCount from ({$sqlTempTable}) a";
    $totalCount = $db->GetDataBySQL($sqlCount, $arrCountParam);
    echo json_encode ( array ( "debug" => true , "totalCount" => $totalCount , $rt => ${$rt} ) ) ;

function get($a){ return isset($a) && !empty($a)?$a:null; }
?>