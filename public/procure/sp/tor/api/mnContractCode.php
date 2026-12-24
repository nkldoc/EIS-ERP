<?php
require_once dirname(__DIR__, 5) . '/app/SqlSafe.php'; // C6 sqlInt/sqlStr/sqlNum/sqlIdent

//-- mnContractCode
include("../../../conf/config.php");
include("../../../lib/database/DatabaseServer.php");
include("../../../lib/database/apiUtil.php");
include("../../../lib/date/i_date.class.php");


$db = new DatabaseServer();
$date = new i_date();
$util = new apiUtil();

$mode = $_REQUEST["mode"];
if (in_array($mode, array('GENCODECST','SAVE_BACKDATE'), true)) {
    require_once __DIR__ . '/ContractProductTypeGuard.php';
    $productTypeError = contractProductTypeError($db, intval($_REQUEST['sp_tor_id'] ?? 0), intval($_REQUEST['sp_tor_contract_id'] ?? 0));
    if ($productTypeError !== '') {
        echo json_encode(array('success'=>false,'reval'=>1,'msg'=>$productTypeError));
        exit;
    }
}

// เลขสัญญาใช้ปีงบประมาณตามวันที่สัญญา ไม่ใช้ปีของ PR และไม่เชื่อปีที่หน้าจอส่งมา (ym_0)
$contractYear = 0;
if ($mode === 'GENCODECST') {
    require_once __DIR__ . '/ContractFiscalYear.php';
    $contractDay = trim((string)($_REQUEST['contract_date'] ?? ''));
    if ($contractDay === '') {
        // หน้าที่ไม่ได้ส่งวันที่มา ใช้วันที่ที่บันทึกไว้ในสัญญา
        $contractDay = (string) $db->GetDataBySQL(
            "SELECT CONVERT(varchar(10), d_doc_date, 23) FROM dbo.sp_tor_contract WHERE sp_tor_contract_id = ? AND sp_tor_id = ?",
            array(intval($_REQUEST['sp_tor_contract_id'] ?? 0), intval($_REQUEST['id'] ?? 0)));
    }
    $contractYear = contractFiscalYearBE($contractDay);
    if (!$contractYear) {
        echo json_encode(array('success'=>false,'reval'=>1,'msg'=>'กรุณาระบุและบันทึกวันที่สัญญาให้ถูกต้องก่อนออกเลขสัญญา'));
        exit;
    }
}

$table = "dbo.sp_tor_contract";
$keyName = "sp_tor_contract_id";
$data = $util->mnUser($_REQUEST);
$data["i_delete"] = DELETE_FALSE;

$re_id = null;
$generatedCode = null;
$stmt2 = true;
$stmt3 = true;

$type = array(1 => "ซ.", 2 => "จ.", 3 => "จ.");

//End fn updateStaus

