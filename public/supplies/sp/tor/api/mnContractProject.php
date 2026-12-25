<?php
require_once dirname(__DIR__, 5) . '/app/SqlSafe.php'; // C6 sqlInt/sqlStr/sqlNum/sqlIdent

include("../../../conf/config.php");
include("../../../lib/database/DatabaseServer.php");
include("../../../lib/database/apiUtil.php");
include("../../../lib/date/i_date.class.php");
require_once __DIR__ . '/PrNoneFix.php';
require_once __DIR__ . '/projectOverlap.php';

$db = new DatabaseServer();
$date = new i_date();
$util = new apiUtil();

$mode = $_REQUEST["mode"];
// These lookups do not change session state; do not serialize other tabs/requests.
if (in_array($mode, ['PARENT_NONE_FIX', 'PLAN_BUDGET_TYPE', 'PROJECT_OVERLAP'], true) && session_status() === PHP_SESSION_ACTIVE) {
    session_write_close();
}
$table = "dbo.sp_tor";
$keyName = "tor_id";
$data = $util->mnUser($_REQUEST);
$data["i_delete"] = DELETE_FALSE;
$c_code_gen = "TOR";
$re_id = null;
$re_id2 = null;
$stmt2 = true;
$stmt3 = true;
$ret_id = null;
$ret_id2= null;
$db->BeginTran();
$projectOverlap = null;
$projectOverlap2 = null;
if (in_array($mode, array('ADD','EDIT'), true) && in_array(intval($_REQUEST['i_booking_bg'] ?? 0), array(2,3), true)) {
    $childId = $mode === 'EDIT' ? intval($_REQUEST['sp_tor_contract_pro_id'] ?? 0) : 0;
    $parentId = intval($_REQUEST['sp_tor_contract_id'] ?? 0);
    if ($childId) $parentId = intval($db->GetDataBySQL('SELECT parent_id FROM dbo.sp_tor_contract WHERE sp_tor_contract_id=?', array($childId)));
    $rows = array();
    $overlapStmt = projectOverlapRows($db, $parentId, $childId);
    while ($overlapStmt && $row = $db->Fetch($overlapStmt)) $rows[] = $row;
    $code = trim((string)($_REQUEST['project_overlap_code'] ?? ''));
    $code2 = trim((string)($_REQUEST['c_ovlap2'] ?? $_REQUEST['c_overlap2'] ?? ''));
    $projectOverlap = projectOverlapSelection($db, $rows, $parentId, $childId, $code);
    if ($code2 !== '') $projectOverlap2 = projectOverlapSelection($db, $rows, $parentId, $childId, $code2);
    if (!$projectOverlap || ($code2 !== '' && (!$projectOverlap2 || $code === $code2))) {
        $db->RollBackTran();
        echo json_encode(array('success'=>false,'msg'=>'กรุณาเลือกใบกันเหลื่อมของหน่วยงานสัญญา และเลือกใบที่ 2 ไม่ซ้ำกับใบแรก'));
        exit;
    }
}


