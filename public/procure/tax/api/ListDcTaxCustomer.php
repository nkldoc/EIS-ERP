<?php
require_once dirname(__DIR__, 4) . '/app/SqlSafe.php'; // C6 sqlInt/sqlStr/sqlNum/sqlIdent
include("../../conf/config.php");
include("../conf/configTax.php");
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
if (!$util->get($limit)) { $limit = 20; }else{ $limit=($limit+$start); }
if (!$util->get($dir))	{ $dir 	= "ASC"; }
if (!$util->get($sort)) { $sort = "c_name"; }

#################################
$arrParam = array();
$arrCountParam = array();
$sqlTempTable = "select dc_tax_customer_id
                    , dc_tax_income_id
                    , c_name
                    , c_comment
                    , i_is_type
                    , case i_is_type 
                        when ".DC_TAX_IS_INCOME." then '<font color=blue>มีภาษีเงินได้</font>'
                        when ".DC_TAX_IS_INCOME_NONE." then '<font color=red>ไม่มีภาษีเงินได้</font>' 
                        else '' end as c_type
                    , i_dec_person
                    , i_type_tax
                    , case i_type_tax 
                        when ".TAX_NOT." then 'ยังไม่ระบุ'
                        when ".TAX_JURISTIC_PERSON." then 'นิติบุคคล' 
                        when ".TAX_NORMAL_PERSON." then 'บุคคลธรรมดา' 
                        else '' end as c_type_tax
                    , i_enable
                    , (select top 1 c_full_name from dc_user where dc_user_id=a.dc_user_create_id) as c_create_name
                    , (select top 1 c_name from dc_cost where dc_cost_id=a.dc_user_create_cost_id) as c_cost_creat_name
                    , convert(varchar, d_create, 120) as d_create
                    , (select top 1 c_full_name from dc_user where dc_user_id=a.dc_user_update_id) as c_update_name
                    , (select top 1 c_name from dc_cost where dc_cost_id=a.dc_user_update_cost_id) as c_cost_update_name
                    , convert(varchar, d_update, 120) as d_update 
                    , row_number() over (order by $sort $dir) as row 
                from vw_dc_tax_customer a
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
                            "id"                        => $row["dc_tax_customer_id"],
                            "dc_tax_income_id"          => $row["dc_tax_income_id"],
                            "c_name"                    => $row["c_name"],
                            "c_comment"                 => $row["c_comment"],
                            "i_is_type"                 => $row["i_is_type"],
                            "c_type"                    => $row["c_type"],
                            "i_dec_person"              => $row["i_dec_person"],
                            "i_type_tax"                => $row["i_type_tax"],
                            "c_type_tax"                => $row["c_type_tax"],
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