$db->BeginTran();
if($data['mode']=="RETURNWARANTY"){
//null

} else if ($data['mode'] == "GENCODECST") {
    /* mode: "GENCODECST",
        id: Ext.HDR_ID,
        sp_tor_contract_id: Ext.SelectStore.data.sp_tor_contract_id,
        i_type_0: Ext.selectRow.data.i_purchase,
        i_type_contract: Ext.getCmp("i_type_contractID").getValue().inputValue,
        i_is_inv: Ext.getCmp("i_is_invID").getValue().inputValue, 
        ym_0: date_Ym,
        dd_0: date_dd,
        sp_typ_id_0: Ext.selectRow.data.tor_type_id,
        bg_type_id_0: Ext.selectRow.data.dc_expense_budget_type_id,*/
    $data['ym'] = (string) $contractYear; // ปีงบประมาณ พ.ศ. ตามวันที่สัญญา
    $data['dd'] = $_REQUEST['dd_0']; //วันที่เซนสัญญา 21 10 01 :: 20211001 3
    $data['dc_user_create_id'] = $data['dc_user_update_id'];
    $data['dc_user_create_cost_id'] = $data['dc_user_update_cost_id'];
    $bg_type_id = sqlIdSafe($_REQUEST['bg_type_id_0']); //แหล่งเงิน 5
    $sp_typ_id = sqlIdSafe($_REQUEST['sp_typ_id_0']); //ประเภท 4
    $i_type = $_REQUEST['i_type_0']; //สัญญาซื้อ 1
    $data['contract_type'] = $_REQUEST['contract_type_0']; //สัญญา หลัก/ย่อย
    $data['bg_type'] = str_pad($db->GetDataBySQL("select dc_expense_budget_type_id from dbo.dc_expense_budget_type where dc_expense_budget_type_id=? and i_enable=?", array($bg_type_id, 1)), 2, '0', STR_PAD_LEFT); //STR_PAD_LEFT แหล่งเงิน
    $data['sp_type_status'] = str_pad($db->GetDataBySQL("select sp_type_status_id from dbo.sp_type_status where sp_type_status_id=? and i_enabled=?", array($sp_typ_id, 1)), 2, '0', STR_PAD_LEFT); //STR_PAD_LEFT วิธีดำงาน

    $dc_cost2_idID = $db->GetDataBySQL("select top 1 dc_cost2_id from dbo.sp_tor where tor_id=?", array($data['id'])); //สายงาน id
    
    
    
    $departID = $db->GetDataBySQL("select c_sub from NMU_DATACENTER.dbo.dc_cost where dc_cost_id=?", array($dc_cost2_idID)); //สายงาน id
    $arrDe = array(2 => "01", 3 => "02", 6 => "03", 1 => "04", 4 => "05");
    $data["digitText"] = $departID;
    
//         print("Test => {$dc_cost2_idID}");
//             print_r($data);
//    exit();

//ประเภทสัญญา: 1=> สัญญา, 2 => ใบสั่ง, 3 => จะซื้อจะขาย 
    $arrCon = array(1 => "สญ.", 2 => "", 3 => "สญ.");
    $arrPe = array(1 => "ซ.", 2 => "จ.", 3 => "จ.");
    $data["c_type_contract"] = $arrCon[$data['i_type_contract']];
    $data["c_purchase"] = $arrPe[$data['i_type_0']]; 
    $data["c_code_gen"] = $data["c_type_contract"] . "" . $data["c_purchase"];
//    print_r($data);
//    exit();
} else if ($data['mode'] == "GENCODECTSNO") {

    /* 	update dbo.dc_doc set c_code='สญ.จ.', c_name = 'สัญญาหลักจ้าง' ,c_comment ='สัญญาหลักจ้าง' ,i_digit = 4 where dc_doc_id = 10216
      update dbo.dc_doc set c_code='สญ.ซ.', c_name = 'สัญญาหลักซื้อ' ,c_comment ='สัญญาหลักซื้' ,i_digit = 4 where dc_doc_id = 10217
      update dbo.dc_doc set c_code='สญ.จ.', c_name = 'สัญญาหลักเช่า' ,c_comment ='สัญญาหลักเช่า' ,i_digit = 4 where dc_doc_id = 10218
      update dbo.dc_doc set c_code='จ.', c_name = 'สัญญาย่อยจ้าง' ,c_comment ='' ,i_digit = 4 where dc_doc_id = 10220
      update dbo.dc_doc set c_code='ซ.', c_name = 'สัญญาย่อยซื้อ' ,c_comment ='' ,i_digit = 4 where dc_doc_id = 10221
      update dbo.dc_doc set c_code='จ.', c_name = 'สัญญาย่อยเช่า' ,c_comment ='' ,i_digit = 4 where dc_doc_id = 10222 */
    $sp_contract_year = $db->GetDataBySQL("SELECT a.i_year_be FROM NMU_ERP.dbo.sp_contract_year a WHERE  a.i_enabled = ? ", array($_REQUEST["i_enabled"]));
    $data['ym'] = $sp_contract_year ; // $data['ym'] = $_REQUEST['ym_0']; //วันที่เซนสัญญา 21 10 01 :: 20211001 2
    $data['dd'] = $_REQUEST['dd_0']; //วันที่เซนสัญญา 21 10 01 :: 20211001 3
    $data['dc_user_create_id'] = $data['dc_user_update_id'];
    $data['dc_user_create_cost_id'] = $data['dc_user_update_cost_id'];
    $bg_type_id = sqlIdSafe($_REQUEST['bg_type_id_0']); //แหล่งเงิน 5
    $sp_typ_id = sqlIdSafe($_REQUEST['sp_typ_id_0']); //ประเภท 4
    $i_type = $_REQUEST['i_type_0']; //สัญญาซื้อ 1
    $data['contract_type'] = $_REQUEST['contract_type_0']; //สัญญา หลัก/ย่อย
   // $data['bg_type'] = str_pad($db->GetDataBySQL("select dc_expense_budget_type_id from dbo.dc_expense_budget_type where dc_expense_budget_type_id=? and i_enable=?", array($bg_type_id, 1)), 2, '0', STR_PAD_LEFT); //STR_PAD_LEFT แหล่งเงิน
    $data['sp_type_status'] = str_pad($db->GetDataBySQL("select sp_type_status_id from dbo.sp_type_status where sp_type_status_id=? and i_enabled=?", array($sp_typ_id, 1)), 2, '0', STR_PAD_LEFT); //STR_PAD_LEFT วิธีดำงาน
    $departID = $db->GetDataBySQL("select emp_code from dbo.sp_emp where sp_emp_id =?", array($_REQUEST['sp_emp_id'])); //สายงาน id
    $data["digitText"] = $departID;
    $arrCon = array(1 => "สญ.", 2 => "", 3 => "สญ.");
    $arrPe = array(1 => "ซ.", 2 => "จ.", 3 => "จ.");
    $data["c_type_contract"] = $arrCon[$data['i_type_contract']];
    $data["c_purchase"] = $arrPe[$data['i_type_0']]; 
    $data["c_code_gen"] = $data["c_type_contract"] . "" . $data["c_purchase"];
    
//    print_r($data);
//    exit();
} else if ($data['mode'] == "GENCODECTSNOTOR") { 
    
    $data['ym'] = $_REQUEST['ym_0']; //วันที่เซนสัญญา 21 10 01 :: 20211001 2
    $data['dd'] = $_REQUEST['dd_0']; //วันที่เซนสัญญา 21 10 01 :: 20211001 3
    $data['dc_user_create_id'] = $data['dc_user_update_id'];
    $data['dc_user_create_cost_id'] = $data['dc_user_update_cost_id'];
    $bg_type_id = sqlIdSafe($_REQUEST['bg_type_id_0']); //แหล่งเงิน 5
    $sp_typ_id = sqlIdSafe($_REQUEST['sp_typ_id_0']); //ประเภท 4
    $i_type = $_REQUEST['i_type_0']; //สัญญาซื้อ 1
    $data['contract_type'] = $_REQUEST['contract_type_0']; //สัญญา หลัก/ย่อย
   // $data['bg_type'] = str_pad($db->GetDataBySQL("select dc_expense_budget_type_id from dbo.dc_expense_budget_type where dc_expense_budget_type_id=? and i_enable=?", array($bg_type_id, 1)), 2, '0', STR_PAD_LEFT); //STR_PAD_LEFT แหล่งเงิน
    $data['sp_type_status'] = str_pad($db->GetDataBySQL("select sp_type_status_id from dbo.sp_type_status where sp_type_status_id=? and i_enabled=?", array($sp_typ_id, 1)), 2, '0', STR_PAD_LEFT); //STR_PAD_LEFT วิธีดำงาน
    $departID = $db->GetDataBySQL("select dc_department_id from dbo.sp_tor_no where tor_id=?", array($data["id"])); //สายงาน id
    $arrDe = array(2 => "01", 3 => "02", 6 => "03");
    $data["digitText"] = $arrDe[$departID]; 
    $arrCon = array(1 => "สญ.", 2 => "", 3 => "สญ.");
    $arrPe = array(1 => "ซ.", 2 => "จ.", 3 => "จ.");
    $data["c_type_contract"] = $arrCon[$data['i_type_contract']];
    $data["c_purchase"] = $arrPe[$data['i_type_0']]; 
    $data["c_code_gen"] = $data["c_type_contract"] . "" . $data["c_purchase"];
    
//    print_r($data);
//    exit();

} else if ($data['mode'] == "GENCODESUB") {
    $data["c_code_gen"] = ""; //contract sign
    $data['ym'] = $_REQUEST['ym_0']; //วันที่เซนสัญญา 21 10 01 :: 20211001 2
    $data['dd'] = $_REQUEST['dd_0']; //วันที่เซนสัญญา 21 10 01 :: 20211001 3
    $data['dc_user_create_id'] = $data['dc_user_update_id'];
    $data['dc_user_create_cost_id'] = $data['dc_user_update_cost_id'];
    $bg_type_id = sqlIdSafe($_REQUEST['bg_type_id_0']); //แหล่งเงิน 5
    $sp_typ_id = sqlIdSafe($_REQUEST['sp_typ_id_0']); //ประเภท 4
    $i_type = $_REQUEST['i_type_0']; //สัญญาซื้อ 1
    $data['contract_type'] = $_REQUEST['contract_type_0']; //สัญญา หลัก/ย่อย
    $data['bg_type'] = str_pad($db->GetDataBySQL("select dc_expense_budget_type_id from dbo.dc_expense_budget_type where dc_expense_budget_type_id=? and i_enable=?", array($bg_type_id, 1)), 2, '0', STR_PAD_LEFT); //STR_PAD_LEFT แหล่งเงิน
    $data['sp_type_status'] = str_pad($db->GetDataBySQL("select sp_type_status_id from dbo.sp_type_status where sp_type_status_id=? and i_enabled=?", array($sp_typ_id, 1)), 2, '0', STR_PAD_LEFT); //STR_PAD_LEFT วิธีดำงาน
    $departID = $db->GetDataBySQL("select dc_department_id from dbo.sp_tor where tor_id=?", array($data["id"])); //สายงาน id
    $arrDe = array(2 => "01", 3 => "02", 6 => "03");
    $data["digitText"] = $arrDe[$departID];


}
switch ($mode) {
    case "RETURNWARANTY":
        $sql3 = "UPDATE dbo.sp_tor_contract
        SET i_is_return = 1 ,
            d_return_warranty = '" . sqlStr($data['d_return_warranty'] ?? null) . "',
            c_return_warranty = '" . sqlStr($data['c_return_warranty'] ?? null) . "',
            c_return_comment = '" . sqlStr($data['c_return_comment'] ?? null) . "',
            dc_user_update_id = " . sqlInt($data['dc_user_update_id'] ?? null) . ",
            dc_user_update_cost_id = " . sqlInt($data['dc_user_update_cost_id'] ?? null) . ",
            d_update = '" . sqlStr($data['d_update'] ?? null) . "'
        WHERE sp_tor_contract_id = " . sqlInt($data['id'] ?? null) . ""; 
        // $sql3; exit();
        $stmt = $db->QueryParam($sql3, array());
        if($stmt){ $re_id = $data['id'];}
        break;
    case "GENCODECST":
        $ret_id = $data["id"];
        $data["code"] = (string) $data["c_code_gen"];
        $arrParam2 = array($data["code"], $data['ym'], $data["digitText"], $data['dc_user_create_id'], $data['dc_user_create_cost_id'], $ret_id);
        $sql2 = "EXEC dbo.SP_GEN_CODE_CONTRACT ?, ?, ?, ?, ?, ?;";
	   
//	    echo $db->debugSql($sql2, $arrParam2);
//	   exit;

//	   echo $sql2;
//        print_r($arrParam2);
//        exit;
        $stmt = $db->QueryParam($sql2, $arrParam2);
        $arr_gen_code = $stmt ? $db->Fetch($stmt) : false;
        $c_code = $arr_gen_code ? trim((string)($arr_gen_code["c_code_gen"] ?? "")) : "";
        $ref_id = $arr_gen_code["reference_id"] ?? null;
//        echo $c_code;
//        echo "\n";
//        echo $ref_id;
//        exit;
        if ($c_code !== "" && intval($ret_id) === intval($ref_id)) {
            $sql3 = "UPDATE {$table} SET c_code = ? WHERE {$keyName} = ? AND ISNULL(c_code, '') = ''";
            $stmt3 = $db->QueryParam($sql3, array($c_code, intval($_REQUEST['sp_tor_contract_id'])));
            if ($stmt3 && sqlsrv_rows_affected($stmt3) > 0) {
                $generatedCode = $c_code;
            } else {
                $stmt3 = false;
                $sql = "ไม่พบสัญญาที่รอออกเลข หรือสัญญานี้มีเลขแล้ว";
            }
        } else {
            $stmt3 = false;
            $sql = "ระบบไม่สามารถสร้างเลขสัญญาได้ กรุณาตรวจสอบประเภทสัญญา ปีงบประมาณ และข้อมูลสายงาน";
        }
        break;
//        echo $sql3;
//        print_r($data);
//        exit();
    case "GENCODECTSNO":

        $ret_id = $data["id"];
        $data["code"] = (string) $data["c_code_gen"];
        $arrParam2 = array($data["code"], $data['ym'], $data["digitText"], $data['dc_user_create_id'], $data['dc_user_create_cost_id'], $ret_id);
        $sql2 = "EXEC dbo.SP_GEN_CODE_CONTRACT ?, ?, ?, ?, ?, ?;";
//        echo $sql2;
//        print_r($arrParam2);
//        exit;
        $stmt = $db->QueryParam($sql2, $arrParam2);
        $arr_gen_code = $db->Fetch($stmt);
        $c_code = $arr_gen_code["c_code_gen"];//$data["code"]. substr($arr_gen_code["c_code_gen"], 1);
        $ref_id = $arr_gen_code["reference_id"];
//        echo $c_code;
//        echo "\n";
//        echo $ref_id;
//        exit;
        if ($ret_id == $ref_id) {
            $sql3 = "UPDATE {$table} SET c_code= '{$c_code}' WHERE {$keyName} = " . sqlInt($_REQUEST['sp_tor_contract_id'] ?? null) . "";
            $stmt3 = $db->QueryParam($sql3, array());
        }
        break;
//        echo $sql3;
//        print_r($data);
//        exit();
    case "GENCODECTSNOTOR":

        $ret_id = $data["id"];
        $data["code"] = (string) $data["c_code_gen"];
        $arrParam2 = array($data["code"], $data['ym'], $data["digitText"], $data['dc_user_create_id'], $data['dc_user_create_cost_id'], $ret_id);
        $sql2 = "EXEC dbo.SP_GEN_CODE_CONTRACT ?, ?, ?, ?, ?, ?;";
//        echo $sql2;
//        print_r($arrParam2);
//        exit;
        $stmt = $db->QueryParam($sql2, $arrParam2);
        $arr_gen_code = $db->Fetch($stmt);
        $c_code = $arr_gen_code["c_code_gen"];//$data["code"]. substr($arr_gen_code["c_code_gen"], 1);
        $ref_id = $arr_gen_code["reference_id"];
//        echo $c_code;
//        echo "\n";
//        echo $ref_id;
//        exit;
        if ($ret_id == $ref_id) {
            $sql3 = "UPDATE dbo.sp_tor_contract_no SET c_code= '{$c_code}' WHERE {$keyName} = " . sqlInt($_REQUEST['sp_tor_contract_id'] ?? null) . "";
            $stmt3 = $db->QueryParam($sql3, array());
        }
        break;
//        echo $sql3;
//        print_r($data);
//        exit();
    case "GENCODESUB":

//        $ret_id = $data["id"];
//        $data["code"] = (string) $data["c_code_gen"] . $type[$i_type];
//        $arrParam2 = array($data["code"], $data['ym'], $data["digitText"], $data['dc_user_create_id'], $data['dc_user_create_cost_id'], $ret_id);
//        $sql2 = "EXEC dbo.SP_GEN_CODE_CONTRACT ?, ?, ?, ?, ?, ?;";
//        $stmt = $db->QueryParam($sql2, $arrParam2);
//        $arr_gen_code = $db->Fetch($stmt);
//        $c_code = $arr_gen_code["c_code_gen"];
//        $ref_id = $arr_gen_code["reference_id"];

//        if ($ret_id == $ref_id) { }
        $row = $db->GetDataBySQL("select left(c_code,len(c_code)-5) as front,right(c_code,5) as back from dbo.sp_tor_contract where sp_tor_id=?", array($data["id"]));
        $c_code = $row['front'] . '/' . '0' . $row['back'];
        echo $c_code;
        exit();
        $sql3 = "UPDATE sp_po_hdr SET c_code= '{$c_code}' WHERE sp_po_id = " . sqlInt($_REQUEST['sp_po_id'] ?? null) . "";
        $stmt3 = $db->QueryParam($sql3, array());

        break;
}

if ($stmt && $stmt2 && $stmt3) {
    $db->CommitTran();
    $re = array("reval" => 0, "success" => "Success", "msg" => "บันทึกเรียบร้อยแล้ว", "id" => intVal($re_id));
    if ($generatedCode !== null) $re["code"] = $generatedCode;
} else {
    $db->RollBackTran();
    $re = array("reval" => 1, "success" => "Error", "msg" => "check statement : {$sql}");
}

echo json_encode($re);
exit;