switch ($mode) {
    case "PROJECT_OVERLAP":
        $rows = array();
        $overlapStmt = projectOverlapRows($db, intval($_REQUEST['sp_tor_contract_id'] ?? 0), intval($_REQUEST['sp_tor_contract_pro_id'] ?? 0));
        while ($overlapStmt && $row = $db->Fetch($overlapStmt)) $rows[] = $row;
        $db->RollBackTran();
        echo json_encode(array('success'=>(bool)$overlapStmt,'data'=>$rows));
        exit;

    case "UPDATE_SIGN_NONE_FIX":
    case "UPDATE_PARENT_NONE_FIX":
        if (empty($_SESSION['user_id'])) {
            $db->RollBackTran();http_response_code(401);
            echo json_encode(array('success'=>false,'msg'=>'Session expired'));exit;
        }
        $eligible=prNoneFixEligibilitySql('t');
        if ($mode==='UPDATE_SIGN_NONE_FIX') {
            // This separate action may be used before the new contract is saved.
            $contractId=intval($_REQUEST['sp_tor_contract_id'] ?? 0);
            $parentStmt=$db->QueryParam("SELECT t.tor_id,t.i_type_bg FROM dbo.sp_tor t
                WHERE t.tor_id=? AND t.i_enabled=1
                  AND ({$eligible} OR t.i_none_fix=1 OR (?=1 AND t.i_purchase=1))
                  AND (?=0 OR EXISTS (SELECT 1 FROM dbo.sp_tor_contract c
                      WHERE c.sp_tor_contract_id=? AND c.sp_tor_id=t.tor_id AND c.i_enabled=1))",
                array(intval($_REQUEST['sp_tor_id'] ?? 0),intval($_REQUEST['sale_selected'] ?? 0),$contractId,$contractId));
        } else {
            $parentStmt=$db->QueryParam("SELECT t.tor_id,t.i_type_bg FROM dbo.sp_tor_contract c
                INNER JOIN dbo.sp_tor t ON t.tor_id=c.sp_tor_id
                WHERE c.sp_tor_contract_id=? AND c.i_enabled=1 AND t.i_enabled=1
                  AND {$eligible}",array(intval($_REQUEST['sp_tor_contract_id'] ?? 0)));
        }
        $parent=$parentStmt?$db->Fetch($parentStmt):false;
        if (!$parent) {
            $db->RollBackTran();echo json_encode(array('success'=>false,'msg'=>'ไม่พบสัญญาโครงการต่อเนื่องหรือจะซื้อจะขายที่แก้ไขเงื่อนไขได้'),JSON_UNESCAPED_UNICODE);exit;
        }
        $flag=prNoneFixValue(2,$_REQUEST['i_none_fix'] ?? 0);
        $stmt=$db->QueryParam("UPDATE dbo.sp_tor SET i_none_fix=?,d_update=GETDATE(),dc_user_update_id=?,dc_user_update_cost_id=? WHERE tor_id=?",
            array($flag,$_SESSION['user_id'],$_SESSION['dc_cost_id'] ?? null,$parent['tor_id']));
        if ($stmt) $stmt=prRestoreNoneFixFromParent($db,$parent['tor_id']);
        if ($stmt) $stmt=prSyncNoneFixChildren($db,$parent['tor_id']);
        if ($stmt) $db->CommitTran(); else $db->RollBackTran();
        echo json_encode(array('success'=>(bool)$stmt,'i_none_fix'=>$flag,'msg'=>$stmt?'บันทึกเงื่อนไขสัญญาหลักและปรับปรุง PR ลูกทุกปีแล้ว':'บันทึกไม่สำเร็จ'),JSON_UNESCAPED_UNICODE);
        exit;
    case "PARENT_NONE_FIX":
        $parent=prLoadNoneFix($db,intval($_REQUEST['sp_tor_id'] ?? 0),intval($_REQUEST['sp_tor_contract_id'] ?? 0));
        $db->RollBackTran();
        echo json_encode(array('success'=>(bool)$parent,'i_none_fix'=>$parent?intval($parent['i_none_fix']):0,'can_update'=>$parent&&!empty($parent['can_update'])));
        exit;
    case "PLAN_BUDGET_TYPE":
        // แหล่งเงินตามแผนงบประมาณ (NMU_EIS..bg_budget_hdr_plan / bg_budget_dtl_plan) ของรหัสงบประมาณ + ปีงบ (ค.ศ.)
        // ใช้ตั้งค่าแหล่งเงินอัตโนมัติในฟอร์ม PR ย่อยโครงการต่อเนื่อง (project.js) - อ่านอย่างเดียว
        $root = "data";
        $sqlMain = "SELECT DISTINCT h.dc_expense_budget_type_id
                      FROM " . DB_NMU_EIS . "bg_budget_dtl_plan d
                      INNER JOIN " . DB_NMU_EIS . "bg_budget_hdr_plan h ON h.bg_budget_hdr_plan_id = d.bg_budget_hdr_plan_id
                     WHERE h.i_enable = 1 AND d.bg_expense_id = ? AND h.i_year = ?";
        $stmt = $db->QueryParam($sqlMain, array(intval($_REQUEST["bg_expense_id"] ?? 0), intval($_REQUEST["i_year"] ?? 0)));
        ${$root} = array();
        while ($stmt && $row = $db->Fetch($stmt)) {
            ${$root}[] = array("dc_expense_budget_type_id" => intval($row["dc_expense_budget_type_id"]));
        }
        $db->RollBackTran();
        echo json_encode(array("success" => true, "totalCount" => count(${$root}), $root => ${$root}));
        exit;
    case "UP_SUB_BUDGET_TYPE":
        // หน้าต่างจองเงิน PO ย่อย (project.js) : แหล่งเงินที่เลือก (ตามแผน) ต่างจากที่บันทึกไว้
        // บันทึกลง PR ย่อย (sp_tor) + สัญญาย่อย (sp_tor_contract) ก่อนจอง แบบเดียวกับโหมด EDIT
        $bgTypeId = intval($_REQUEST['dc_expense_budget_type_id'] ?? 0);
        $torProId = intval($_REQUEST['sp_tor_pro_id'] ?? 0);
        $contractProId = intval($_REQUEST['sp_tor_contract_pro_id'] ?? 0);
        if ($bgTypeId > 0 && $torProId > 0 && $contractProId > 0) {
            $d_update = date("Y-m-d H:i:s");
            $sql = "UPDATE dbo.sp_tor SET dc_expense_budget_type_id = ?, d_update = ?, dc_user_update_id = ?, dc_user_update_cost_id = ? WHERE tor_id = ?;
                    UPDATE dbo.sp_tor_contract SET dc_expense_budget_type_id = ?, d_update = ?, dc_user_update_id = ?, dc_user_update_cost_id = ? WHERE sp_tor_contract_id = ?;";
            $stmt = $db->QueryParam($sql, array($bgTypeId, $d_update, $_SESSION['user_id'], $_SESSION['dc_cost_id'], $torProId,
                $bgTypeId, $d_update, $_SESSION['user_id'], $_SESSION['dc_cost_id'], $contractProId));
        } else {
            $stmt = false;
            $sql = "UP_SUB_BUDGET_TYPE: missing parameter";
        }
        break;
    case "REQUEST_EXT_CONTRACT":
        $data['sp_tor_id'] = $db->GetDataBySQL("SELECT sp_tor_id FROM dbo.sp_tor_contract where sp_tor_contract_id=?", array($data["sp_tor_contract_id"]));
        $sp_tor_id = $data['sp_tor_id'];
//        print_r($data); exit();
        $re_id      = $sp_tor_id;     
        $arrParam[] = 1;  
        $arrParam[] = $data["dc_user_update_id"];
        $arrParam[] = $data["dc_user_update_cost_id"];
        $arrParam[] = $data["d_update"];
        $arrParam[] = $re_id;
        

        $sql = "UPDATE dbo.sp_tor SET  i_is_request =?"
                . " , dc_user_update_id = ?
                    , dc_user_update_cost_id = ?
                    , d_update = ?
                "
                . " WHERE tor_id = ?"; 
        $stmt = $db->QueryParam($sql, $arrParam);
        break;
    case "NEW_EXT_CONTRACT":
      $data['sp_tor_id'] = $db->GetDataBySQL("SELECT sp_tor_id FROM dbo.sp_tor_contract where sp_tor_contract_id=?", array($data["sp_tor_contract_id"]));
      $sp_tor_id = $data['sp_tor_id'];
    $fld1 ="
    DECLARE @new_tor_id AS bigint; 
    INSERT INTO sp_tor (/*[tor_id]
      ,*/[tor_type_id]
      ,[c_code]
      ,[c_name]
      ,[bg_budget_dtl_project_id]
      ,[c_budget_dtl_project]
      ,[dc_cnt_id]
      ,[sp_emp_id]
      ,[sp_emp_id2]
      ,[sp_emp_id3]
      ,[po_creditor_id]
      ,[i_purchase]
      ,[i_product_type]
      ,[i_type_contract]
      ,[i_hire_type]
      ,[i_is_notor]
      ,[i_is_inv]
      ,[i_type_fix_rate]
      ,[i_delivery_date]
      ,[dc_cost_id]
      ,[txtsub_cost]
      ,[index_receive]
      ,[dc_department_id]
      ,[i_receive]
      ,[d_tor_date]
      ,[d_tor_status_date]
      ,[d_tor_date_alert]
      ,[d_tor_date_pa]
      ,[i_alarm_balance]
      ,[i_step]
      ,[tor_status_id]
      ,[tor_status_back_id]
      ,[i_forword]
      ,[i_backword]
      ,[i_is_more]
      ,[i_parent]
      ,[i_is_rename]
      ,[i_is_parent]
      ,[i_yyyy]
      ,[c_department]
      ,[d_doc_ref]
      ,[f_period_amt]
      ,[f_total_amt]
      ,[dc_expense_budget_type_id]
      ,[f_type_amt]
      ,[i_pr_type1]
      ,[bg_reserve_money1_id]
      ,[dc_expense_budget_type2_id]
      ,[f_type2_amt]
      ,[i_pr_type2]
      ,[bg_reserve_money2_id]
      ,[dc_expense_budget_type3_id]
      ,[f_type3_amt]
      ,[i_pr_type3]
      ,[bg_reserve_money3_id]
      ,[dc_expense_budget_type4_id]
      ,[f_type4_amt]
      ,[i_pr_type4]
      ,[bg_reserve_money4_id]
      ,[dc_expense_budget_type5_id]
      ,[f_type5_amt]
      ,[i_pr_type5]
      ,[bg_reserve_money5_id]
      ,[po_expense_id]
      ,[start_date]
      ,[end_date]
      ,[c_comment]
      ,[c_remake]
      ,[i_is_pause]
      ,[tag]
      ,[i_is_complete]
      ,[i_is_register]
      ,[i_enabled]
      ,[i_problem]
      ,[c_problem]
      ,[dc_user_create_id]
      ,[dc_user_create_cost_id]
      ,[dc_user_create_department_id]
      ,[d_create]
      ,[dc_user_update_id]
      ,[dc_user_update_cost_id]
      ,[dc_user_update_department_id]
      ,[d_update]
      ,[f_peroid_amt]
      ,[i_edit]
      ,[dc_cost2_id]
      ,[c_pdf]
      ,[d_doc_date]
      ,[upload]
      ,[i_is_upload]
      ,[i_menu_edit]
      ,[i_type_bg]
      ,[sp_type_id]
      ,[i_is_request])
    SELECT /*[tor_id]
      ,*/[tor_type_id]
      ,[c_code]
      ,[c_name]
      ,[bg_budget_dtl_project_id]
      ,[c_budget_dtl_project]
      ,[dc_cnt_id]
      ,[sp_emp_id]
      ,[sp_emp_id2]
      ,[sp_emp_id3]
      ,[po_creditor_id]
      ,[i_purchase]
      ,[i_product_type]
      ,[i_type_contract]
      ,[i_hire_type]
      ,[i_is_notor]
      ,[i_is_inv]
      ,[i_type_fix_rate]
      ,[i_delivery_date]
      ,[dc_cost_id]
      ,[txtsub_cost]
      ,[index_receive]
      ,[dc_department_id]
      ,[i_receive]
      ,[d_tor_date]
      ,[d_tor_status_date]
      ,[d_tor_date_alert]
      ,[d_tor_date_pa]
      ,[i_alarm_balance]
      ,[i_step]
      ,[tor_status_id]
      ,[tor_status_back_id]
      ,[i_forword]
      ,[i_backword]
      ,[i_is_more]
      ,[i_parent]
      ,[i_is_rename]
      ,[i_is_parent]
      ,[i_yyyy]
      ,[c_department]
      ,[d_doc_ref]
      ,[f_period_amt]
      ,[f_total_amt]
      ,null as [dc_expense_budget_type_id]
      ,null as [f_type_amt]
      ,null as [i_pr_type1]
      ,null as [bg_reserve_money1_id]
      ,null as [dc_expense_budget_type2_id]
      ,null as [f_type2_amt]
      ,null as [i_pr_type2]
      ,null as [bg_reserve_money2_id]
      ,null as [dc_expense_budget_type3_id]
      ,null as [f_type3_amt]
      ,null as [i_pr_type3]
      ,null as [bg_reserve_money3_id]
      ,[dc_expense_budget_type4_id]
      ,[f_type4_amt]
      ,[i_pr_type4]
      ,[bg_reserve_money4_id]
      ,[dc_expense_budget_type5_id]
      ,[f_type5_amt]
      ,[i_pr_type5]
      ,[bg_reserve_money5_id]
      ,[po_expense_id]
      ,[start_date]
      ,[end_date]
      ,[c_comment]
      ,[c_remake]
      ,[i_is_pause]
      ,[tag]
      ,[i_is_complete]
      ,[i_is_register]
      ,[i_enabled]
      ,[i_problem]
      ,[c_problem]
      ,[dc_user_create_id]
      ,[dc_user_create_cost_id]
      ,[dc_user_create_department_id]
      ,[d_create]
      ,[dc_user_update_id]
      ,[dc_user_update_cost_id]
      ,[dc_user_update_department_id]
      ,[d_update]
      ,[f_peroid_amt]
      ,[i_edit]
      ,[dc_cost2_id]
      ,[c_pdf]
      ,[d_doc_date]
      ,[upload]
      ,[i_is_upload]
      ,[i_menu_edit]
      , 8 as [i_type_bg]
      ,[sp_type_id]
      ,[i_is_request] FROM sp_tor where tor_id = ?; 
 
    select @new_tor_id = @@IDENTITY;
    
    INSERT INTO sp_tor_dtl (/*[sp_tor_dtl_id]
      ,*/[sp_tor_id]
      ,[c_name]
      ,[i_qty]
      ,[i_used]
      ,[i_balance]
      ,[dc_unit_type_id]
      ,[c_unit]
      ,[bg_reserve_money_id]
      ,[i_pr_type1]
      ,[dc_bg_budget_type_id]
      ,[i_product_type]
      ,[i_is_inv]
      ,[po_expense_id]
      ,[dc_creditor_id]
      ,[i_hire_type]
      ,[f_disc_price]
      ,[f_unit_price]
      ,[f_total_price]
      ,[f_net_disc_price]
      ,[f_net_unit_price]
      ,[f_net_total_price]
      ,[dc_user_create_id]
      ,[dc_user_create_cost_id]
      ,[dc_user_create_department_id]
      ,[d_create]
      ,[dc_user_update_id]
      ,[dc_user_update_cost_id]
      ,[dc_user_update_department_id]
      ,[d_update]
      ,[f_peroid_amt]
      ,[inv_mode_id]
      ,[am_mode_id]
      ,[sp_bg_mode_id])
    SELECT	/*[sp_tor_dtl_id]
      ,*/@new_tor_id as [sp_tor_id]
      ,[c_name]
      ,[i_qty]
      ,[i_used]
      ,[i_balance]
      ,[dc_unit_type_id]
      ,[c_unit]
      ,null as [bg_reserve_money_id]
      ,null as [i_pr_type1]
      ,null as [dc_bg_budget_type_id]
      ,[i_product_type]
      ,[i_is_inv]
      ,[po_expense_id]
      ,[dc_creditor_id]
      ,[i_hire_type]
      ,[f_disc_price]
      ,[f_unit_price]
      ,[f_total_price]
      ,[f_net_disc_price]
      ,[f_net_unit_price]
      ,[f_net_total_price]
      ,[dc_user_create_id]
      ,[dc_user_create_cost_id]
      ,[dc_user_create_department_id]
      ,[d_create]
      ,[dc_user_update_id]
      ,[dc_user_update_cost_id]
      ,[dc_user_update_department_id]
      ,[d_update]
      ,[f_peroid_amt]
      ,[inv_mode_id]
      ,[am_mode_id]
      ,[sp_bg_mode_id] FROM sp_tor_dtl where sp_tor_id =?;
      
    INSERT INTO sp_tor_contract (/*[sp_tor_contract_id]
      ,*/[parent_id]
      ,[sp_tor_id]
      ,[dc_creditor_id]
      ,[c_code]
      ,[c_name]
      ,[c_doc_ref]
      ,[c_po_no]
      ,[d_doc_date]
      ,[d_po_date]
      ,[d_due_date]
      ,[i_notor]
      ,[i_notification]
      ,[f_total_amt]
      ,[i_is_complete]
      ,[i_status]
      ,[c_discription]
      ,[i_contract_status]
      ,[i_parent]
      ,[i_is_monthly]
      ,[i_is_po]
      ,[i_is_signin]
      ,[i_is_edit]
      ,[d_signin_date]
      ,[i_is_warranty]
      ,[i_is_close]
      ,[close_detail]
      ,[i_is_return]
      ,[d_return_warranty]
      ,[c_return_warranty]
      ,[c_return_comment]
      ,[i_delivery]
      ,[i_is_warranty_book]
      ,[i_type_fine]
      ,[book_no]
      ,[book_seq]
      ,[d_book_date]
      ,[i_is_percen]
      ,[f_percen]
      ,[f_warranty_amt]
      ,[c_remark]
      ,[book_warranty_no]
      ,[d_book_warranty_date]
      ,[dc_bank_id]
      ,[f_fine]
      ,[f_book_warranty_amt]
      ,[d_book_warranty_end]
      ,[c_remark1]
      ,[i_enabled]
      ,[dc_cost_id]
      ,[sp_emp_id]
      ,[d_emp_dt]
      ,[dc_user_create_id]
      ,[dc_user_create_cost_id]
      ,[dc_user_create_department_id]
      ,[d_create]
      ,[dc_user_update_id]
      ,[dc_user_update_cost_id]
      ,[dc_user_update_department_id]
      ,[d_update]
      ,[dc_user_update_cost_id1]
      ,[dc_user_update_department_id1]
      ,[d_update1]
      ,[i_step]
      ,[i_is_period]
      ,[d_cashiercheque_data]
      ,[cashiercheque_on]
      ,[cashiercheque_seq]
      ,[f_warranty_cashiercheque]
      ,[c_remark_cashiercheque]
      ,[dc_expense_budget_type_id]
      ,[f_type_amt]
      ,[i_pr_type1]
      ,[bg_reserve_money1_id]
      ,[dc_expense_budget_type2_id]
      ,[f_type2_amt]
      ,[i_pr_type2]
      ,[bg_reserve_money2_id]
      ,[bg_reserve_i_last1]
      ,[bg_reserve_i_last2]
      ,[i_booking_bg]
      ,[i_yyyy_overlap]
      ,[c_overlap]
      ,[i_overlap]
      ,[bg_reserve_overlap_id]
      ,[sp_type_id]) 
    SELECT /*[sp_tor_contract_id]
      ,*/? as [parent_id]
      ,@new_tor_id as [sp_tor_id]
      ,[dc_creditor_id]
      ,[c_code]
      ,[c_name]
      ,[c_doc_ref]
      ,[c_po_no]
      ,[d_doc_date]
      ,[d_po_date]
      ,[d_due_date]
      ,[i_notor]
      ,[i_notification]
      ,[f_total_amt]
      ,[i_is_complete]
      ,[i_status]
      ,[c_discription]
      ,[i_contract_status]
      ,[i_parent]
      ,[i_is_monthly]
      ,[i_is_po]
      ,[i_is_signin]
      ,[i_is_edit]
      ,[d_signin_date]
      ,[i_is_warranty]
      ,[i_is_close]
      ,[close_detail]
      ,[i_is_return]
      ,[d_return_warranty]
      ,[c_return_warranty]
      ,[c_return_comment]
      ,[i_delivery]
      ,[i_is_warranty_book]
      ,[i_type_fine]
      ,[book_no]
      ,[book_seq]
      ,[d_book_date]
      ,[i_is_percen]
      ,[f_percen]
      ,[f_warranty_amt]
      ,[c_remark]
      ,[book_warranty_no]
      ,[d_book_warranty_date]
      ,[dc_bank_id]
      ,[f_fine]
      ,[f_book_warranty_amt]
      ,[d_book_warranty_end]
      ,[c_remark1]
      ,[i_enabled]
      ,[dc_cost_id]
      ,[sp_emp_id]
      ,[d_emp_dt]
      ,[dc_user_create_id]
      ,[dc_user_create_cost_id]
      ,[dc_user_create_department_id]
      ,[d_create]
      ,[dc_user_update_id]
      ,[dc_user_update_cost_id]
      ,[dc_user_update_department_id]
      ,[d_update]
      ,[dc_user_update_cost_id1]
      ,[dc_user_update_department_id1]
      ,[d_update1]
      ,[i_step]
      ,[i_is_period]
      ,[d_cashiercheque_data]
      ,[cashiercheque_on]
      ,[cashiercheque_seq]
      ,[f_warranty_cashiercheque]
      ,[c_remark_cashiercheque]
      ,[dc_expense_budget_type_id]
      ,null as [f_type_amt]
      ,null as [i_pr_type1]
      ,null as [bg_reserve_money1_id]
      ,null as [dc_expense_budget_type2_id]
      ,null as [f_type2_amt]
      ,null as [i_pr_type2]
      ,null as [bg_reserve_money2_id]
      ,null as [bg_reserve_i_last1]
      ,null as [bg_reserve_i_last2]
      ,null as [i_booking_bg]
      ,null as [i_yyyy_overlap]
      ,null as [c_overlap]
      ,null as [i_overlap]
      ,null as [bg_reserve_overlap_id]
      ,[sp_type_id] FROM sp_tor_contract where sp_tor_contract_id = ?";
         
    
        if($data['sp_tor_id']){
            // copy tor_id as null
            $stmt = $db->QueryParam($fld1, array($data['sp_tor_id'], $data['sp_tor_id'], $data['sp_tor_contract_id'] , $data['sp_tor_contract_id']));
    
            
        }
    
        break;
    
    case "UP_SP_TOR_HDR_PERIOD":
         print_r($data); exit();
         
        $root = "data";
        $data = array();
        $msg = "";
        // ============== //
        $addField = null;
        $addValue = null;
        unset($data);
        unset($arrValue);
     
        $data["sp_tor_contract_id"] = $_REQUEST['sp_tor_contract_id'];
        $data["dc_expense_budget_type_id"] = $_REQUEST['dc_expense_budget_type_id'] ?? null;
        $data["i_period"] = $_REQUEST['i_period'];
        $data["i_pr_type1"] = $_REQUEST['i_pr_type1'] ?? null;
        $data["i_is_last"] = $_REQUEST['i_is_last'] ?? null; 
        $data['d_doc_date'] = !empty($_REQUEST['d_doc_date']) ? $date->bc_to_ad($_REQUEST['d_doc_date']) : null; 
        $data["i_day"] = $_REQUEST['i_day'];
        $data["i_alert"] = $_REQUEST['i_alert']; 
        $data['d_period_date'] = !empty($_REQUEST['d_period_date']) ? $date->bc_to_ad($_REQUEST['d_period_date']) : null;
        $data["f_total_amt"] = str_replace(",", "", $_REQUEST["f_total_amt"]); 
        $data["c_discription"] = $_REQUEST["c_discription"];

        print_r($data); exit();
        break;
    
    case "DEL": 
      $root = "data";
      $data = array();
      $msg = "";
      // ============== //
      $addField = null;
      $addValue = null;
      unset($data);
      unset($arrValue);
        $data["sp_tor_id"] = $_REQUEST['sp_tor_pro_id'];
        $data["sp_tor_contract_id"] = $_REQUEST['sp_tor_contract_pro_id'];

        $sql = "  UPDATE  dbo.sp_tor  SET i_enabled = 2  where tor_id = ?   ; 
                  UPDATE  dbo.sp_tor_contract  SET i_enabled = 2  where sp_tor_contract_id = ?   ; 
        ";
        $stmt = $db->QueryParam($sql, array($data["sp_tor_id"], $data["sp_tor_contract_id"])); 
        
        break;
    
    case "EDIT":
      $root = "data";
      $data = array();
      $msg = "";
      // ============== //
      $addField = null;
      $addValue = null;
      unset($data);
      unset($arrValue);
        // ตัวรอง        
        $data["sp_tor_contract_id"]             =              $_REQUEST['sp_tor_contract_pro_id'];
        $sp_tor_pro_id                          =              sqlIdSafe($_REQUEST['sp_tor_pro_id']);
        $i_yyyy_overlap                         =              $_REQUEST['i_yyyy_overlap']; // ปีที่ใช้งบประมาณ
        $i_yyyy                                 =              sqlIdSafe($_REQUEST['i_yyyy']); // ปีที่ใช้งบประมาณ
        $po_expense_id                          =              sqlIdSafe($_REQUEST['po_expense_id']);
        $dc_expense_budget_type_id              =              sqlIdSafe($_REQUEST['dc_expense_budget_type_id']);
        $d_doc_date                             =              !empty($_REQUEST['d_doc_date']) ? $date->bc_to_ad($_REQUEST['d_doc_date']) : null; 
        $d_due_date                             =              !empty($_REQUEST['d_due_date']) ? $date->bc_to_ad($_REQUEST['d_due_date']) : null; 
        $f_total_amt                            =              str_replace(",", "", $_REQUEST["f_total_amt"]);
        $i_pr_type1                             =              $_REQUEST['i_pr_type1'];
        $i_booking_bg                           =              $_REQUEST['i_booking_bg'];  
        $po_expense_id                          =              sqlIdSafe($_REQUEST['po_expense_id']);
        $d_update = date("Y-m-d H:i:s");
        $dc_user_update_id                      =              $_SESSION['user_id'];
        $dc_user_update_cost_id                 =              $_SESSION['dc_cost_id'];
//   ตัวหลัก
          $sp_tor_id                              =              sqlIdSafe($_REQUEST['sp_tor_id']);
  
        $sql = " SET NOCOUNT ON  
                update sp_tor 
                  set     
                          i_yyyy =  " . sqlInt($i_yyyy) . " 
                          ,po_expense_id = " . sqlInt($po_expense_id) . "
                          ,dc_expense_budget_type_id = " . sqlInt($dc_expense_budget_type_id) . "
                          , f_total_amt  = '" . sqlStr($f_total_amt) . "'
                          , i_pr_type1 = " . sqlInt($i_pr_type1) . "
                          , d_update =  '" . sqlStr($d_update) . "' 
                          , dc_user_update_id = {$dc_user_update_id}
                          , dc_user_update_cost_id = {$dc_user_update_cost_id}
                          where tor_id  =   " . sqlInt($sp_tor_pro_id) . "  ;
                  SET NOCOUNT ON 
                  update sp_tor_contract 
                  set     
                          i_yyyy_overlap =   " . sqlInt($i_yyyy_overlap) . "   
                          , i_booking_bg = " . sqlInt($i_booking_bg) . "
                          , dc_expense_budget_type_id = " . sqlInt($dc_expense_budget_type_id) . "
                          , d_doc_date =  '" . sqlStr($d_doc_date) . "'
                          , d_due_date =  '" . sqlStr($d_due_date) . "'
                          , f_total_amt  = '" . sqlStr($f_total_amt) . "'
                          , i_pr_type1 = " . sqlInt($i_pr_type1) . "
                          , d_update =  '" . sqlStr($d_update) . "'
                          , dc_user_update_id = {$dc_user_update_id}
                          , dc_user_update_cost_id = {$dc_user_update_cost_id}
                          where sp_tor_contract_id = ? ;  
                          ";  
                          
                          $stmt = $db->QueryParam($sql, array($data["sp_tor_contract_id"])); 
        break;
        case "ADD": 
          // Lock/read the real parent so a new child inherits its value at INSERT time.
          $parentEligibility=prNoneFixEligibilitySql('t');
          $parentStmt=$db->QueryParam("SELECT t.tor_id,
              CASE WHEN {$parentEligibility} AND t.i_none_fix=1 THEN 1 ELSE 0 END AS inherited_none_fix
              FROM dbo.sp_tor t WITH (UPDLOCK,HOLDLOCK)
              INNER JOIN dbo.sp_tor_contract c ON c.sp_tor_id=t.tor_id
              WHERE c.sp_tor_contract_id=? AND c.i_enabled=1 AND t.i_enabled=1 AND t.tor_id=?",
              array(intval($data['sp_tor_contract_id'] ?? 0),intval($data['sp_tor_id'] ?? 0)));
          $parent=$parentStmt?$db->Fetch($parentStmt):false;
          if (!$parent) {
              $db->RollBackTran();
              echo json_encode(array('success'=>false,'msg'=>'ไม่พบ PR แม่ที่ตรงกับสัญญาหลัก'),JSON_UNESCAPED_UNICODE);exit;
          }
          $inheritedNoneFix=intval($parent['inherited_none_fix']);
          $data['d_doc_date'] = $date->bc_to_ad($data['d_doc_date']);
          $data['d_due_date'] = $date->bc_to_ad($data['d_due_date']);
          $data['f_total_amt'] = str_replace(",", "", $_REQUEST["f_total_amt"]);
          $data['c_yyyy'] = $data['i_yyyy_overlap'] + 543;
          $i_overlap = 0 ; 
          $i_type_bg = 1 ; 
          if ($data['i_booking_bg'] == 2) {
            $i_overlap = 0;
            $i_type_bg = 4 ; 
          }
      
          $sp_torSQL = "INSERT INTO sp_tor (tor_type_id
   ,	c_code
   ,	c_name
   ,	bg_budget_dtl_project_id
   ,	c_budget_dtl_project
   ,	dc_cnt_id
   ,	sp_emp_id
   ,	sp_emp_id2
   ,	sp_emp_id3
   ,	po_creditor_id
   ,	i_purchase
   ,	i_product_type
   ,	i_type_contract
   ,	i_hire_type
   ,	i_is_notor
   ,	i_is_inv
   ,	i_type_fix_rate
   ,	i_delivery_date
   ,	dc_cost_id
   ,	txtsub_cost
   ,	index_receive
   ,	dc_department_id
   ,	i_receive
   ,	d_tor_date
   ,	d_tor_status_date
   ,	d_tor_date_alert
   ,	d_tor_date_pa
   ,	i_alarm_balance
   ,	i_step
   ,	tor_status_id
   ,	tor_status_back_id
   ,	i_forword
   ,	i_backword
   ,	i_is_more
   ,	i_parent
   ,	i_is_rename
   ,	i_is_parent
   ,	i_yyyy
   ,	c_department
   ,	d_doc_ref
   ,	f_period_amt
   ,	f_total_amt
   ,	dc_expense_budget_type_id
   ,	f_type_amt
   ,	i_pr_type1
   ,	bg_reserve_money1_id
   ,	dc_expense_budget_type2_id
   ,	f_type2_amt
   ,	i_pr_type2
   ,	bg_reserve_money2_id
   ,	dc_expense_budget_type3_id
   ,	f_type3_amt
   ,	i_pr_type3
   ,	bg_reserve_money3_id
   ,	dc_expense_budget_type4_id
   ,	f_type4_amt
   ,	i_pr_type4
   ,	bg_reserve_money4_id
   ,	dc_expense_budget_type5_id
   ,	f_type5_amt
   ,	i_pr_type5
   ,	bg_reserve_money5_id
   ,	po_expense_id
   ,	start_date
   ,	end_date
   ,	c_comment
   ,	c_remake
   ,	i_is_pause
   ,	tag
   ,	i_is_complete
   ,	i_is_register
   ,	i_enabled
   ,	i_problem
   ,	c_problem
   ,	dc_user_create_id
   ,	dc_user_create_cost_id
   ,	dc_user_create_department_id
   ,	d_create
   ,	dc_user_update_id
   ,	dc_user_update_cost_id
   ,	dc_user_update_department_id
   ,	d_update
   ,	f_peroid_amt
   ,	i_edit
   ,	dc_cost2_id
   ,	c_pdf
   ,	d_doc_date
   ,	upload
   ,	i_is_upload
   ,	i_menu_edit
   ,	i_type_bg
   ,	sp_type_id
   ,	i_is_request
   ,  i_working_type
   ,  i_none_fix

  ) SELECT tor_type_id
          ,c_code+'/" . sqlStr($data['c_yyyy'] ?? null) . "' as c_code
          ,c_name
          ,bg_budget_dtl_project_id
          ,c_budget_dtl_project
          ,dc_cnt_id
          ,sp_emp_id
          ,sp_emp_id2
          ,sp_emp_id3
          ,po_creditor_id
          ,i_purchase
          ,i_product_type
          ,i_type_contract
          ,i_hire_type
          ,i_is_notor
          ,i_is_inv
          ,i_type_fix_rate
          ,i_delivery_date
          ,dc_cost_id
          ,txtsub_cost
          ,index_receive
          ,dc_department_id
          ,i_receive
          ,d_tor_date
          ,d_tor_status_date
          ,d_tor_date_alert
          ,d_tor_date_pa
          ,i_alarm_balance
          ,i_step
          ,tor_status_id
          ,tor_status_back_id
          ,i_forword
          ,i_backword
          ,i_is_more
          ,tor_id as i_parent
          ,i_is_rename
          ,0 as i_is_parent
          ,{$data['i_yyyy']} as i_yyyy
          ,c_department
          ,d_doc_ref
          ,f_period_amt
          ,{$data['f_total_amt']} as f_total_amt
          ,{$data['dc_expense_budget_type_id']} as dc_expense_budget_type_id
          ,{$data['f_total_amt']} as f_type_amt
          ,{$data['i_pr_type1']} as i_pr_type1
          ,bg_reserve_money1_id
          ,dc_expense_budget_type2_id
          ,f_type2_amt
          ,i_pr_type2
          ,bg_reserve_money2_id
          ,dc_expense_budget_type3_id
          ,f_type3_amt
          ,i_pr_type3
          ,bg_reserve_money3_id
          ,dc_expense_budget_type4_id
          ,f_type4_amt
          ,i_pr_type4
          ,bg_reserve_money4_id
          ,dc_expense_budget_type5_id
          ,f_type5_amt
          ,i_pr_type5
          ,bg_reserve_money5_id
          , {$_REQUEST['po_expense_id']} as  po_expense_id
          ,start_date
          ,end_date
          ,c_comment
          ,c_remake
          ,i_is_pause
          ,tag
          ,i_is_complete
          ,i_is_register
          ,i_enabled
          ,i_problem
          ,c_problem
          ,{$data['dc_user_update_id']} as dc_user_create_id
          ,{$data['dc_user_update_cost_id']} as dc_user_create_cost_id
          ,dc_user_create_department_id
          ,d_create
          ,dc_user_update_id
          ,dc_user_update_cost_id
          ,dc_user_update_department_id
          ,d_update
          ,f_peroid_amt
          ,i_edit
          ,dc_cost2_id
          ,c_pdf
          ,d_doc_date
          ,upload
          ,i_is_upload
          ,i_menu_edit
          ,{$i_type_bg} as i_type_bg 
          ,sp_type_id
          ,i_is_request 
          ,{$data['i_working_type_ID']}
          ,{$inheritedNoneFix} AS i_none_fix
          FROM #temp; ";
  
          $sql = "SET NOCOUNT ON
                       SELECT * into #temp from dbo.sp_tor where tor_id =?"
                  . " {$sp_torSQL} "
                  . " SELECT @@IDENTITY as ret_id;"
                  . " DROP TABLE #temp;";
                  
                //  echo $sql; exit();
  
          $stmt = $db->QueryParam($sql, array($data["sp_tor_id"]));
          $dd_hdr = $db->Fetch($stmt);
          $ret_id = $dd_hdr["ret_id"];
          if ($ret_id) {
              $sp_torSQL = "INSERT INTO sp_tor_contract  
              (parent_id
  , sp_tor_id
  , dc_creditor_id
  , c_code
  , c_name
  , c_doc_ref
  , c_po_no
  , d_doc_date
  , d_po_date
  , d_due_date
  , i_notor
  , i_notification
  , f_total_amt
  , i_is_complete
  , i_status
  , c_discription
  , i_contract_status
  , i_parent
  , i_is_monthly
  , i_is_po
  , i_is_signin
  , i_is_edit
  , d_signin_date
  , i_is_warranty
  , i_is_close
  , close_detail
  , i_is_return
  , d_return_warranty
  , c_return_warranty
  , c_return_comment
  , i_delivery
  , i_is_warranty_book
  , i_type_fine
  , book_no
  , book_seq
  , d_book_date
  , i_is_percen
  , f_percen
  , f_warranty_amt
  , c_remark
  , book_warranty_no
  , d_book_warranty_date
  , dc_bank_id
  , f_fine
  , f_book_warranty_amt
  , d_book_warranty_end
  , c_remark1
  , i_enabled
  , dc_cost_id
  , sp_emp_id
  , d_emp_dt
  , dc_user_create_id
  , dc_user_create_cost_id
  , dc_user_create_department_id
  , d_create
  , dc_user_update_id
  , dc_user_update_cost_id
  , dc_user_update_department_id
  , d_update
  , dc_user_update_cost_id1
  , dc_user_update_department_id1
  , d_update1
  , i_step
  , i_is_period
  , d_cashiercheque_data
  , cashiercheque_on
  , cashiercheque_seq
  , f_warranty_cashiercheque
  , c_remark_cashiercheque
  , dc_expense_budget_type_id
  , f_type_amt
  , i_pr_type1
  , bg_reserve_money1_id
  , dc_expense_budget_type2_id
  , f_type2_amt
  , i_pr_type2
  , bg_reserve_money2_id
  , bg_reserve_i_last1
  , bg_reserve_i_last2
  , i_booking_bg
  , i_yyyy_overlap
  , c_overlap
  , i_overlap
  , bg_reserve_overlap_id
  , sp_type_id
  , dc_expense_budget_type3_id
  , f_type3_amt
  , i_pr_type3
  , bg_reserve_money3_id
  , bg_reserve_i_last3
  , i_is_join_venture
  , bg_budget_dtl_overlap_id
  , i_type_guarantee
  , d_start_date) 
                                  SELECT sp_tor_contract_id as parent_id
          ,{$ret_id} as sp_tor_id
          ,dc_creditor_id
          ,c_code+'/" . sqlStr($data['c_yyyy'] ?? null) . "' as c_code
          ,c_name
          ,c_doc_ref
          ,c_po_no
          ,CONVERT(VARCHAR, '" . sqlStr($data['d_doc_date'] ?? null) . "', 120) AS d_doc_date
          ,d_po_date
          ,CONVERT(VARCHAR, '" . sqlStr($data['d_due_date'] ?? null) . "', 120) AS d_due_date
          ,i_notor
          ,i_notification
          ," . sqlNum($data['f_total_amt'] ?? null) . " as f_total_amt
          ,i_is_complete
          ,i_status
          ,'" . sqlStr($data['c_discription'] ?? null) . "' as c_discription
          ,i_contract_status
          ,i_parent
          ,i_is_monthly
          ,i_is_po
          ,i_is_signin
          ,i_is_edit
          ,d_signin_date
          ,i_is_warranty
          ,i_is_close
          ,close_detail
          ,i_is_return
          ,d_return_warranty
          ,c_return_warranty
          ,c_return_comment
          ,i_delivery
          ,i_is_warranty_book
          ,i_type_fine
          ,book_no
          ,book_seq
          ,d_book_date
          ,i_is_percen
          ,f_percen
          ,f_warranty_amt
          ,c_remark
          ,book_warranty_no
          ,d_book_warranty_date
          ,dc_bank_id
          ,f_fine
          ,f_book_warranty_amt
          ,d_book_warranty_end
          ,c_remark1
          ,i_enabled
          ,dc_cost_id
          ,sp_emp_id
          ,d_emp_dt 
                                  ,{$data['dc_user_update_id']} as dc_user_create_id
          ,{$data['dc_user_update_cost_id']} as dc_user_create_cost_id
          ,dc_user_create_department_id
          ,d_create
          ,dc_user_update_id
          ,dc_user_update_cost_id
          ,dc_user_update_department_id
          ,d_update
          ,dc_user_update_cost_id1
          ,dc_user_update_department_id1
          ,d_update1
          ,i_step
          ,i_is_period
          ,d_cashiercheque_data
          ,cashiercheque_on
          ,cashiercheque_seq
          ,f_warranty_cashiercheque
          ,c_remark_cashiercheque
          ,{$data['dc_expense_budget_type_id']} as dc_expense_budget_type_id
          ,{$data['f_total_amt']} as f_type_amt
          ,{$data['i_pr_type1']} as i_pr_type1
          ,bg_reserve_money1_id
          ,dc_expense_budget_type2_id
          ,f_type2_amt
          ,i_pr_type2
          ,bg_reserve_money2_id
          ,bg_reserve_i_last1
          ,bg_reserve_i_last2 
          ,{$data['i_booking_bg']} as i_booking_bg
          ,{$data['i_yyyy_overlap']} as i_yyyy_overlap 
          , c_overlap  
          , {$i_overlap}
          , bg_reserve_overlap_id
          , sp_type_id
          ,dc_expense_budget_type3_id
          ,f_type3_amt
          ,i_pr_type3
          ,bg_reserve_money3_id
          ,bg_reserve_i_last3
          ,i_is_join_venture
          ,bg_budget_dtl_overlap_id
          ,i_type_guarantee
          ,d_start_date
          from #temp2;"; 
              $sql = "SET NOCOUNT ON
                          SELECT * into #temp2 from dbo.sp_tor_contract where sp_tor_contract_id =?"
                      . " {$sp_torSQL} "
                      . " SELECT @@IDENTITY as ret_id2;"
                      . " DROP TABLE #temp2;";  
                      $stmt2 = $db->QueryParam($sql, array($data["sp_tor_contract_id"]));
              $dd_hdr = $db->Fetch($stmt2);
              $ret_id2 = $dd_hdr["ret_id2"];
          }
}

if ($stmt && $stmt2 && $stmt3 && $projectOverlap) {
    $overlapContractId = $mode === 'EDIT' ? intval($_REQUEST['sp_tor_contract_pro_id']) : intval($ret_id2);
    $stmt3 = $db->QueryParam('UPDATE dbo.sp_tor_contract SET c_overlap=?,bg_budget_dtl_overlap_id=?,c_overlap2=?,i_yyyy_overlap2=? WHERE sp_tor_contract_id=?',
        array($projectOverlap['c_code_ref'], $projectOverlap['id'], $projectOverlap2['c_code_ref'] ?? null, $projectOverlap2['i_year'] ?? null, $overlapContractId));
}
if ($stmt && $stmt2 && $stmt3 && in_array($mode,array('ADD','EDIT'),true)) {
    // Read the mother from the contract relationship; never trust a posted checkbox.
    $rootContractId=intval($_REQUEST['sp_tor_contract_id'] ?? 0);
    if ($mode==='EDIT') {
        $rootContractId=intval($db->GetDataBySQL("SELECT parent_id FROM dbo.sp_tor_contract WHERE sp_tor_contract_id=?",array(intval($_REQUEST['sp_tor_contract_pro_id'] ?? 0))));
    }
    $parentPrId=intval($db->GetDataBySQL("SELECT sp_tor_id FROM dbo.sp_tor_contract WHERE sp_tor_contract_id=? AND i_enabled=1",array($rootContractId)));
    $stmt3=$parentPrId>0?prSyncNoneFixChildren($db,$parentPrId):false;
}
if ($stmt && $stmt2 && $stmt3) {
    $db->CommitTran();
    $re = array("reval" => 0, "success" => "Success", "msg" => "บันทึกเรียบร้อยแล้ว", "sp_tor_id" => intVal($ret_id), "sp_tor_contract_id" => intVal($ret_id2));
} else {
    $db->RollBackTran();
    $re = array("reval" => 1, "success" => "Error", "msg" => "check statement : {$sql}");
}

echo json_encode($re);
exit;

