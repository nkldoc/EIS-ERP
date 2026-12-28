<?php
require_once dirname(__DIR__, 5) . '/app/SqlSafe.php'; // C6 sqlInt/sqlStr/sqlNum

include("../../../conf/config.php");
include("../../../lib/database/DatabaseServer.php");
include("../../../lib/database/apiUtil.php");
include("../../../lib/date/i_date.class.php");
require_once __DIR__ . '/PrNoneFix.php';
$db = new DatabaseServer();
$date = new i_date();
$util = new apiUtil();

// config ปิด session แล้ว สามารถใช้ค่าที่อ่านมาได้
$userId = $_SESSION['user_id'] ?? null;

if (!$userId) {
    http_response_code(401);

    echo json_encode([
        'success' => false,
        'message' => 'Session expired',
    ]);

    exit;
} else {

    $info[1] = $_SESSION['user_id'];
    $info[2] = $_SESSION['dc_cost_id'];
    $info[3] = date('Y-m-d H:i:s'); // วันที่และเวลา ปัจจุบัน
}

// เช็คเซสชันเฉยๆ ก่อนกดจองเงิน (genBooklink ในหน้า "จัดสรรเงินงบประมาณ") - ไม่แตะฐานข้อมูล แค่ให้
// ผ่านจุดเช็คเซสชันด้านบนได้หรือไม่ (ถ้าเซสชันหมดอายุจะตอบ 401 ไปตั้งแต่ก่อนถึงจุดนี้แล้ว) กันกรณี
// จองเงินที่ระบบงบสำเร็จ (ไม่ใช้เซสชันของเรา) แต่บันทึกเลขอ้างอิงกลับมาระบบเราไม่สำเร็จเพราะเซสชันหลุด
if (($_REQUEST['mode'] ?? null) === 'SESSION_PING') {
    echo json_encode(['success' => true]);
    exit;
}
$mode = $_REQUEST["mode"];
$table = "dbo.sp_tor";
$keyName = "tor_id";
$data = $util->mnUser($_REQUEST);
$data["i_delete"] = DELETE_FALSE;
$c_code_gen = "PR";
$re_id = null;
$stmt2 = true;
$stmt3 = true;

$arrParam = array();
$addField = null;
$addValue = null;
$arrValue = array();
$arr_stmt = array();

function upItemsStatus($data, $arr, $db) {

    $i_backword = $data["i_backword"] ?? null;
    $c_comment = $data["c_comment"] ?? null;

    // PR ที่ถูกถอยรายการ (sp_tor_delete.i_type_delete = 3) แสดง "(แก้ไข)" + หมายเหตุไว้จนกว่าจะผ่านรายการ
    // (ปุ่ม "รับทราบและแก้ไขรายการ" ไม่ปิด flag แล้ว) -> ผ่านรายการไปข้างหน้า (UPDATENEXTSTEP / UPSTATUS / UPDATENEXTSTEP_PR) ค่อยปิด
    if ($i_backword == null && !empty($data["id"])) {
        $db->QueryParam(
            "UPDATE sp_tor_delete SET i_enabled = 2, d_update = GETDATE() WHERE sp_tor_id = ? AND i_enabled = 1 AND i_type_delete = 3",
            array($data["id"])
        );
    }

    $arrParam2[] = $data["id"]; //tor_id
    $arrParam2[] = $data["contract_id"] ?? null;
    $arrParam2[] = $arr["sp_status_hdr_id"];

    $arrParam2[] = ($i_backword == null) ? 1 : 0; //forword
    $arrParam2[] = ($i_backword != null) ? 1 : 0; //backword
    $arrParam2[] = $c_comment ?? null;
    $arri_seq = $arr["i_seq"] ?? null;
    $datai_seq = $data["i_seq"] ?? null;
    $arrParam2[] = ($i_backword == null ? ($datai_seq) : $arri_seq); //i_seq รับจาก arr database + 1 ถ้า backword รับจาก request
    $arrParam2[] = $data["d_update"];

    $arrParam2[] = $data["dc_user_update_id"];
    $arrParam2[] = $data["dc_user_update_cost_id"];
    $arrParam2[] = $data["d_update"];

    $d_update = date('Y-m-d');

    $tor_status_id = sqlIdSafe($_REQUEST['tor_status_id'] ?? null);
    $tor_status_id = ($tor_status_id) ? $tor_status_id : 0;
    $date_pa = " and sp_status_hdr_id = {$tor_status_id}";

    $sql = "";
    $sql .= " UPDATE dbo.sp_tor_item set d_sent_date ='{$d_update}' where tor_id =" . sqlInt($data['id'] ?? null) . " $date_pa ;";
    $sql .= " INSERT INTO dbo.sp_tor_item (tor_id , contract_id
                , sp_status_hdr_id
                , i_forword
                , i_backword
                , c_comment
                , i_step
                , d_tor_status_date
                , act_user_id
                , act_cost_id
                , act_date_dt
                , d_tor_before_status_date)
            VALUES ( ?, ?
                    , ?
                    , ?, ?
                    , ?, ?, ?
                    , ?, ?, ?,
                    (SELECT d_tor_status_date FROM sp_tor_item WHERE tor_id = " . sqlInt($data["id"] ?? null) . "
						AND sp_status_hdr_id = (
							SELECT CASE WHEN i_entry = 1 THEN
										(
											CASE
												WHEN (SELECT tor_type_id FROM sp_tor WHERE tor_id = " . sqlInt($data["id"] ?? null) . ") = 4 THEN 19 --e-bidding
												WHEN (SELECT tor_type_id FROM sp_tor WHERE tor_id = " . sqlInt($data["id"] ?? null) . ") = 3 THEN 12 --คัดเลือก
												WHEN (SELECT tor_type_id FROM sp_tor WHERE tor_id = " . sqlInt($data["id"] ?? null) . ") = 1 THEN 23 --เจาะจง
												WHEN (SELECT tor_type_id FROM sp_tor WHERE tor_id = " . sqlInt($data["id"] ?? null) . ") = 2 THEN 31 --e-market
											END
										)
									ELSE i_before
								END
							FROM sp_status_hdr aa
							WHERE aa.sp_status_hdr_id = {$arr["sp_status_hdr_id"]})
						)
            ) ;";
    $arrParam2[] = $data["id"];
    return $db->QueryParam($sql, $arrParam2);
}

//
function upPA($data, $arr, $db) {

    $i_backword = $data["i_backword"] ?? null;

    $arrParam3[] = $data["id"]; //tor_id
    $arrParam3[] = $data["contract_id"] ?? null;

    $arrParam3[] = $arr["sp_status_hdr_id"];

    $arrParam3[] = ($i_backword == null) ? 1 : 0; //forword
    $arrParam3[] = (@$data["i_backword"] != null) ? 1 : 0; //backword
    $arrParam3[] = $data["c_comment"] ?? null;
    $arrParam3[] = ($i_backword == null ? ($arr["i_seq"]) : $data["i_seq"]); //i_seq รับจาก arr database + 1 ถ้า backword รับจาก request
    $arrParam3[] = $data["d_update"];

    $arrParam3[] = $data["dc_user_update_id"];
    $arrParam3[] = $data["dc_user_update_cost_id"];
    $arrParam3[] = $data["d_update"];

    $sql = "INSERT INTO dbo.sp_tor_pa_item (tor_id , contract_id
                --, i_period_month_end , i_peroid_product_end
                , sp_status_hdr_id
                , i_forword , i_backword
                , c_comment , i_step , d_tor_status_date
                , act_user_id , act_cost_id , act_date_dt)
            VALUES ( ?, ?
                    --, ?, ?
                    , ?
                    , ?, ?
                    , ?, ?, ?
                    , ?, ?, ?);";
    $arrParam3[] = $data["id"];
    return $db->QueryParam($sql, $arrParam3);
}

//แจ้งเตือนผ่านไลน์
function lineNotif($msgg) {

    ini_set('display_errors', 1);
    ini_set('display_startup_errors', 1);
    error_reporting(E_ALL);
    date_default_timezone_set("Asia/Bangkok");
    $sToken = "KPXXAppt3dElykpoSxJsZqGs2SF0fgwoQUW5YAXKbDB";
    $sMessage = $msgg;
    $chOne = curl_init();
    curl_setopt($chOne, CURLOPT_URL, "https://notify-api.line.me/api/notify");
    curl_setopt($chOne, CURLOPT_SSL_VERIFYHOST, 0);
    curl_setopt($chOne, CURLOPT_SSL_VERIFYPEER, 0);
    curl_setopt($chOne, CURLOPT_POST, 1);
    curl_setopt($chOne, CURLOPT_POSTFIELDS, "message=" . $sMessage);
    $headers = array('Content-type: application/x-www-form-urlencoded', 'Authorization: Bearer ' . $sToken . '',);
    curl_setopt($chOne, CURLOPT_HTTPHEADER, $headers);
    curl_setopt($chOne, CURLOPT_RETURNTRANSFER, 1);
    $result = curl_exec($chOne);

    //Result error
    if (curl_error($chOne)) {
        return 'error:' . curl_error($chOne);
    } else {
        return $result_ = json_decode($result, true);
        //        echo "status : " . $result_['status'];
        //        echo "message : " . $result_['message'];
    }
    curl_close($chOne);
}

//แจ้งเตือนผ่านไลน์
//
function upAlert($data, $arr, $db) {

    $i_backword = $data["i_backword"] ?? null;

    $arrParam4[] = $data["id"]; //tor_id
    $arrParam4[] = $data["contract_id"] ?? null;

    // $arrParam4[] = $data["i_period_month_end"] ?? null;
    // $arrParam4[] = $data["i_peroid_product_end"] ?? null;

    $arrParam4[] = $arr["sp_status_hdr_id"];

    $arrParam4[] = ($i_backword == null) ? 1 : 0; //forword
    $arrParam4[] = (@$data["i_backword"] != null) ? 1 : 0; //backword
    $arrParam4[] = $data["c_comment"] ?? null;
    $arrParam4[] = ($i_backword == null ? ($arr["i_seq"]) : $data["i_seq"]); //i_seq รับจาก arr database + 1 ถ้า backword รับจาก request
    $arrParam4[] = $data["d_update"];

    $arrParam4[] = $data["dc_user_update_id"];
    $arrParam4[] = $data["dc_user_update_cost_id"];
    $arrParam4[] = $data["d_update"];

    $sql = "INSERT INTO dbo.sp_tor_alert_item (tor_id , contract_id
                --, i_period_month_end , i_peroid_product_end
                , sp_status_hdr_id
                , i_forword , i_backword
                , c_comment , i_step , d_tor_status_date
                , act_user_id , act_cost_id , act_date_dt)
            VALUES ( ?, ?
                    --, ?, ?
                    , ?
                    , ?, ?
                    , ?, ?, ?
                    , ?, ?, ?);";
    $arrParam4[] = $data["id"];
    return $db->QueryParam($sql, $arrParam4);
}

if (empty($_SESSION['user_id'])) {
    echo "Session หมดอายุ";
    exit();
} else {

    $info[1] = $_SESSION['user_id'];
    $info[2] = $_SESSION['dc_cost_id'];
    $info[3] = date('Y-m-d H:i:s'); // วันที่และเวลา ปัจจุบัน
}

//End fn updateStaus
$db->BeginTran();
$d_tor_date = $data['d_tor_date'] ?? null;
$data['d_tor_date'] = !empty($d_tor_date) ? $date->bc_to_ad($data['d_tor_date']) : null;
$f_total_amt = !empty($data["f_total_amt"]) ? str_replace(',', '', $data["f_total_amt"]) : 0; //str_replace(',', '', $data[$value]);
$data['dc_cost_id'] = $data['dc_cost_id'] ?? 38;
$data["c_comment"] = $data["c_comment"] ?? NULL;
require_once __DIR__ . '/periodAmountGuard.php';
try {
    guardPeriodAmount($db, $_REQUEST);
} catch (RuntimeException $error) {
    $db->RollBackTran();
    echo json_encode(array('success' => false, 'reval' => 1, 'msg' => $error->getMessage()), JSON_UNESCAPED_UNICODE);
    exit;
}

switch ($mode) {
    case "GET_PROGRESS_MENU_MAP":
        $menuCode = trim($_REQUEST["menu_code"] ?? "");
        $result = array("success" => true, "data" => null);
        if ($menuCode !== "") {
            $sqlMap = "IF OBJECT_ID('dbo.sp_progress_menu_map', 'U') IS NOT NULL
                       SELECT TOP 1 menu_code, menu_name, event_type
                       FROM dbo.sp_progress_menu_map WHERE menu_code = ? AND i_enabled = 1";
            $stmtMap = $db->QueryParam($sqlMap, array($menuCode));
            if ($stmtMap && ($rowMap = $db->Fetch($stmtMap))) {
                $result["data"] = array(
                    "menu_code" => $rowMap["menu_code"],
                    "menu_name" => $rowMap["menu_name"],
                    "event_type" => strval($rowMap["event_type"])
                );
            }
        }
        $db->CommitTran();
        echo json_encode($result, JSON_UNESCAPED_UNICODE);
        exit;

    case "LIST_PROGRESS_MENU_MAP":
        if (intval($_SESSION["dc_center_user"] ?? 0) !== 1 && intval($_SESSION["user_id"] ?? 0) !== 1) {
            $db->RollBackTran();
            echo json_encode(array("success" => false, "msg" => "เฉพาะผู้ดูแลระบบเท่านั้น", "data" => array()), JSON_UNESCAPED_UNICODE);
            exit;
        }
        $sqlMap = "IF OBJECT_ID('dbo.sp_progress_menu_map', 'U') IS NULL
                   BEGIN
                     SELECT CAST(NULL AS INT) AS sp_progress_menu_map_id,
                            CAST(NULL AS VARCHAR(30)) AS menu_code,
                            CAST(NULL AS NVARCHAR(250)) AS menu_name,
                            CAST(NULL AS INT) AS event_type,
                            CAST(NULL AS NVARCHAR(250)) AS event_type_name,
                            CAST(NULL AS INT) AS i_enabled,
                            CAST(NULL AS VARCHAR(19)) AS d_update
                     WHERE 1=0;
                   END
                   ELSE
                   BEGIN
                     SELECT m.sp_progress_menu_map_id, m.menu_code, m.menu_name,
                            m.event_type, ISNULL(t.c_name, N'ไม่พบประเภทความก้าวหน้า') AS event_type_name,
                            m.i_enabled,
                            CONVERT(VARCHAR(19), ISNULL(m.d_update, m.d_create), 120) AS d_update
                     FROM dbo.sp_progress_menu_map m
                     LEFT JOIN dbo.sp_type_event t ON t.sp_type_event_id = m.event_type
                     ORDER BY m.menu_code;
                   END";
        $stmtMap = $db->Query($sqlMap);
        $mapRows = array();
        if ($stmtMap) {
            while ($rowMap = $db->Fetch($stmtMap)) {
                $mapRows[] = array(
                    "id" => intval($rowMap["sp_progress_menu_map_id"]),
                    "menu_code" => $rowMap["menu_code"],
                    "menu_name" => $rowMap["menu_name"],
                    "event_type" => intval($rowMap["event_type"]),
                    "event_type_name" => $rowMap["event_type_name"],
                    "i_enabled" => intval($rowMap["i_enabled"]),
                    "d_update" => $rowMap["d_update"]
                );
            }
        }
        $db->CommitTran();
        echo json_encode(array("success" => true, "data" => $mapRows, "total" => count($mapRows)), JSON_UNESCAPED_UNICODE);
        exit;

    case "SAVE_PROGRESS_MENU_MAP":
        if (intval($_SESSION["dc_center_user"] ?? 0) !== 1 && intval($_SESSION["user_id"] ?? 0) !== 1) {
            $db->RollBackTran();
            echo json_encode(array("success" => false, "msg" => "เฉพาะผู้ดูแลระบบเท่านั้น"));
            exit;
        }
        $menuCode = trim($_REQUEST["menu_code"] ?? "");
        $menuName = trim($_REQUEST["menu_name"] ?? "");
        $eventType = intval($_REQUEST["event_type"] ?? 0);
        if ($menuCode === "" || $eventType <= 0) {
            $db->RollBackTran();
            echo json_encode(array("success" => false, "msg" => "ข้อมูล Mapping ไม่ครบ"));
            exit;
        }
        $sqlMap = "SET NOCOUNT ON;
                   IF OBJECT_ID('dbo.sp_progress_menu_map', 'U') IS NULL
                   BEGIN
                     CREATE TABLE dbo.sp_progress_menu_map (
                       sp_progress_menu_map_id INT IDENTITY(1,1) NOT NULL PRIMARY KEY,
                       menu_code VARCHAR(30) NOT NULL,
                       menu_name NVARCHAR(250) NULL,
                       event_type INT NOT NULL,
                       i_enabled INT NOT NULL CONSTRAINT DF_sp_progress_menu_map_enabled DEFAULT (1),
                       dc_user_create_id INT NULL,
                       d_create DATETIME NULL,
                       dc_user_update_id INT NULL,
                       d_update DATETIME NULL,
                       CONSTRAINT UQ_sp_progress_menu_map_code UNIQUE (menu_code)
                     );
                   END;
                   BEGIN
                     UPDATE dbo.sp_progress_menu_map
                     SET menu_name=?, event_type=?, i_enabled=1, dc_user_update_id=?, d_update=GETDATE()
                     WHERE menu_code=?;
                     IF @@ROWCOUNT=0
                       INSERT INTO dbo.sp_progress_menu_map
                         (menu_code,menu_name,event_type,i_enabled,dc_user_create_id,d_create,dc_user_update_id,d_update)
                       VALUES (?,?,?,1,?,GETDATE(),?,GETDATE());
                     SELECT CAST(1 AS INT) AS saved
                   END";
        $mapParams = array(
            $menuName, $eventType, $_SESSION["user_id"], $menuCode,
            $menuCode, $menuName, $eventType, $_SESSION["user_id"], $_SESSION["user_id"]
        );
        $stmtMap = $db->QueryParam($sqlMap, $mapParams);
        $saved = 0;
        if ($stmtMap && ($rowMap = $db->Fetch($stmtMap))) $saved = intval($rowMap["saved"]);
        if ($saved === 1) {
            $db->CommitTran();
            echo json_encode(array("success" => true, "msg" => "บันทึก Mapping สถานะเรียบร้อยแล้ว"), JSON_UNESCAPED_UNICODE);
        } else {
            $db->RollBackTran();
            echo json_encode(array("success" => false, "msg" => "สร้างตารางหรือบันทึก Mapping ไม่สำเร็จ กรุณาตรวจสอบสิทธิ์ฐานข้อมูล"), JSON_UNESCAPED_UNICODE);
        }
        exit;

    case "Save_Event_Notor":
        $addField = null;
        $addValue = null;
        unset($data);
        unset($arrValue);
        // // print_r($_SESSION);
        // exit;
        // ============== //
        $data["sp_tor_id"] = $_REQUEST["sp_tor_id"] ?? ($_REQUEST["id"] ?? null);
        $data["sp_tor_contract_id"] = $_REQUEST['sp_tor_contract_id'] ?? ($_REQUEST['sp_emp_id'] ?? null);
        $data["sp_status_hdr_id"] = $_REQUEST["tor_status_id"] ?? null;
        $data["sp_status_hdr_name"] = $_REQUEST["sp_status_hdr_name"] ?? null;
        $importanceLevel = isset($_REQUEST['importance_level']) ? intval($_REQUEST['importance_level']) : 0;
        $data["importance_level"] = in_array($importanceLevel, array(0, 1, 2), true) ? $importanceLevel : 0;
        $data["event_title"] = $_REQUEST["event_title"] ?? null;
        $data["event_detail"] = $_REQUEST["event_detail"] ?? null;
        $data["event_date"] = !empty($_REQUEST['d_event_date'])
            ? $date->bc_to_ad($_REQUEST['d_event_date']) : date("Y-m-d");
        $data["event_type"] = $_REQUEST["event_type"] ?? null;
        $data["event_time_start"] = $_REQUEST["event_time_start"] ?? null;
        $data["event_time_end"] = $_REQUEST["event_time_end"] ?? null;
        $data["i_enabled"] = 1;
        $data["dc_user_create_id"] = $_SESSION['user_id'];
        $data["dc_user_create_cost_id"] = $_SESSION["dc_cost_id"];
        $data["d_create"] = date("Y-m-d H:i:s");
        $data["dc_user_update_id"] = $_SESSION['user_id'];
        $data["dc_user_update_cost_id"] = $_SESSION["dc_cost_id"];
        $data["d_update"] = date("Y-m-d H:i:s");
        // dc_user_update_id

        foreach ($data as $fld => $value) {
            $arrValue[] = ($value != "") ? $value : null;
            $addField .= ", {$fld}";
            $addValue .= ", ?";
        }
        $sql5 = " INSERT INTO sp_tor_event (" . substr($addField, 1) . ")
        VALUES (" . substr($addValue, 1) . ");";
        $stmt5 = $db->QueryParam($sql5, $arrValue);

        if ($stmt5) {
            $db->CommitTran();
            echo json_encode(array("success" => true, "msg" => "บันทึกเรียบร้อยแล้ว"));
        } else {
            $db->RollBackTran();
            echo json_encode(array("success" => false, "msg" => "บันทึกข้อมูลไม่สำเร็จ"));
        }
        exit;
        break;
    case "UPDATEFORMCheckList":
        $arrParam[] = !empty($_REQUEST['d_egp_date']) ? $date->bc_to_ad($_REQUEST['d_egp_date']) : null;
        $arrParam[] = $data["c_name_egp"] ?? null;
        $arrParam[] = $data["dc_sub_cost_id"];
        $arrParam[] = !empty($data["f_total_average"]) ? str_replace(',', '', $data["f_total_average"]) : 0;
        $arrParam[] = $_SESSION["user_id"];
        $arrParam[] = $_SESSION["dc_cost_id"];
        $arrParam[] = date("Y-m-d H:i:s");
        $arrParam[] = $data["id"];

        // items insert
        $sql = "   UPDATE {$table}
                    SET  d_egp_date = ?
                        , c_name_egp = ?
                        , dc_sub_cost_id = ?
                        , f_total_average = ?
                        , dc_user_update_id = ?
                        , dc_user_update_cost_id = ?
                        , d_update = ?
                    WHERE {$keyName} = ?;";
        $stmt = $db->QueryParam($sql, $arrParam);

        $addField = null;
        $addValue = null;
        unset($data);
        unset($arrValue);
        // ============== //
        $data["sp_tor_id"] = $_REQUEST['id'] ?? null;
        $data["sp_tor_contract_id"] = $_REQUEST['sp_emp_id'] ?? null;
        $data["sp_status_hdr_id"] = $_REQUEST["tor_status_id"] ?? null;
        $data["sp_status_hdr_name"] = $_REQUEST["sp_status_hdr_name"] ?? null;
        $data["importance_level"] = $_REQUEST['importance_level'] ?? null;
        $data["event_title"] = $_SESSION["event_title"] ?? null;
        $data["event_detail"] = $_REQUEST["c_comment_event"] ?? null;
        $data["event_date"] = $date->bc_to_ad($_REQUEST['d_event_date']);  // $_REQUEST["d_event_date"]??null;
        $data["event_time_start"] = $_REQUEST["event_time_start"] ?? null;
        $data["event_time_end"] = $_REQUEST["event_time_end"] ?? null;
        $data["event_type"] = $_REQUEST["event_type_id"] ?? null;
        $data["i_enabled"] = 1;
        $data["dc_user_create_id"] = $_SESSION['user_id'];
        $data["dc_user_create_cost_id"] = $_SESSION["dc_cost_id"];
        $data["d_create"] = date("Y-m-d H:i:s");
        $data["dc_user_update_id"] = $_SESSION['user_id'];
        $data["dc_user_update_cost_id"] = $_SESSION["dc_cost_id"];
        $data["d_update"] = date("Y-m-d H:i:s");
        // dc_user_update_id

        foreach ($data as $fld => $value) {
            $arrValue[] = ($value != "") ? $value : null;
            $addField .= ", {$fld}";
            $addValue .= ", ?";
        }
        $sql5 = " INSERT INTO sp_tor_event (" . substr($addField, 1) . ")
        VALUES (" . substr($addValue, 1) . ");";
        $stmt5 = $db->QueryParam($sql5, $arrValue);
        break;
    case "UPDATEFORMSPEMP":
        $arrParam[] = $data["sp_emp_id"];
        $arrParam[] = $data["c_comment"];
        $arrParam[] = $data["dc_user_update_id"];
        $arrParam[] = $data["dc_user_update_cost_id"];
        $arrParam[] = $data["d_update"];
        $arrParam[] = $data["id"];
        // items insert
        $arrParam[] = $data["id"];
        $arrParam[] = $data["sp_emp_id"];
        $arrParam[] = 13; // hardCode 'ST0004'
        $arrParam[] = $db->GetDataBySQL("select count(*) from dbo.sp_tor_emp where sp_tor_id=?", array($data["id"])); //i_chg_count
        $arrParam[] = 1;  // i_is_active
        $arrParam[] = $data["c_comment"];
        $arrParam[] = $data["dc_user_update_id"];
        $arrParam[] = $data["dc_user_update_cost_id"];
        $arrParam[] = $data["d_update"];
        $count = $db->GetDataBySQL("select count(*) from dbo.sp_tor_emp where sp_tor_id=?", array($data["id"]));
        $stmt2 = $db->QueryParam("UPDATE dbo.sp_tor_emp SET i_is_active=? WHERE sp_tor_id=?", array(null, $data["id"]));
        $sql = "   UPDATE {$table}
                    SET sp_emp_id = ?
                        , c_comment = ?
                        , dc_user_update_id = ?
                        , dc_user_update_cost_id = ?
                        , d_update = ?
                    WHERE {$keyName} = ?;"
                . " insert into dbo.sp_tor_emp (sp_tor_id
                        , sp_emp_id
                        , sp_status_hdr_id
                        , i_chg_count
                        , i_is_active
                        , c_comment
                        , dc_user_create_id
                        , dc_user_create_cost_id
                        , d_create) values (? ,? ,? ,? ,? ,? ,? ,? ,? );";
        $stmt = $db->QueryParam($sql, $arrParam);
        break;
    case "REBACKSTEP":

        if ($data['menu_no'] == 0) {
            $arrParam[] = $data["c_comment"];
            $arrParam[] = 24;
            $arrParam[] = 4;

            $arrParam[] = $data["dc_user_update_id"];
            $arrParam[] = $data["dc_user_update_cost_id"];
            $arrParam[] = $data["d_update"];
        } else if ($data['menu_no'] == 3) {
            $arrParam[] = $data["c_comment"];
            $arrParam[] = 24;
            $arrParam[] = 4;

            $arrParam[] = $data["dc_user_update_id"];
            $arrParam[] = $data["dc_user_update_cost_id"];
            $arrParam[] = $data["d_update"];
        } else if ($data['menu_no'] == 4) {
            $arrParam[] = $data["c_comment"];
            $arrParam[] = 24;
            $arrParam[] = 4;

            $arrParam[] = $data["dc_user_update_id"];
            $arrParam[] = $data["dc_user_update_cost_id"];
            $arrParam[] = $data["d_update"];
        }

        $arrParam[] = $data["id"];
        $sql = "";
        $sql .= "UPDATE sp_tor SET c_comment  = ? ,tor_status_id  = ?, i_edit  = ?
                        , i_is_register = 0
                        , dc_user_update_id = ?
                        , dc_user_update_cost_id = ?
                        , d_update = ? WHERE tor_id = ?;";

        $stmt = $db->QueryParam($sql, $arrParam);
        break;

    case "BACKSTEP":



        if ($data['tor_status_id'] == 13) {

            $arrParam[] = $data["c_comment"];
            $arrParam[] = 13;
            $arrParam[] = 3;
            $arrParam[] = $data["dc_user_update_id"];
            $arrParam[] = $data["dc_user_update_cost_id"];
            $arrParam[] = $data["d_update"];
            $arrParam[] = $data["id"];
        } elseif ($data['tor_status_id'] == 24) {

            $arrParam[] = $data["c_comment"];
            $arrParam[] = 24;
            $arrParam[] = 2;
            $arrParam[] = $data["dc_user_update_id"];
            $arrParam[] = $data["dc_user_update_cost_id"];
            $arrParam[] = $data["d_update"];
            $arrParam[] = $data["id"];
        }

        $sql = "";
        //        $sql .= "UPDATE sp_tor_item SET c_comment  = ?, dc_user_update_id = ?
        //                        , dc_user_update_cost_id = ?
        //                        , d_update = ? WHERE tor_id = ? AND sp_status_hdr_id = ?;";

        $sql .= "UPDATE sp_tor SET c_comment  = ?
                        , tor_status_id  = ?
                        , i_edit  = ?
                        , dc_user_update_id = ?
                        , dc_user_update_cost_id = ?
                        , d_update = ?

                        WHERE tor_id = ?;";

        $stmt = $db->QueryParam($sql, $arrParam);

        break;
    case "UPDATEFORMSTSATUS003":

        $arrParam[] = $data["dc_cnt_id"] ?? NULL;
        $arrParam[] = $data["sp_emp_id"] ?? NULL;
        $arrParam[] = $data["c_comment"];

        $arrParam[] = $date->bc_to_ad($data['d_tor_status_date']) . " " . date('H:i:s');
        $arrParam[] = $date->bc_to_ad($data['DateAdd1']) . " " . date('H:i:s');
        $arrParam[] = $date->bc_to_ad($data['DateAdd2']) . " " . date('H:i:s');
        $arrParam[] = $data["dc_user_update_id"];
        $arrParam[] = $data["dc_user_update_cost_id"];
        $arrParam[] = $data["d_update"];
        $arrParam[] = $data["id"];

        $arrParam[] = $data["id"];
        $arrParam[] = $data["sp_emp_id"];
        $arrParam[] = 24; //hardCode 'ST0003'
        $arrParam[] = 1;
        $arrParam[] = $data["c_comment"];
        $arrParam[] = $data["dc_user_update_id"];
        $arrParam[] = $data["dc_user_update_cost_id"];
        $arrParam[] = $data["d_update"];

        $sql = "UPDATE {$table}
                    SET dc_cnt_id = ?
                        , sp_emp_id = ?
                        , c_comment = ?
                        , d_tor_status_date=?
                        , d_tor_date_alert=?
                        , d_tor_date_pa=?
                        , dc_user_update_id = ?
                        , dc_user_update_cost_id = ?
                        , d_update = ?
                        , i_is_register = 1
                WHERE {$keyName} = ?"
                . " insert into dbo.sp_tor_emp (sp_tor_id
                        , sp_emp_id
                        , sp_status_hdr_id
                        , i_is_active
                        , c_comment
                        , dc_user_create_id
                        , dc_user_create_cost_id
                        , d_create) values (? ,? ,? ,? ,? ,? ,? ,? ); ";

        $stmt = $db->QueryParam($sql, $arrParam);
        break;
    //----------------------------------------------------------------
    case "UP_EXPENSE_BUDGET":
        // print_r($data);
        // exit() ;
        $arrParam[] = $data["po_expense_id"];
        $arrParam[] = $data["dc_expense_budget_type_id"];
        $arrParam[] = $data["dc_user_update_id"];
        $arrParam[] = $data["dc_user_update_cost_id"];
        $arrParam[] = $data["d_update"];
        $arrParam[] = $data["tor_id"];
        $sql = "UPDATE sp_tor
                SET po_expense_id = ?
                    , dc_expense_budget_type_id = ?
                    , dc_user_update_id = ?
                    , dc_user_update_cost_id = ?
                    , d_update = ?
                    WHERE tor_id = ? ; ";

        $stmt = $db->QueryParam($sql, $arrParam);
        break;

    case "UP_EXPENSE_BUDGET_CHECKING":

        $arrParam[] = $data["po_expense_id"];
        $arrParam[] = $data["dc_cost_id"];
        $arrParam[] = $data["dc_expense_budget_type_id"];
        $arrParam[] = $data["dc_user_update_id"];
        $arrParam[] = $data["dc_user_update_cost_id"];
        $arrParam[] = $data["d_update"];
        $arrParam[] = $data["tor_id"];

        $arrParam[] = $data["po_expense_id"];
        $arrParam[] = $data["dc_expense_budget_type_id"];
        $arrParam[] = $data["dc_user_update_id"];
        $arrParam[] = $data["dc_user_update_cost_id"];
        $arrParam[] = $data["d_update"];
        $arrParam[] = $data["sp_tor_id"];

        $arrParam[] = $data["po_expense_id"];
        $arrParam[] = $data["dc_expense_budget_type_id"];
        $arrParam[] = $data["dc_user_update_id"];
        $arrParam[] = $data["dc_user_update_cost_id"];
        $arrParam[] = $data["d_update"];
        $arrParam[] = $data["sp_tor_dtl_period_id"];

        $arrParam[] = $data["po_expense_id"] ?? NULL;
        $arrParam[] = $data["dc_expense_budget_type_id"] ?? NULL;
        $arrParam[] = $data["dc_user_update_id"] ?? NULL;
        $arrParam[] = $data["dc_user_update_cost_id"] ?? NULL;
        $arrParam[] = $data["d_update"] ?? NULL;
        $arrParam[] = $data["sp_check_period_dtl_id"] ?? NULL;

        $arrParam[] = $data["i_year"] ?? NULL;
        $arrParam[] = $data["c_booking"] ?? NULL;
        $arrParam[] = $data["i_overlap"] ?? NULL;
        $arrParam[] = $data["c_booking_id"] ?? NULL;
        $arrParam[] = $data["dc_user_update_id"] ?? NULL;
        $arrParam[] = $data["dc_user_update_cost_id"] ?? NULL;
        $arrParam[] = $data["d_update"] ?? NULL;
        $arrParam[] = $data["sp_check_period_hdr_id"] ?? NULL;

        $arrParam[] = $data["dc_expense_budget_type_id"] ?? NULL;
        $arrParam[] = $data["sp_tor_hdr_period_id"] ?? NULL;
        $sql = "UPDATE sp_tor
                    SET po_expense_id = ?
                    , dc_cost_id = ?
                    , dc_expense_budget_type_id = ?
                    , dc_user_update_id = ?
                    , dc_user_update_cost_id = ?
                    , d_update = ?
                    WHERE tor_id = ? ;

                UPDATE sp_tor_dtl
                    SET po_expense_id = ?
                    , dc_bg_budget_type_id = ?
                    , dc_user_update_id = ?
                    , dc_user_update_cost_id = ?
                    , d_update = ?
                    WHERE sp_tor_id = ?

                UPDATE sp_tor_dtl_period
                    SET po_expense_id = ?
                    , dc_bg_budget_type_id = ?
                    , dc_user_update_id = ?
                    , dc_user_update_cost_id = ?
                    , d_update = ?
                    WHERE sp_tor_dtl_period_id = ? ;

                UPDATE sp_check_period_dtl
                    SET po_expense_id = ?
                    , dc_bg_budget_type_id = ?
                    , dc_user_update_id = ?
                    , dc_user_update_cost_id = ?
                    , d_update = ?
                    WHERE sp_check_period_dtl_id = ? ;

                UPDATE sp_check_period_hdr
                    SET i_yyyy_overlap  = ?
                    , c_overlap = ?
                    , i_overlap = ?
                    , bg_budget_dtl_overlap_id = ?
                    , dc_user_update_id = ?
                    , dc_user_update_cost_id = ?
                    , d_update = ?
                    WHERE sp_check_period_hdr_id = ? ;

                UPDATE sp_tor_hdr_period
                    SET dc_expense_budget_type_id = ?
                    WHERE sp_tor_hdr_period_id = ? ;
                    ";
        $stmt = $db->QueryParam($sql, $arrParam);
        break;

    case "UP_EXPENSE_BUDGET_PROJECT":

        $arrParam[] = $data["sp_tor_pro_id"];
        $arrParam[] = $data["sp_tor_contract_pro_id"];
        $arrParam[] = $data["po_expense_id"];
        $arrParam[] = $data["dc_expense_budget_type_id"];
        $arrParam[] = $_SESSION["user_id"];
        $arrParam[] = $_SESSION["dc_cost_id"];
        $arrParam[] = date('Y-m-d H:i:s');
        $sql = "    DECLARE @sp_tor_id BIGINT = ?
                        DECLARE @sp_tor_contract_pro_id BIGINT = ?
                        DECLARE @po_expense_id BIGINT = ?
                        DECLARE @dc_expense_budget_type_id BIGINT = ?
                        DECLARE @dc_user_id BIGINT = ?
                        DECLARE @dc_cost_id BIGINT = ?
                        DECLARE @d_update DATETIME  = ?

                            UPDATE dbo.sp_tor
                            SET  po_expense_id = @po_expense_id
                            , dc_expense_budget_type_id = @dc_expense_budget_type_id
                            , d_update = @d_update
                            , dc_user_update_id = @dc_user_id
                            , dc_user_update_cost_id =@dc_cost_id
                            WHERE tor_id = @sp_tor_id

                            UPDATE dbo.sp_tor_dtl
                            SET po_expense_id = @po_expense_id
                            , dc_bg_budget_type_id = @dc_expense_budget_type_id
                            , d_update = @d_update
                            , dc_user_update_id = @dc_user_id
                            , dc_user_update_cost_id =@dc_cost_id
                            WHERE sp_tor_id = @sp_tor_id

                            UPDATE dbo.sp_tor_hdr_period
                            SET dc_expense_budget_type_id = @dc_expense_budget_type_id
                            , d_update = @d_update
                            , dc_user_update_id = @dc_user_id
                            , dc_user_update_cost_id =@dc_cost_id
                            WHERE sp_tor_contract_id = @sp_tor_contract_pro_id

                            UPDATE dbo.sp_tor_dtl_period
                            SET po_expense_id = @po_expense_id
                            , dc_bg_budget_type_id = @dc_expense_budget_type_id
                            , d_update = @d_update
                            , dc_user_update_id = @dc_user_id
                            , dc_user_update_cost_id =@dc_cost_id
                            WHERE sp_tor_id = @sp_tor_id
                        ";
        $stmt = $db->QueryParam($sql, $arrParam);
        break;
    //----------------------------------------------------------------
    case "UPDATEFORMSTSATUS":

        $arrParam[] = $data["dc_cnt_id"] ?? NULL;
        $arrParam[] = $data["sp_emp_id"] ?? NULL;
        $arrParam[] = $data["c_name"] ?? NULL;
        $arrParam[] = $data["i_yyyy"] ?? NULL;
        $arrParam[] = $data["i_yyyy"] ?? NULL;
        $arrParam[] = !empty($data["f_total_average"]) ? str_replace(',', '', $data["f_total_average"]) : 0;
        $arrParam[] = $data["dc_expense_budget_type_id"] ?? NULL;
        $arrParam[] = $data["po_expense_id"] ?? null;
        $arrParam[] = $data["dc_cost_id"] ?? null;
        $arrParam[] = $data["dc_cost2_id"] ?? null;
        $arrParam[] = $data["dc_sub_cost_id"] ?? null;
        $arrParam[] = $data["txtsub_cost"] ?? null;
        $arrParam[] = $data["d_tor_date"] ?? null;
        $arrParam[] = $data["tor_type_id"] ?? null;
        $arrParam[] = $data["d_doc_ref"] ?? null;
        $arrParam[] = $data["dc_department_id"] ?? null;
        //       $arrParam[] = $data["d_doc_date"] ?? null;
        $register = $_REQUEST["i_is_register"] ?? null;
        $data["i_is_register"] = ($register == null) ? 1 : $data["i_is_register"];
        if ($data["i_is_register"] == 1) {
            $i_register1 = 1;
        } else if ($data["i_is_register"] == 2) {
            $i_register1 = 2;
        } else if ($data["i_is_register"] == 3) {
            $i_register1 = 3;
        } else if ($data["i_is_register"] == 0) {
            $i_register1 = 0;
        } else {
            $i_register1 = 1;
        }   // ถ้า i_is_register  = 3 เปิดใช้ตัวนี้
        // $i_register1 = @$data["i_is_register"] == 2 ? 2 : 1;  d_egp_date
        $arrParam[] = $data["c_comment"] ?? null;
        $arrParam[] = $data["c_remake"] ?? null;
        $arrParam[] = $f_total_amt;

        // สำหรับธรุการ  ไม่คิด pa
        if ((!empty($data['DateAdd1'])) and (empty($data['DateAdd2']))) { //first menu
            $case = 1;
            //$count = 0;//$db->GetDataBySQL("select count(*) from dbo.sp_tor where isnull(index_receive,0) != ? and tor_id != ?", array(0, $data["id"]));
             $arrParam2[] = $data["d_tor_date"] ?? null;
            $arrParam2[] = $data["c_comment"] ?? null;
            $arrParam2[] = $data["c_remake"] ?? null;
            $arrParam2[] = $data['index_receive'] ?? null; //== 0 ? intVal($count + 1) : $data['index_receive'];
            //$arrParam2[] = empty($data['d_tor_status_date']) ? date('Y-m-d H:i:s') : $date->bc_to_ad($data['d_tor_status_date']) . " " . date('H:i:s');
            $arrParam2[] = $date->bc_to_ad($data['DateAdd1']) . " " . date('H:i:s');
            $arrParam2[] = $data["dc_user_update_id"];
            $arrParam2[] = $data["dc_user_update_cost_id"];
            $arrParam2[] = $data["d_update"];

            $sql = "UPDATE {$table}
                  SET d_doc_date = ?
                        , c_comment = ?
                        , c_remake = ?
                        --, i_is_inv = ?
                        , index_receive = ?
                        , i_is_register = {$i_register1}
                       , d_tor_date_alert=?
                        , dc_user_update_id = ?
                        , dc_user_update_cost_id = ?
                        , d_update = ?
                    WHERE {$keyName} = ?";
            $arrParam2[] = $data["id"];
//            echo $db->debugSql($sql, $arrParam2);
//            exit();
            $stmt = $db->QueryParam($sql, $arrParam2);
        } else if ((empty($data['DateAdd1'])) and (!empty($data['DateAdd2']))) { //sec menu
            $case = 2;

            $arrParam[] = $data['index_receive'] ?? null;
            $arrParam[] = empty($data['d_tor_status_date']) ? date('Y-m-d H:i:s') : $date->bc_to_ad($data['d_tor_status_date']) . " " . date('H:i:s');
            $arrParam[] = $date->bc_to_ad($data['DateAdd2']) . " " . date('H:i:s');
            $arrParam[] = $data['i_is_inv'] ?? 0;
            $arrParam[] = $data["dc_user_update_id"];
            $arrParam[] = $data["dc_user_update_cost_id"];
            $arrParam[] = $data["d_update"];
            $sql = "UPDATE {$table}
                    SET dc_cnt_id = ?
                        , sp_emp_id = ?
                        , c_name = ?
                        , i_yyyy = ?
                        , i_pr_year = ?
                        , f_total_average = ?
                        , dc_expense_budget_type_id = ?
                        , po_expense_id = ?
                        , dc_cost_id = ?
                        , dc_cost2_id = ?
                        , dc_sub_cost_id = ?
                        , txtsub_cost = ?
                        , d_tor_date = ?
                        , tor_type_id   = ?
                        , d_doc_ref = ?
                        -- , i_type_bg = ?
                        , dc_department_id = ?
                        , i_is_register = {$i_register1}
                        , c_comment = ?
                        , c_remake = ?
                        , f_total_amt = ?
                        , index_receive = ?
                        , d_tor_status_date=?
                        , d_tor_date_pa=?
                        , i_is_inv=?
                        , dc_user_update_id = ?
                        , dc_user_update_cost_id = ?
                        , d_update = ?
                    WHERE {$keyName} = ?";
            $arrParam[] = $data["id"];
//                   echo $db->debugSql($sql, $arrParam2);
//            exit();
            $stmt = $db->QueryParam($sql, $arrParam);
        } else if ((!empty($data['DateAdd1'])) and (!empty($data['DateAdd2']))) { //else menu
            $i_purchase = $data['i_purchase'] ?? null;
            if ($i_purchase == 1) {
                $arrParam[] = $data['i_purchase'] ?? 0;
                $arrParam[] = $data['i_type_contract'] ?? 0;
                $arrParam[] = $data['i_product_type'] ?? 0;
                $arrParam[] = $data['i_is_inv'] ?? 0;
            } else if ($i_purchase == 2) {
                $arrParam[] = $data['i_purchase'] ?? 0;
                $arrParam[] = $data['i_type_contract'] ?? 0;
                $arrParam[] = $data['i_product_type'] ?? 0;
                $arrParam[] = $data['i_is_inv'] ?? 0;
            } else if ($i_purchase == 3) {
                $arrParam[] = $data['i_purchase'] ?? 0;
                $arrParam[] = $data['i_type_contract'] ?? 0;
                $arrParam[] = $data['i_product_type'] ?? 0;
                $arrParam[] = $data['i_is_inv'] ?? 0;
                //$arrParam[] = 0;
                //$arrParam[] = 0;
            }

            $case = 3;
            $c_menu = $data['c_menu'] ?? null;
            if ($c_menu == 'signContract') {

                $i_po = ($data['i_type_contract'] == 3) ? " , i_type_fix_rate = 1" : " , i_type_fix_rate = null ";
                $change = ", i_purchase = ?
                        , i_type_contract = ?
                        , i_product_type = ?
                        , i_is_inv = ?";
            } else if ($c_menu == 'st0004') {
                $i_po = "";
                $change = ", i_purchase = ?
                        , i_type_contract = ?
                        , i_product_type = ?
                        , i_is_inv = ?";
            } else {
                $i_po = "";
                $change = "";
            }


            $arrParam[] = empty($data['d_tor_status_date']) ? date('Y-m-d H:i:s') : $date->bc_to_ad($data['d_tor_status_date']) . " " . date('H:i:s');
            $arrParam[] = $date->bc_to_ad($data['DateAdd1']) . " " . date('H:i:s');
            $arrParam[] = $date->bc_to_ad($data['DateAdd2']) . " " . date('H:i:s');
            $arrParam[] = $data["dc_user_update_id"];
            $arrParam[] = $data["dc_user_update_cost_id"];
            $arrParam[] = $data["d_update"];
            $i_type_bg = $db->GetDataBySQL("select i_type_bg from sp_tor where tor_id =" . $data["id"], array($data["id"]));
            $arrParam[] = $data["i_type_bg"] ?? $i_type_bg;
            if (!empty($data['reason_winner'])) {
                $arrParam[] = $data["reason_winner"] ?? null;
                $reson = ' ,  reason_winner = ?';
            } else {
                $reson = '';
            }
            $d_egp_date = "";
            if (!empty($data['d_egp_date'])) {
                $degpdate = $date->bc_to_ad($data['d_egp_date']);
                $d_egp_date = ", d_egp_date='$degpdate'";
            }
            $sql = "UPDATE {$table}
                    SET dc_cnt_id = ?
                        , sp_emp_id = ?
                        , c_name = ?
                        , i_yyyy = ?
                        , i_pr_year = ?
                        , f_total_average = ?
                        , dc_expense_budget_type_id = ?
                        , po_expense_id = ?
                        , dc_cost_id = ?
                        , dc_cost2_id = ?
                        , dc_sub_cost_id = ?
                        , txtsub_cost = ?
                        , d_tor_date =  ?
                        , tor_type_id = ?
                        ,  d_doc_ref = ?
                        , dc_department_id = ?
                        , i_is_register = {$i_register1}
                        , c_comment = ?
                        , c_remake = ?
                        , f_total_amt = ?
                        {$i_po}
                        {$change}
                        , d_tor_status_date=?
                        , d_tor_date_alert=?
                        , d_tor_date_pa=?
                        , dc_user_update_id = ?
                        , dc_user_update_cost_id = ?
                        , d_update = ?
                        , i_type_bg = ?
                        {$reson}
                        {$d_egp_date}
                    WHERE {$keyName} = ?";
            $arrParam[] = $data["id"];
            //-------
            // reason
//                   echo $db->debugSql($sql, $arrParam);
//            exit();
            $stmt = $db->QueryParam($sql, $arrParam);
        }
        // Validate against the persisted PR type after every status-edit branch.
        if ($stmt && !empty($data['id'])) {
            $noneFix = array_key_exists('i_none_fix', $data) ? prNoneFixValue(2, $data['i_none_fix']) : null;
            $noneFixEligible=prNoneFixEligibilitySql('t');
            $noneFixStmt = $db->QueryParam("UPDATE t SET i_none_fix = CASE
                WHEN NOT {$noneFixEligible} THEN 0
                WHEN ? IS NULL THEN i_none_fix ELSE ? END FROM {$table} t WHERE {$keyName} = ?",
                array($noneFix, $noneFix, $data['id']));
            if (!$noneFixStmt) $stmt = false;
            if ($stmt && !prRestoreNoneFixFromParent($db, $data['id'])) $stmt = false;
            if ($stmt && !prSyncNoneFixChildren($db, $data['id'])) $stmt = false;
        }
        // สถานะโครงงาน (ตามแผน/นอกแผน) ลำดับที่ รหัสแผน - บันทึกเมื่อฟอร์มส่งค่ามา
        if (isset($data["plan_status"]) && !empty($data["id"])) {
            $db->QueryParam("UPDATE {$table} SET plan_status = ?, plan_code = ?, plan_seq = ? WHERE {$keyName} = ?", array(
                $data["plan_status"],
                $data["plan_code"] ?? null,
                $data["plan_seq"] ?? null,
                $data["id"]
            ));
        }
        break;
    //----------------------------------------------------------------
    case "UPDATEFORMSTSATUSST0001.1":
        // exit();
        // print_r($data);
        // exit();
        // $arrParam[] = $data["d_tor_date"] ?? null;
        //       $arrParam[] = $data["d_doc_date"] ?? null;
        // $i_type_bg = $db->GetDataBySQL("select i_type_bg from sp_tor where tor_id =".$data["id"], array($data["id"]));
        // $arrParam[] = $data["i_type_bg"] ?? $i_type_bg ;
        // $d_egp_date = "";
        //  if ((!empty($data['DateAdd1'])) and (!empty($data['DateAdd2']))) { //else menu
        // {$i_po}
        // {$change}
        // echo(date('Y-m-d H:i:s'));
        // exit;
        $arrParam[] = $data["sp_emp_id"] ?? NULL;
        $arrParam[] = $data["i_amount_bg"] ?? NULL;
        $arrParam[] = $data["c_name"] ?? NULL;
        $arrParam[] = $data["project_code"] ?? NULL;
        $arrParam[] = $data["i_yyyy"] ?? NULL;
        $arrParam[] = $data["i_yyyy"] ?? NULL;
        $arrParam[] = $data["dc_expense_budget_type_id"];
        $arrParam[] = $data["dc_expense_budget_type2_id"] ?? NULL;
        $arrParam[] = $data["dc_expense_budget_type3_id"] ?? NULL;
        $arrParam[] = $data["i_pr_type1"] ?? NULL;
        $arrParam[] = $data["i_pr_type2"] ?? NULL;
        $arrParam[] = $data["i_pr_type3"] ?? NULL;
        $arrParam[] = !empty($data["f_type_amt"]) ? str_replace(',', '', $data["f_type_amt"]) : 0;
        $arrParam[] = !empty($data["f_type2_amt"]) ? str_replace(',', '', $data["f_type2_amt"]) : 0;
        $arrParam[] = !empty($data["f_type3_amt"]) ? str_replace(',', '', $data["f_type3_amt"]) : 0;
        // $arrParam[] = str_replace(",", "", $data["f_type_amt"] ?? null);
        // $arrParam[] = str_replace(",", "", $data["f_type2_amt"] ?? null);
        // $arrParam[] = str_replace(",", "", $data["f_type3_amt"] ?? null);
        // print_r($arrParam);
        // exit ;
        // $arrParam[] = $data["f_type_amt2"] ?? NULL;
        // $arrParam[] = $data["f_type_amt3"] ?? NULL;
        $arrParam[] = $data["po_expense_id"] ?? null;
        $arrParam[] = $data["dc_cost_id"] ?? null;
        $arrParam[] = $data["dc_cost2_id"] ?? null;
        $arrParam[] = $data["dc_sub_cost_id"] ?? null;
        $arrParam[] = $data["txtsub_cost"] ?? null;
        $arrParam[] = $data["tor_type_id"] ?? null;
        $arrParam[] = $data["d_doc_ref"] ?? null;
        $arrParam[] = $data["dc_department_id"] ?? NULL;
        $arrParam[] = $data["i_is_register"] ?? null;
        $arrParam[] = $data["i_type_bg"] ?? null;

        $arrParam[] = $data["c_comment"] ?? null;
        $arrParam[] = $data["c_remake"] ?? null;
        $arrParam[] = $data["plan_status"] ?? null;
        $arrParam[] = $data["plan_code"] ?? null;
        $arrParam[] = $data["plan_seq"] ?? null;
        $arrParam[] = !empty($data["f_total_amt"]) ? str_replace(',', '', $data["f_total_amt"]) : 0;
        // $arrParam[] = empty($data['d_tor_status_date']) ? date('Y-m-d H:i:s') : $date->bc_to_ad($data['d_tor_status_date']) . " " . date('H:i:s');
        // $arrParam[] = $date->bc_to_ad(date('Y-m-d H:i:s'));
        $arrParam[] = date('Y-m-d H:i:s');
        // echo(date('Y-m-d H:i:s'));
        // exit ;
        $arrParam[] = $data["dc_user_update_id"];
        $arrParam[] = $data["dc_user_update_cost_id"];
        $arrParam[] = $data["d_update"];
        $arrParam[] = $data["id"];

        $sql = "UPDATE {$table}
                    SET   sp_emp_id = ?
                        , i_amount_bg = ?
                        , c_name = ?
                        , project_code = ?
                        , i_yyyy = ?
                        , i_pr_year = ?
                        , dc_expense_budget_type_id = ?
                        , dc_expense_budget_type2_id = ?
                        , dc_expense_budget_type3_id = ?
                        , i_pr_type1 = ?
                        , i_pr_type2 = ?
                        , i_pr_type3 = ?
                        , f_type_amt = ?
                        , f_type2_amt = ?
                        , f_type3_amt = ?
                        , po_expense_id = ?
                        , dc_cost_id = ?
                        , dc_cost2_id = ?
                        , dc_sub_cost_id = ?
                        , txtsub_cost = ?
                        , tor_type_id = ?
                        ,  d_doc_ref = ?
                        , dc_department_id = ?
                        , i_is_register = ?
                        , i_type_bg = ?
                        , c_comment = ?
                        , c_remake = ?
                        , plan_status = ?
                        , plan_code = ?
                        , plan_seq = ?
                        , f_total_amt = ?

                        , d_tor_status_date=?
                        , dc_user_update_id = ?
                        , dc_user_update_cost_id = ?
                        , d_update = ?
                    WHERE {$keyName} = ?";
        $stmt = $db->QueryParam($sql, $arrParam);
        break;

    case "UPDATEDIT_TOR":
        // exit;
        $sp_tor_id = sqlIdSafe($_REQUEST['id'] ?? null);
        $d_date = date("Y-m-d H:i:s");
        $sp_emp_id = $_SESSION['sp_emp_id'];
        $dc_cost_id = $_SESSION['dc_cost_id'];
        $sp_status_hdr_id = " not in (25,26,24,13)";
        $DateEdit_tor = str_replace(array("\r", "\n"), '', (string) ($_REQUEST['DateAdd2'] ?? ''));
        $tor_type_id = sqlIdSafe($_REQUEST['tor_type_id'] ?? null); // วิธีการดำเนินงาน
        $arr = $db->GetDataBySQL("SELECT TOP 1 i_entrance, c_code,i_seq,sp_status_hdr_id
            FROM dbo.sp_status_hdr WHERE i_entrance=2 AND i_seq=1 AND sp_type_status_id=?", array($tor_type_id));
        // print_r($data["d_update"]);
        // exit;
        //  upItemsStatus
        $arrParam[] = $arr["sp_status_hdr_id"];
        $arrParam[] = $arr["i_seq"];
        $arrParam[] = 1;
        $arrParam[] = 0;
        $arrParam[] = $data["d_update"];
        $arrParam[] = $data["dc_user_update_id"];
        $arrParam[] = $data["dc_user_update_cost_id"];
        $arrParam[] = $data["d_update"];

        $i_backword = $data["i_backword"] ?? null;
        $c_comment = $data["c_comment"] ?? null;

        $arrParam[] = $data["id"]; //tor_id
        $arrParam[] = $data["id"]; //tor_id
        $arrParam[] = $data["contract_id"] ?? null;
        $arrParam[] = $arr["sp_status_hdr_id"];

        $arrParam[] = ($i_backword == null) ? 1 : 0; //forword
        $arrParam[] = ($i_backword != null) ? 1 : 0; //backword
        $arrParam[] = $c_comment ?? null;
        $arri_seq = $arr["i_seq"] ?? null;
        $datai_seq = $data["i_seq"] ?? null;
        $arrParam[] = ($i_backword == null ? ($datai_seq) : $arri_seq); //i_seq รับจาก arr database + 1 ถ้า backword รับจาก request
        // $arrParam[] = $data["d_update"];

        $arrParam[] = $data["dc_user_update_id"];
        $arrParam[] = $data["dc_user_update_cost_id"];
        $arrParam[] = $data["d_update"];

        $d_update = $date->bc_to_ad($data['DateAdd2']);
        $d_update_time = "('" . $d_update . " " . date("H:i:s") . "')";

        // echo($d_update_time);
        // echo($d_date);
        // exit;
        $sql = " --add item
                INSERT INTO sp_tor_item_cancel
                        (tor_id
                        ,sp_tor_hdr_period_id
                        ,contract_id
                        ,sp_status_hdr_id
                        ,i_forword
                        ,i_backword
                        ,c_comment
                        ,i_step
                        ,i_wait
                        ,d_period_status_date
                        ,d_tor_status_date
                        ,act_cost_id
                        ,act_user_id
                        ,act_date_dt
                        ,i_is_status
                        ,d_interrupteddate
                        ,c_interrupted
                        ,d_tor_before_status_date
                        ,i_contract_status
                        ,d_contract_status_date
                        ,d_contract_before_status_date
                        ,d_sent_date
                        ,sp_check_period_hdr_id
                        ,sp_withdraw_id
                        ,d_tor_item_delete
                        ,sp_tor_item_user_delete
                        ,sp_tor_item_cost_delete)
                    SELECT
                        tor_id
                        ,sp_tor_hdr_period_id
                        ,contract_id
                        ,sp_status_hdr_id
                        ,i_forword
                        ,i_backword
                        ,c_comment
                        ,i_step
                        ,i_wait
                        ,d_period_status_date
                        ,d_tor_status_date
                        ,act_cost_id
                        ,act_user_id
                        ,act_date_dt
                        ,i_is_status
                        ,d_interrupteddate
                        ,c_interrupted
                        ,d_tor_before_status_date
                        ,i_contract_status
                        ,d_contract_status_date
                        ,d_contract_before_status_date
                        ,d_sent_date
                        ,sp_check_period_hdr_id
                        ,sp_withdraw_id
                        ,'{$d_date}'
                        ,{$sp_emp_id}
                        ,{$dc_cost_id}
                    FROM sp_tor_item
                    WHERE tor_id = {$sp_tor_id}
                    AND sp_status_hdr_id  {$sp_status_hdr_id}   ;

                    -- ลบitem
                    DELETE FROM sp_tor_item
                    where  tor_id = {$sp_tor_id}
                    and sp_status_hdr_id  {$sp_status_hdr_id};

                    --update item 13
                    --UPDATE sp_tor_item
                    --SET d_sent_date = $DateEdit_tor
                    --WHERE  sp_status_hdr_id = 13 and tor_id =  {$sp_tor_id} ;
                    UPDATE dbo.sp_tor_item set d_sent_date ='{$d_update}'
                    where tor_id =" . sqlInt($data['id'] ?? null) . " and  sp_status_hdr_id = 13 ;

                    --update tor_table
                    UPDATE {$table}
                    SET tor_status_id = ?
                        , i_step=?
                        , i_forword = ?
                        , i_backword = ?
                        , d_tor_status_date =  ?
                        , i_is_register = 0
                        , dc_user_update_id = ?
                        , dc_user_update_cost_id = ?
                        , d_update = ?
                    WHERE {$keyName} = ? ;

                    -- insert table sp_tor_item
                    INSERT INTO dbo.sp_tor_item (
                        tor_id
                        , contract_id
                        , sp_status_hdr_id
                        , i_forword
                        , i_backword
                        , c_comment
                        , i_step
                        , d_tor_status_date
                        , act_user_id
                        , act_cost_id
                        , act_date_dt
                        , d_tor_before_status_date)
                    VALUES (
                        ?
                        , ?
                        , ?
                        , ?
                        , ?
                        , ?
                        , ?
                        , {$d_update_time}
                        , ?
                        , ?
                        , ?
                        , (SELECT d_tor_status_date FROM sp_tor_item WHERE tor_id = " . sqlInt($data["id"] ?? null) . "
                                AND sp_status_hdr_id = (
                                    SELECT CASE WHEN i_entry = 1 THEN
                                                (
                                                    CASE
                                                        WHEN (SELECT tor_type_id FROM sp_tor WHERE tor_id = " . sqlInt($data["id"] ?? null) . ") = 4 THEN 19 --e-bidding
                                                        WHEN (SELECT tor_type_id FROM sp_tor WHERE tor_id = " . sqlInt($data["id"] ?? null) . ") = 3 THEN 12 --คัดเลือก
                                                        WHEN (SELECT tor_type_id FROM sp_tor WHERE tor_id = " . sqlInt($data["id"] ?? null) . ") = 1 THEN 23 --เจาะจง
                                                        WHEN (SELECT tor_type_id FROM sp_tor WHERE tor_id = " . sqlInt($data["id"] ?? null) . ") = 2 THEN 31 --e-market
                                                    END
                                                )
                                            ELSE i_before
                                        END
                                    FROM sp_status_hdr aa
                                    WHERE aa.sp_status_hdr_id = {$arr["sp_status_hdr_id"]})
                                )
                    ) ;



                    ";
        $arrParam[] = $data["id"];
        $stmt = $db->QueryParam($sql, $arrParam);

        $stmt = upPA($data, $arr, $db);
        $stmt2 = upAlert($data, $arr, $db);
        // $stmt3 = upItemsStatus($data, $arr, $db); //else
        break;
    case "EDIT_UPDATE_OVERLAP":
        $arrParam[] = $_SESSION["user_id"];
        $arrParam[] = $_SESSION["dc_cost_id"];
        $arrParam[] = date("Y-m-d H:i:s");
        $arrParam[] = $data["i_is_overlap"];
        $arrParam[] = $data["i_type_bg"];
        $arrParam[] = $data["confirm_overlap"];
        $arrParam[] = $data["id"];

        $arrParam[] = $_SESSION["user_id"];
        $arrParam[] = $_SESSION["dc_cost_id"];
        $arrParam[] = date("Y-m-d H:i:s");
        $arrParam[] = $data["i_overlap"];

        // เลือกเลขใบกันมาพร้อมการยืนยัน -> เก็บไว้ที่สัญญา ตอนออกเลข AP จะใช้ใบกันนี้ให้อัตโนมัติ
        $overlapCode = trim((string) ($_REQUEST["c_overlap_select"] ?? ""));
        $overlapYear = intval($_REQUEST["i_yyyy_overlap_select"] ?? 0);
        $overlapSlot = intval($_REQUEST["overlap_slot"] ?? 1);
        $contractOverlapSql = "";
        if ($overlapCode !== "" && $overlapYear > 0) {
            $contractOverlapSql = $overlapSlot === 2
                ? ", c_overlap2 = ?, i_yyyy_overlap2 = ?"
                : ", c_overlap = ?, i_yyyy_overlap = ?";
            $arrParam[] = $overlapCode;
            $arrParam[] = (string) $overlapYear;
        }
        $arrParam[] = $data["sp_tor_contract_id"];

        $sql = "UPDATE {$table}
                    SET
                        dc_user_update_id = ?
                        , dc_user_update_cost_id = ?
                        , d_update = ?
                        , i_is_overlap = ?
                        , i_type_bg =  ?
                        , confirm_overlap = ?
                    WHERE {$keyName} = ?

                UPDATE sp_tor_contract
                    SET
                        dc_user_update_id = ?
                        , dc_user_update_cost_id = ?
                        , d_update = ?
                        , i_overlap = ?
                        {$contractOverlapSql}
                    WHERE sp_tor_contract_id = ?
                    ";
        $stmt = $db->QueryParam($sql, $arrParam);

        break;
    case "UPDATE_OVERLAP2":
        $arrParam[] = $data["c_name"] ?? NULL;
        $arrParam[] = $data["i_year"] ?? NULL;
        $arrParam[] = $data["dc_expense_budget_type_id"] ?? NULL;
        $arrParam[] = $data["po_expense_id"] ?? null;
        $arrParam[] = $data["dc_cost_id"] ?? null;
        $arrParam[] = $data["dc_cost2_id"] ?? null;
        $arrParam[] = $data["d_tor_date"] ?? null;
        $arrParam[] = $data["tor_type_id"] ?? null;
        $arrParam[] = $data["d_doc_ref"] ?? null;
        $arrParam[] = $data["dc_department_id"] ?? NULL;
        $arrParam[] = $data["c_comment"] ?? NULL;
        $arrParam[] = !empty($data["f_total_amt"]) ? str_replace(',', '', $data["f_total_amt"]) : 0;
        $arrParam[] = $data["dc_user_update_id"];
        $arrParam[] = $data["dc_user_update_cost_id"];
        $arrParam[] = $data["d_update"];
        $arrParam[] = $data["i_is_overlap"];
        $arrParam[] = $data["i_type_bg"];
        $arrParam[] = $data["confirm_overlap"];
        $arrParam[] = $data["id"];

        $arrParam[] = $data["dc_user_update_id"];
        $arrParam[] = $data["dc_user_update_cost_id"];
        $arrParam[] = $data["d_update"];
        $arrParam[] = $data["sp_tor_contract_id"];

        $sql = "UPDATE {$table}
                    SET
                        c_name = ?
                        , i_yyyy = ?
                        , dc_expense_budget_type_id = ?
                        , po_expense_id = ?
                        , dc_cost_id = ?
                        , dc_cost2_id = ?
                        , d_tor_date =  ?
                        , tor_type_id = ?
                        ,  d_doc_ref = ?
                        , dc_department_id = ?
                        , c_comment = ?
                        , f_total_amt = ?
                        , dc_user_update_id = ?
                        , dc_user_update_cost_id = ?
                        , d_update = ?
                        , i_is_overlap = ?
                        , i_type_bg =  ?
                        , confirm_overlap = ?
                    WHERE {$keyName} = ?

                UPDATE sp_tor_contract
                    SET
                        dc_user_update_id = ?
                        , dc_user_update_cost_id = ?
                        , d_update = ?
                        , i_overlap = 3
                    WHERE sp_tor_contract_id = ?





                    ";
        // $arrParam[] = $data["id"];
        // /******echo sql******/
        // $sql = (@$sqlMain) ? $sqlMain : $sql;
        // $arr = (@$arrParam) ? $arrParam : ((@$arrValue) ? $arrValue : array());
        // $sql = str_replace('?', '#-#', $sql);
        // foreach ($arr as $fld => $value) {
        //  $sql = preg_replace('/#-#/', "'" . $value . "'", $sql, 1);
        // }
        // echo $sql; exit;
        /*         * ***************** */
        $stmt = $db->QueryParam($sql, $arrParam);

        //        print_r($data);
        //        exit();
        break;
    case "UPDATE_OVERLAP":
        // $arrParam[] = $data["c_name"] ?? NULL;
        $arrParam[] = $data["i_year"] ?? NULL;
        // $arrParam[] = $data["dc_expense_budget_type_id"] ?? NULL;
        // $arrParam[] = $data["po_expense_id"] ?? null;
        // $arrParam[] = $data["dc_cost_id"] ?? null;
        // $arrParam[] = $data["dc_cost2_id"] ?? null;
        // $arrParam[] = $data["d_tor_date"] ?? null;
        // $arrParam[] = $data["tor_type_id"] ?? null;
        // $arrParam[] = $data["d_doc_ref"] ?? null;
        // $arrParam[] = $data["dc_department_id"] ?? NULL;
        // $arrParam[] = $data["c_comment"] ?? NULL;
        // $arrParam[] = !empty($data["f_total_amt"]) ? str_replace(',', '', $data["f_total_amt"]) : 0;
        $arrParam[] = $_SESSION["user_id"];
        $arrParam[] = $_SESSION["dc_cost_id"];
        $arrParam[] = date("Y-m-d H:i:s");
        $arrParam[] = $data["i_is_overlap"];
        $arrParam[] = $data["i_type_bg"];
        $arrParam[] = $data["confirm_overlap"];
        $arrParam[] = $data["id"];

        $sql = "UPDATE {$table}
                            SET
                                -- c_name = ?
                                 i_yyyy = ?
                                -- , dc_expense_budget_type_id = ?
                                -- , po_expense_id = ?
                                -- , dc_cost_id = ?
                                -- , dc_cost2_id = ?
                                -- , d_tor_date =  ?
                                -- , tor_type_id = ?
                                -- ,  d_doc_ref = ?
                                --, dc_department_id = ?
                                -- , c_comment = ?
                                -- , f_total_amt = ?
                                , dc_user_update_id = ?
                                , dc_user_update_cost_id = ?
                                , d_update = ?
                                , i_is_overlap = ?
                                , i_type_bg =  ?
                                , confirm_overlap = ?
                            WHERE {$keyName} = ?";
        // $arrParam[] = $data["id"];
        // /******echo sql******/
        // $sql = (@$sqlMain) ? $sqlMain : $sql;
        // $arr = (@$arrParam) ? $arrParam : ((@$arrValue) ? $arrValue : array());
        // $sql = str_replace('?', '#-#', $sql);
        // foreach ($arr as $fld => $value) {
        //  $sql = preg_replace('/#-#/', "'" . $value . "'", $sql, 1);
        // }
        // echo $sql; exit;
        /*         * ***************** */
        $stmt = $db->QueryParam($sql, $arrParam);

        //        print_r($data);
        //        exit();
        break;
    case "UPDATENEXTSTEP":
        // define("IPBOOK", "localhost");
        // แจ้งเตือนผ่านไลน์
        if ($_REQUEST['tor_status_id'] == 10060) {
            $str = "";
            $tor_id = $data["id"];
            $arrValue = array();
            $add_value = array();
            // กันสร้าง sp_tor_dtl ซ้ำ กรณีผ่านรายการจาก 10060 มากกว่า 1 ครั้ง (เช่น ถอยรายการแล้วผ่านใหม่)
            $hasDtl = $db->GetDataBySQL("SELECT COUNT(*) FROM sp_tor_dtl WHERE sp_tor_id = ?", array($tor_id));
            $pr_id = $db->GetDataBySQL("SELECT
                tor_id
                ,24 as dc_unit_type_id
                , c_name
                ,1 as i_qty
                ,dc_expense_budget_type_id
                ,dc_expense_budget_type2_id
                ,dc_expense_budget_type3_id
                ,bg_reserve_money1_id
                ,bg_reserve_money2_id
                ,bg_reserve_money3_id
                ,i_pr_type1
                ,i_pr_type2
                ,i_pr_type3
                ,po_expense_id
                ,i_hire_type
                ,i_product_type
                ,isnull(i_is_inv,0) as i_is_inv
                ,f_type_amt as pr_type_amt
                ,f_type_amt
                ,f_type2_amt
                ,f_type3_amt
                , dc_user_create_id
                ,dc_user_create_cost_id
                ,CONVERT(varchar,GETDATE(),120)  as d_create
                ,dc_user_update_id
                ,dc_user_update_cost_id
                ,dc_user_update_department_id
                ,CONVERT(varchar,GETDATE(),120) as  d_update
                FROM dbo.sp_tor a  WHERE a.tor_id=?", array($tor_id));
            // ผ่านรายการจาก 10060 ซ้ำ (ถอยกลับมาจัดสรรใหม่ ยกเลิกจองแล้วจองใหม่): ไม่สร้าง sp_tor_dtl ซ้ำ
            // แต่อัปเดตยอด/เลขจอง/แหล่งเงินของรายการที่ระบบสร้างไว้ (1 รายการต่อ 1 การใช้เงิน) ให้ตรงหัว PR
            // ไม่งั้นรายการยังเป็นยอดเดิมและชี้เลขจองที่ยกเลิกไปแล้ว
            if ($hasDtl && intval($hasDtl) === intval($data["i_amount_bg"] ?? 0)) {
                $dtlStmt = $db->QueryParam("SELECT sp_tor_dtl_id FROM sp_tor_dtl WHERE sp_tor_id = ? ORDER BY sp_tor_dtl_id", array($tor_id));
                $dtlIds = array();
                while ($dtlRow = $db->Fetch($dtlStmt)) {
                    $dtlIds[] = $dtlRow["sp_tor_dtl_id"];
                }
                foreach ($dtlIds as $i => $dtlId) {
                    $x = $i + 1;
                    $key = $x == 1 ? null : $x;
                    $amt = $pr_id["f_type{$key}_amt"] ?? null;
                    $reserveId = $pr_id["bg_reserve_money{$x}_id"] ?? null;
                    if ($amt === null || $amt === "" || empty($reserveId)) {
                        continue;
                    }
                    $db->QueryParam(
                        "UPDATE sp_tor_dtl
                            SET f_unit_price = ?, f_net_total_price = ?, bg_reserve_money_id = ?,
                                dc_bg_budget_type_id = ?, i_pr_type1 = ?, d_update = GETDATE()
                          WHERE sp_tor_dtl_id = ? AND sp_tor_id = ? AND ISNULL(i_qty, 1) = 1",
                        array($amt, $amt, $reserveId, $pr_id["dc_expense_budget_type{$key}_id"] ?? null,
                            $pr_id["i_pr_type$x"] ?? null, $dtlId, $tor_id)
                    );
                }
            }
            $str = "";
            $add_value = "";
            for ($x = 1; !$hasDtl && $x <= $data["i_amount_bg"]; $x++) {

                $key = $x == 1 ? null : $x;
                $str = "   select
                        '{$pr_id["tor_id"]}'
                        , '{$pr_id["dc_unit_type_id"]}'
                        , '{$pr_id["c_name"]}'
                        , '{$pr_id["i_qty"]}'
                        , '{$pr_id["dc_expense_budget_type{$key}_id"]}'
                        , '{$pr_id["bg_reserve_money{$x}_id"]}'
                        , '{$pr_id["i_pr_type$x"]}'
                        , '{$pr_id["po_expense_id"]}'
                        , '{$pr_id["i_hire_type"]}'
                        , '{$pr_id["i_product_type"]}'
                        , '{$pr_id["i_is_inv"]}'
                        , '{$pr_id["f_type{$key}_amt"]}'
                        , '{$pr_id["f_type{$key}_amt"]}'
                        , '{$pr_id["dc_user_create_id"]}'
                        , '{$pr_id["dc_user_create_cost_id"]}'
                        , '{$pr_id["d_create"]}'
                        , '{$pr_id["dc_user_update_id"]}'
                        , '{$pr_id["dc_user_update_cost_id"]}'
                        , '{$pr_id["dc_user_update_department_id"]}'
                        , '{$pr_id["d_update"]}'
                        from sp_tor where tor_id = {$tor_id}   ";
                // echo $str;
                $add_value = substr($str, 1);

                $sql = "INSERT INTO  sp_tor_dtl  (
                    sp_tor_id
                    ,dc_unit_type_id
                    ,c_name
                    ,i_qty
                    ,dc_bg_budget_type_id
                    ,bg_reserve_money_id
                    ,i_pr_type1
                    ,po_expense_id
                    ,i_hire_type
                    ,i_product_type
                    ,i_is_inv
                    ,f_unit_price
                    ,f_net_total_price
                    ,dc_user_create_id
                    ,dc_user_create_cost_id
                    ,d_create
                    ,dc_user_update_id
                    ,dc_user_update_cost_id
                    ,dc_user_update_department_id
                    ,d_update
                    )
                    {$add_value} ;
                    ";
                $para = $db->QueryParam($sql, array($tor_id));
                $ss_id = $db->Fetch($para);
                unset($add_value);
                unset($arrValue);
            }
        }
        $i_edit = $_REQUEST['i_edit'] ?? null; //1 ทางแยก 2 ทางร่วม
        $i_entrance = $_REQUEST['i_entrance'] ?? null; //1 ทางแยก 2 ทางร่วม
        $tor_type_id = sqlIdSafe($_REQUEST['tor_type_id'] ?? null); // วิธีการดำเนินงาน
        $i_is_more = $_REQUEST['i_is_more'] ?? null; //
        $i_more = ($i_is_more == 1) ? 2 : 1; //เจาะจง 2 i_is_more = 1 มากว่า 5 แสน i_seq ในค่า config
        $case = 0;
        // NMU_ERP.dbo.sp_tor_pa_item  upPA
        if ($i_entrance == 1) { //  เมนูตรวจสอบเอกสาร post +1
            $arr = $db->GetDataBySQL("SELECT TOP 1 i_entrance, c_code,i_seq,sp_status_hdr_id FROM dbo.sp_status_hdr WHERE i_entrance=2 AND i_seq=1 AND sp_type_status_id=?", array($tor_type_id));
        } else if ($i_entrance == 2) { // แสดง TOR ไปตามวิธีดำเนินงาน
            if ($tor_type_id == 1) { //เจาะจง
                if ($i_more == 1) { // มากว่า 500000
                    $case = 1;
                    $arr = $db->GetDataBySQL("SELECT TOP 1 i_entrance, c_code,i_seq,sp_status_hdr_id FROM dbo.sp_status_hdr WHERE i_entrance=3 AND i_seq=2 AND sp_type_status_id=?", array($tor_type_id));
                } else { //เจาะจง แบบ 2
                    $case = 2;
                    $arr = $db->GetDataBySQL("SELECT TOP 1 i_entrance, c_code,i_seq,sp_status_hdr_id FROM dbo.sp_status_hdr WHERE i_entrance=3 AND i_seq=3 AND sp_type_status_id=?", array($tor_type_id));
                }
            } else { //e-bidding or คัดเลือก
                $case = 3;
                $arr = $db->GetDataBySQL("SELECT TOP 1 i_entrance, c_code,i_seq,sp_status_hdr_id FROM dbo.sp_status_hdr WHERE i_entrance=3 AND i_seq=2 AND sp_type_status_id=?", array($tor_type_id));
            }
        } else if ($i_entrance == 3) { // แสดง TOR ไปตามวิธีดำเนินงาน
            $arr = $db->GetDataBySQL("SELECT TOP 1 i_seq,sp_status_hdr_id FROM dbo.sp_status_hdr WHERE c_code=?", array($data["menuCode"]));
        } else {
            $arr = $db->GetDataBySQL("SELECT TOP 1 i_seq,sp_status_hdr_id FROM dbo.sp_status_hdr WHERE c_code=?", array($data["menuCode"]));
        }
        if ($data['i_backword'] ?? null) {
            $data["typeItems"] = 4;
            $i_register = 0;
            if ($data['menuback'] == 3) { // ให้รายการอยู่ขึ้นสถานะแก้ไข
                $i_edit = 3; //บันทึก 13, 24 เห็น
                $arr["i_seq"] = 3;
            } else if ($data['menuback'] == 2) {
                $i_edit = 2; //บันทึก 13, 24 , 25 เห็น
                $arr["i_seq"] = 2;
            } else if ($data['menuback'] == 1) {
                $i_edit = 4; //บันทึก 13  , 25 เห็น
                $arr["i_seq"] = 1;
            } else if ($data['menuback'] == 5) {
                $i_register = 1;
                $i_edit = 5; //บันทึก 13  , 25 เห็น
                $arr["i_seq"] = 4;
            } else if ($data['menuback'] == 6) {
                $i_register = 1;
                $i_edit = 6; //บันทึก 13  , 25 เห็น
                $arr["i_seq"] = 4;
            } else if ($data['menuback'] == 4) {
                $i_edit = 5; //
                $arr["i_seq"] = 5;
                $i_register = 1;
            }

            $arrParam[] = $i_edit;
            $arrParam[] = $arr['sp_status_hdr_id'];

            $arrParam[] = $arr["i_seq"];
            $arrParam[] = $data["c_comment"];
            $arrParam[] = 0;
            $arrParam[] = 1;
            $arrParam[] = $data["d_update"];
            $arrParam[] = $data["dc_user_update_id"];
            $arrParam[] = $data["dc_user_update_cost_id"];
            $arrParam[] = $data["d_update"];
            $sql = "UPDATE {$table} SET i_edit = ?
                    , i_menu_edit=?
                    , i_step=?
                    , c_comment=?
                    , i_forword = ? , i_backword = ?
                    , d_tor_status_date =?
                    , i_is_register = {$i_register}
                    , dc_user_update_id = ?
                    , dc_user_update_cost_id = ?
                    , d_update = ?
                WHERE {$keyName} = ?;";
            $arrParam[] = $data["id"];
        } else {
            //=====================================================================
            $i_type_bg = $_REQUEST['i_type_bg'] ?? null;
            $i_in_advance = $_REQUEST['i_in_advance'] ?? null;
            if ($i_type_bg == 5 && $_REQUEST['tor_status_id'] == 13) {
                $arrParam[] = 10051;
            } else {
                $arrParam[] = $arr["sp_status_hdr_id"];
            }
            $arrParam[] = $i_in_advance;
            $arrParam[] = $arr["i_seq"];
            $arrParam[] = 1;
            $arrParam[] = 0;
            $arrParam[] = $data["d_update"];
            $arrParam[] = $data["dc_user_update_id"];
            $arrParam[] = $data["dc_user_update_cost_id"];
            $arrParam[] = $data["d_update"];
            $sql = "UPDATE {$table}
                SET tor_status_id = ?
                    , i_in_advance = ?
                    , i_step=?
                    , i_forword = ?
                    , i_backword = ?
                    , d_tor_status_date=?
                    , i_is_register = 0
                    , dc_user_update_id = ?
                    , dc_user_update_cost_id = ?
                    , d_update = ?
                WHERE {$keyName} = ?;";
            $arrParam[] = $data["id"];
        }


        if ($arr["sp_status_hdr_id"] == 21) { // st0009
            $d_update = date("Y-m-d H:i:s");
            $sql .= "
            UPDATE sp_tor_contract
            SET  i_contract_status = 1, d_update = '{$d_update}'
            WHERE sp_tor_id = " . sqlInt($data["id"] ?? null) . ";

                DECLARE @sp_tor_contract_id int;
                SET @sp_tor_contract_id = " . sqlInt($data["id"] ?? null) . "

                SET NOCOUNT ON
                INSERT INTO sp_tor_item (
                    contract_id
                    ,tor_id
                    ,i_contract_status
                    ,d_contract_before_status_date
                    ,d_contract_status_date
                    ,act_date_dt
                    ,sp_status_hdr_id
                ) VALUES (
                    @sp_tor_contract_id
                    ,(select sp_tor_id from sp_tor_contract where sp_tor_contract_id = @sp_tor_contract_id)
                    ,(select i_contract_status from sp_tor_contract where sp_tor_contract_id = @sp_tor_contract_id)
					,(
						select
							CASE
								WHEN i_contract_status = 1 THEN (select d_tor_status_date from sp_tor_item where sp_status_hdr_id = 20 and tor_id = (select sp_tor_id from sp_tor_contract where sp_tor_contract_id = @sp_tor_contract_id))
								WHEN i_contract_status = 2 THEN (select d_contract_status_date from sp_tor_item where i_contract_status = 1 and contract_id = @sp_tor_contract_id)
								WHEN i_contract_status = 33 THEN (select d_contract_status_date from sp_tor_item where i_contract_status = 2 and contract_id = @sp_tor_contract_id)
								WHEN i_contract_status = 4 THEN (select d_contract_status_date from sp_tor_item where i_contract_status = 4 and contract_id = @sp_tor_contract_id)
							END
						from sp_tor_contract where sp_tor_contract_id = @sp_tor_contract_id
					)
                    ,(select d_update from sp_tor_contract where sp_tor_contract_id = @sp_tor_contract_id)
                    ,(select d_update from sp_tor_contract where sp_tor_contract_id = @sp_tor_contract_id)
                    ,0
                );
            ";
        }

        $stmt = $db->QueryParam($sql, $arrParam);
        $type = $data["typeItems"] ?? null;
        if ($stmt) {
            if ($type == 1) { //alert
                $stmt2 = upAlert($data, $arr, $db);
                $stmt3 = upItemsStatus($data, $arr, $db); //else
            } else if ($type == 2) { //pa
                $stmt2 = upPA($data, $arr, $db);
                $stmt3 = upItemsStatus($data, $arr, $db); //else
            } else if ($type == 3) { // all
                $stmt = upPA($data, $arr, $db);
                $stmt2 = upAlert($data, $arr, $db);
                $stmt3 = upItemsStatus($data, $arr, $db); //else
            } else if ($type == 4) { //การมอบหมายให้ฝ่ายงาน
                $stmt2 = upItemsStatus($data, $arr, $db); //else
            } else {
                $stmt = upPA($data, $arr, $db);
                $stmt2 = upAlert($data, $arr, $db);
                $stmt3 = upItemsStatus($data, $arr, $db); //else
            }
        }

        //    echo $sql;
        //    echo "<br>";
        //    echo $type;
        //    print_r($stmt);
        //    exit();
        break;
    case "UPSTATUS":
        $arr = $db->GetDataBySQL("SELECT TOP 1 i_seq,sp_status_hdr_id FROM dbo.sp_status_hdr WHERE c_code=?", array($data["menuCode"]));
        //=====================================================================
        $i_backword = $data["i_backword"] ?? null;
        $arrParam[] = $arr["sp_status_hdr_id"];
        $arrParam[] = $arr["i_seq"] ?? null;
        $arrParam[] = ($i_backword == null) ? 1 : 0;
        $arrParam[] = (@$data["i_backword"] != null) ? 1 : 0;
        $arrParam[] = $data["d_update"];
        $arrParam[] = $data["dc_user_update_id"];
        $arrParam[] = $data["dc_user_update_cost_id"];
        $arrParam[] = $data["d_update"];
        $sql = "UPDATE {$table}
                SET  tor_status_id = ?
                    , i_step = ?
                    , i_forword = ? , i_backword = ?
                    , d_tor_status_date=?
                    , dc_user_update_id = ?
                    , dc_user_update_cost_id = ?
                    , d_update = ?
                WHERE {$keyName} = ?";
        $arrParam[] = $data["id"];
        $stmt = $db->QueryParam($sql, $arrParam);
        if ($stmt) {
            $stmt2 = upItemsStatus($data, $arr, $db);
        }
        break;
    case "UPDATENEXTSTEP_PR":
        $arr = $db->GetDataBySQL("SELECT TOP 1 i_seq,sp_status_hdr_id FROM dbo.sp_status_hdr WHERE c_code=?", array($data["menuCode"]));
        //=====================================================================
        $i_backword = $data["i_backword"] ?? null;
        $arrParam[] = $arr["sp_status_hdr_id"];
        $arrParam[] = $arr["i_seq"] ?? null;
        $arrParam[] = ($i_backword == null) ? 1 : 0;
        $arrParam[] = (@$data["i_backword"] != null) ? 1 : 0;
        $arrParam[] = $data["d_update"];
        $arrParam[] = $data["dc_user_update_id"];
        $arrParam[] = $data["dc_user_update_cost_id"];
        $arrParam[] = $data["d_update"];
        $sql = "UPDATE {$table}
                    SET  tor_status_id = ?
                        , i_step = ?
                        , i_forword = ? , i_backword = ?
                        , d_tor_status_date=?
                        , dc_user_update_id = ?
                        , dc_user_update_cost_id = ?
                        , d_update = ?
                    WHERE {$keyName} = ?";
        $arrParam[] = $data["id"];
        $stmt = $db->QueryParam($sql, $arrParam);
        if ($stmt) {
            $stmt2 = upItemsStatus($data, $arr, $db);
        }
        break;
    case "UPSTATUS_CONTRACT":

        function notificationQueque($id) {
            global $db;
            $rs = $db->GetDataBySQL("select b.sp_tor_hdr_period_id
                                            ,a.sp_tor_contract_id
                                            ,a.c_code
                                            ,a.c_name
                                            ,a.c_doc_ref
                                            ,CONVERT(VARCHAR, a.d_po_date, 120) AS d_po_date
                                            ,CONVERT(VARCHAR, a.d_due_date, 120) AS d_due_date
                                            ,b.i_alert
                                            ,a.i_delivery
                                            ,a.i_status
                                            ,a.i_enabled
                                           from sp_tor_contract a
                                           inner join sp_tor_hdr_period b on b.sp_tor_contract_id=a.sp_tor_contract_id and b.i_is_last=1
                                           where a.sp_tor_contract_id=?", array($id));

            // สัญญาที่ไม่ได้กำหนดงวดสุดท้ายจะไม่มีข้อมูลจาก INNER JOIN
            // ไม่ต้องสร้างคิวแจ้งเตือน แต่ให้กระบวนการเปลี่ยนสถานะสัญญาทำงานต่อได้
            if (!is_array($rs) || empty($rs)) {
                return true;
            }

            $sqlInsert = "insert into [dbo].[sp_alert_queque]
                          (ref_id, c_name, c_detail, i_is_start, due_date, i_before, user_id, sp_emp_id, i_is_status)
                          values (?, ?, ?, 0, ?, ?, ?, ?, null)";
            $params = array(
                $id,
                $rs["c_doc_ref"] ?? "",
                trim(($rs["c_code"] ?? "") . " " . ($rs["c_name"] ?? "")),
                $rs["d_due_date"] ?? null,
                intval($rs["i_alert"] ?? 0),
                intval($_SESSION["user_id"] ?? 0),
                intval($_SESSION["sp_emp_id"] ?? 0)
            );

            /*
              1 ,30014,2 ซื้อซอฟแวร์ Qlik sense	64/กกกว	0	2021-12-16	5	60048	17	1
             *  */
            $stmt = $db->QueryParam($sqlInsert, $params);

            return $stmt;
        }

        function processContractPA($id) {
            return true;
        }

        $id = sqlIdSafe($_REQUEST["id"] ?? null);
        require_once __DIR__ . '/contractDeliveryGuard.php';
        try {
            $re_id = ensureContractDeliveryHeader($db, $id, $_SESSION);
            $id = (int) $id;
        } catch (RuntimeException $error) {
            $db->RollBackTran();
            echo json_encode(array('success' => false, 'reval' => 1, 'msg' => $error->getMessage()), JSON_UNESCAPED_UNICODE);
            exit;
        }

        $fs = $db->GetDataBySQL("select a.i_purchase,a.i_type_contract "
                . " from dbo.sp_tor a"
                . " inner join dbo.sp_tor_contract b on b.sp_tor_id = a.tor_id"
                . " where b.sp_tor_contract_id = ?", array($id));
        //process แจ้งเตือนใกล้หมดสัญญา
        if (is_array($fs) && intval($fs['i_purchase'] ?? 0) == 1 && intval($fs['i_type_contract'] ?? 0) == 3) {

        } else {
            // สร้างคิวเมื่อมีงวดสุดท้าย; หากไม่มีให้ข้ามโดยไม่หยุดการเปลี่ยนสถานะ
            $notif = notificationQueque($id);
        }
        //process PA
        $pa = processContractPA($id);
        $d_update = date("Y-m-d H:i:s");
        $sql = "UPDATE dbo.sp_tor_contract
                SET  i_contract_status = 2 , d_update = '{$d_update}'
                WHERE sp_tor_contract_id = {$id};

                DECLARE @sp_tor_contract_id int;
                SET @sp_tor_contract_id = {$id}

                SET NOCOUNT ON
                INSERT INTO sp_tor_item (
                    contract_id
                    ,tor_id
                    ,i_contract_status
                    ,d_contract_before_status_date
                    ,d_contract_status_date
                    ,act_date_dt
                    ,sp_status_hdr_id
                ) VALUES (
                    @sp_tor_contract_id
                    ,(select sp_tor_id from sp_tor_contract where sp_tor_contract_id = @sp_tor_contract_id)
                    ,(select i_contract_status from sp_tor_contract where sp_tor_contract_id = @sp_tor_contract_id)
					,(
						select
							CASE
								WHEN i_contract_status = 1 THEN (select d_tor_status_date from sp_tor_item where sp_status_hdr_id = 20 and tor_id = (select sp_tor_id from sp_tor_contract where sp_tor_contract_id = @sp_tor_contract_id))
								WHEN i_contract_status = 2 THEN (select d_contract_status_date from sp_tor_item where i_contract_status = 1 and contract_id = @sp_tor_contract_id)
								WHEN i_contract_status = 33 THEN (select d_contract_status_date from sp_tor_item where i_contract_status = 2 and contract_id = @sp_tor_contract_id)
								WHEN i_contract_status = 4 THEN (select d_contract_status_date from sp_tor_item where i_contract_status = 4 and contract_id = @sp_tor_contract_id)
							END
						from sp_tor_contract where sp_tor_contract_id = @sp_tor_contract_id
					)
                    ,(select d_update from sp_tor_contract where sp_tor_contract_id = @sp_tor_contract_id)
                    ,(select d_update from sp_tor_contract where sp_tor_contract_id = @sp_tor_contract_id)
                    ,0
                );
                ";

        $stmt = $db->QueryParam($sql, array());
        break;
    case "UPSTATUS_PO":
        $sql = "UPDATE sp_po_hdr
            SET  i_is_status = 2
            WHERE sp_po_id = " . sqlInt($_REQUEST["id"]) . ";";
        $stmt = $db->QueryParam($sql, array());
        break;

    case "UPSTATUS_PO_HDR":
        $sql = "UPDATE sp_tor_contract
            SET  i_contract_status = 3
            WHERE sp_tor_contract_id = " . sqlInt($_REQUEST["id"]) . ";

            UPDATE sp_po_hdr
            SET  i_is_status = 1
            WHERE i_is_po = 1 and sp_tor_contract_id = " . sqlInt($_REQUEST["id"]) . ";";
        $stmt = $db->QueryParam($sql, array());
        break;
    case "GENCODE":
        $ret_id = $data["id"];
        $code_dc = (string) $c_code_gen;
        $now = str_replace('-', '/', date('Y-m-d'));
        $i_type_year = isset($_REQUEST['i_type_year']) ? (int) $_REQUEST['i_type_year'] : 1;
        if ($i_type_year == 2) {
            $mm_start = $_REQUEST['mm_start'];
            $bcm = date('Y' . $mm_start, strtotime($now . "+543 years"));
        } else {
            $mm_start = null;
            $bcm = date('Ym', strtotime($now . "+543 years"));
        }
        // $bcm = date('Ym', strtotime($now . "+543 years"));
        $arrParam2 = array($code_dc, $bcm, @$data['dc_user_create_id'], @$data['dc_user_create_cost_id'], $ret_id);
        $sql2 = "EXEC SP_GEN_CODE ?,?,?,?,?;";
        $stmt = $db->QueryParam($sql2, $arrParam2);
        $arr_gen_code = $db->Fetch($stmt);
        $c_code = $arr_gen_code["c_code_gen"];
        $ref_id = $arr_gen_code["reference_id"];

        if ($ret_id == $ref_id) {

            $sql3 = "UPDATE {$table} SET c_code=? , i_pr_year = " . sqlInt($_REQUEST['i_yyyy'] ?? 0) . ", i_type_year=?, mm_start=?  WHERE {$keyName} = ?";
            $arrParam3 = array($c_code, $i_type_year, $mm_start, $ret_id);
            $stmt3 = $db->QueryParam($sql3, $arrParam3);
        }

        break;

    case "ADDMAIN":
        print_R($_REQUEST);
        exit();

        break;

    case "ADD":
      try {
        // "เป็น PR ลูกของ..." : ผูก PR ใหม่เข้ากับ PR แม่ที่เลือกจาก popup โดยใช้เลข PR เดียวกัน ไม่ออกเลขใหม่
        // อ่านค่ามาก่อนตั้งแต่ต้น case เพื่อใช้เป็นค่า default ให้ field ที่ client (popup แยก PR) ไม่ได้ส่งมา
        $parent_pr_id = !empty($data["parent_id"]) ? intval($data["parent_id"]) : null;
        $parent_c_code = null;
        if ($parent_pr_id) {
            $parentRow = $db->GetDataBySQL("SELECT c_code, sp_type_id, index_receive FROM dbo.sp_tor WHERE tor_id = ?", array($parent_pr_id));
            $parent_c_code = $parentRow['c_code'] ?? null;
            if (!isset($data['sp_type_id']) || $data['sp_type_id'] === '' || $data['sp_type_id'] === null) {
                $data['sp_type_id'] = $parentRow['sp_type_id'] ?? null;
            }
            if (!isset($data['index_receive']) || $data['index_receive'] === '' || $data['index_receive'] === null) {
                $data['index_receive'] = $parentRow['index_receive'] ?? null;
            }
        }

        // client (popup แยก PR) ไม่ได้ส่ง field เหล่านี้มา ใช้ค่าจาก session ปัจจุบันแทน
        $data['dc_user_create_id'] = $data['dc_user_create_id'] ?? ($_SESSION['user_id'] ?? null);
        $data['dc_user_create_cost_id'] = $data['dc_user_create_cost_id'] ?? ($_SESSION['dc_cost_id'] ?? null);
        $data['d_create'] = $data['d_create'] ?? date("Y-m-d H:i:s");
        $data['dc_user_update_id'] = $data['dc_user_update_id'] ?? ($_SESSION['user_id'] ?? null);
        $data['dc_user_update_cost_id'] = $data['dc_user_update_cost_id'] ?? ($_SESSION['dc_cost_id'] ?? null);
        $data['d_update'] = $data['d_update'] ?? date("Y-m-d H:i:s");

        $arrParam = array();
        $arrParam[] = $data["c_name"] ?? null;

        if ($data["id"] > 0) {
            $arrParam[] = null;
            $arrParam[] = null;
        } else {
            $arrParam[] = $data["d_tor_date"] ?? null;
            $arrParam[] = $data["d_doc_date"] ? $date->bc_to_ad($data["d_doc_date"]) : null;
        }


        $arrParam[] = $data["po_expense_id"] ?? null;
        //  $arrParam[] = $data["po_creditor_id"];
        $arrParam[] = $data["dc_expense_budget_type_id"] ?? null;
        // $arrParam[] = $data["bg_budget_dtl_project_id"];
        // if (@$data["i_is_rename"] == 1) {
        //     $arrParam[] = $data["c_budget_dtl_project"];
        // } else {
        //     $arrParam[] = $data["c_budget_dtl_project_id"];
        // }
        //  $arrParam[] = $data["dc_department_id"];TOR210600013
        $arrParam[] = $data["dc_cost_id"] ?? null;
        $arrParam[] = $data["dc_cost2_id"] ?? null;
        $arrParam[] = $data["dc_sub_cost_id"] ?? null;
        $arrParam[] = $data["tag"] ?? null;
        $arrParam[] = (($data["txtsub_cost"] ?? null) == "*ถ้ามี" ? null : ($data["txtsub_cost"] ?? null));
        $arrParam[] = (($f_total_amt >= 500000) ? 1 : 0);
        $arrParam[] = @$data["i_is_rename"] ?? null;

        //        $arrParam[] = $data["d_doc_ref"] ?? null;
        if ($data["id"] > 0) {
            $arrParam[] = null;
        } else {
            $arrParam[] = $data["d_doc_ref"] ?? null;
        }
        $arrParam[] = $f_total_amt;
        $arrParam[] = $f_total_amt;
        $arrParam[] = $data["i_purchase"];
        if ($data['i_purchase'] == 1) {

            $arrParam[] = 1; //i_hire_type
            $arrParam[] = $data["i_product_type"];
            $arrParam[] = @$data["i_is_inv"];
            $arrParam[] = @$data["i_type_fix_rate"];
        } else if ($data['i_purchase'] == 2) {

            $arrParam[] = $data["i_hire_type"];
            if ($_REQUEST["i_hire_type"] == 1) {
                $arrParam[] = $data["i_product_type"];
                $arrParam[] = @$data["i_is_inv"];
                $arrParam[] = null;
            } else {
                $arrParam[] = null;
                $arrParam[] = null;
                $arrParam[] = null;
            }
        } else if ($data['i_purchase'] == 3) {
            $arrParam[] = null;
            $arrParam[] = null;
            $arrParam[] = null;
            $arrParam[] = null;
        }
        $arrParam[] = $data["tor_type_id"];
        $arrParam[] = $data["i_yyyy"];

        $arrParam[] = $data["i_type_bg"];
        $arrParam[] = prNoneFixValue($data["i_type_bg"], $data["i_none_fix"] ?? 0);
        $arrParam[] = $data["sp_type_id"];
        $arrParam[] = $data["i_enabled"];
        $arrParam[] = $_SESSION['dc_department_id'];
        $arrParam[] = $_SESSION['dc_department_id'];
        $arrParam[] = $data["dc_user_create_id"];
        $arrParam[] = $data["dc_user_create_cost_id"];
        $arrParam[] = $data["d_create"];
        $arrParam[] = $data["dc_user_update_id"];
        $arrParam[] = $data["dc_user_update_cost_id"];
        $arrParam[] = $data["d_update"];
        $arrParam[] = $data["index_receive"];
        $arrParam[] = isset($data["i_type_year"]) ? intval($data["i_type_year"]) : null;
        $arrParam[] = ($data["i_type_year"] ?? null) == 2 ? ($data["mm_start"] ?? null) : null;

        $arrParam[] = $parent_c_code;
        $arrParam[] = $parent_pr_id;
        $arrParam[] = $data["sp_emp_id"] ?? null;
        // PR ลูก (parent_id ตั้ง) ต้องเริ่มที่ขั้นตอนเดียวกับ PR แม่ ไม่งั้นจะไม่ขึ้นในหน้าค้นหา/รายการของเมนูปัจจุบัน
        $arrParam[] = $data["tor_status_id"] ?? null;
        $arrParam[] = isset($data["i_step"]) ? intval($data["i_step"]) : null;
        $arrParam[] = isset($data["i_forword"]) ? intval($data["i_forword"]) : null;
        $arrParam[] = isset($data["i_backword"]) ? intval($data["i_backword"]) : null;
        $arrParam[] = $data["dc_department_id"] ?? null; // สายงาน เกาะจาก PR แม่

        $sql = "SET NOCOUNT ON
        INSERT INTO {$table} (c_name
            , d_tor_date
            , d_doc_date
                        , po_expense_id
                        --, po_creditor_id
                        , dc_expense_budget_type_id
                        --, bg_budget_dtl_project_id
                        --, c_budget_dtl_project
                        -- , dc_department_id
                        , dc_cost_id
                        , dc_cost2_id
                        , dc_sub_cost_id
                        , tag
                        , txtsub_cost
                        , i_is_more
                        , i_is_rename
                        , d_doc_ref
                        , f_total_amt
                        , f_type_amt
                        , i_purchase
                        , i_hire_type
                        , i_product_type
                        , i_is_inv
                        , i_type_fix_rate
                        , tor_type_id
                        , i_yyyy
                        , i_type_bg
                        , i_none_fix
                        , sp_type_id
                        , i_enabled
                        , dc_user_create_department_id , dc_user_update_department_id
                        , dc_user_create_id, dc_user_create_cost_id, d_create
                        , dc_user_update_id, dc_user_update_cost_id, d_update
                        , index_receive
                        , i_type_year, mm_start
                        , c_code, parent_id, sp_emp_id
                        , tor_status_id, i_step, i_forword, i_backword
                        , dc_department_id
                        )
                VALUES ( ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?,? ,? ,? ,? ,?, ?,?,?
                        , ?, ?
                        , ? , ?
                        , ?, ?, ?
                        , ?,?,?
                        , ?,?
                        , ?,?,?
                        , ?,?,?,?
                        , ?, ?);
                        SELECT @@IDENTITY as sp_tor_id;";

        $stmt = $db->QueryParam($sql, $arrParam);
        $ss_id = $db->Fetch($stmt);

        if ($data["i_dtl_add"] == 1) {
            // เดิมใช้ INSERT...SELECT (ผสม literal column กับ ? param) แล้วพบว่าทำให้ request 500 แบบเงียบๆ
            // เปลี่ยนมาดึงรายการต้นทางมาก่อน แล้ว insert ทีละแถวด้วย VALUES(...) ล้วนๆ (รูปแบบเดียวกับจุดอื่นในไฟล์นี้ที่ทำงานได้ปกติ)
            $srcDtlCols = "c_name, i_qty, i_used, i_balance, dc_unit_type_id, c_unit, dc_bg_budget_type_id, i_product_type, i_is_inv, po_expense_id, dc_creditor_id, i_hire_type, f_disc_price, f_unit_price, f_total_price, f_net_disc_price, f_net_unit_price, f_net_total_price";
            $selStmt = $db->QueryParam("SELECT {$srcDtlCols} FROM sp_tor_dtl WHERE sp_tor_id = ?", array($data["id"]));
            $srcRows = array();
            while ($srcRow = $db->Fetch($selStmt)) {
                $srcRows[] = $srcRow;
            }

            $dtlInsertCols = array(
                "sp_tor_id", "c_name", "i_qty", "i_used", "i_balance", "dc_unit_type_id", "c_unit",
                "dc_bg_budget_type_id", "i_product_type", "i_is_inv", "po_expense_id", "dc_creditor_id", "i_hire_type",
                "f_disc_price", "f_unit_price", "f_total_price", "f_net_disc_price", "f_net_unit_price", "f_net_total_price",
                "dc_user_create_id", "dc_user_create_cost_id", "d_create", "dc_user_update_id", "dc_user_update_cost_id", "d_update",
            );
            $dtlPlaceholders = implode(",", array_fill(0, count($dtlInsertCols), "?"));
            $sqlDtl = "INSERT INTO sp_tor_dtl (" . implode(",", $dtlInsertCols) . ") VALUES (" . $dtlPlaceholders . ")";

            foreach ($srcRows as $srcRow) {
                $arrParam = array(
                    $ss_id["sp_tor_id"],
                    $srcRow["c_name"], $srcRow["i_qty"], $srcRow["i_used"], $srcRow["i_balance"],
                    $srcRow["dc_unit_type_id"], $srcRow["c_unit"], $srcRow["dc_bg_budget_type_id"],
                    $srcRow["i_product_type"], $srcRow["i_is_inv"], $srcRow["po_expense_id"],
                    $srcRow["dc_creditor_id"], $srcRow["i_hire_type"], $srcRow["f_disc_price"],
                    $srcRow["f_unit_price"], $srcRow["f_total_price"], $srcRow["f_net_disc_price"],
                    $srcRow["f_net_unit_price"], $srcRow["f_net_total_price"],
                    $data["dc_user_create_id"], $data["dc_user_create_cost_id"], $data["d_create"],
                    $data["dc_user_update_id"], $data["dc_user_update_cost_id"], $data["d_update"],
                );
                $stmt = $db->QueryParam($sqlDtl, $arrParam);
            }
        }
      } catch (\Throwable $e) {
          http_response_code(200);
          echo json_encode([
              "success" => false,
              "reval" => 1,
              "msg" => "ADD exception: " . $e->getMessage() . " @ " . $e->getFile() . ":" . $e->getLine(),
          ]);
          exit;
      }

        break;
    /* menu 1 */
    case "UPDATE":

        // ============== //

        unset($arrParam);
        unset($arrValue);
        // ============== //
        $arrParam = array();
        $arrParam["c_name"] = $data["c_name"] ?? null;
        $arrParam["d_tor_date"] = $data["d_tor_date"];
        $arrParam["d_doc_date"] = $data["d_doc_date"] ? $date->bc_to_ad($data["d_doc_date"]) : null;
        $arrParam["po_expense_id"] = $data["po_expense_id"] ?? null;
        if ($data['i_purchase'] == 1) {

            $arrParam["i_hire_type"] = 1; //i_hire_type
            $arrParam["i_product_type"] = $data["i_product_type"] ?? null;
            $arrParam["i_is_inv"] = @$data["i_is_inv"] ?? null;
            $arrParam["i_type_fix_rate"] = @$data["i_type_fix_rate"] ?? null;
        } else if ($data['i_purchase'] == 2) {

            $arrParam["i_hire_type"] = $data["i_hire_type"];
            if ($_REQUEST["i_hire_type"] == 1) {
                $arrPara["i_product_type"] = $data["i_product_type"] ?? null;
                $arrPara["i_is_inv"] = @$data["i_is_inv"] ?? null;
                $arrParam["i_type_fix_rate"] = null;
            } else {
                $arrParam["i_product_type"] = null;
                $arrParam["i_is_inv"] = null;
                $arrParam["i_type_fix_rate"] = null;
            }
        } else if ($data['i_purchase'] == 3) {
            $arrParam["i_hire_type"] = null;
            $arrParam["i_product_type"] = null;
            $arrParam["i_is_inv"] = null;
            $arrParam["i_type_fix_rate"] = null;
        }
        $arrParam["po_creditor_id"] = @$data["po_creditor_id"];
        $arrParam["dc_expense_budget_type_id"] = $data["dc_expense_budget_type_id"];

        if ($data["tor_type_id"] == 2) {
            $arrParam["dc_department_id"] = $data["dc_department_id"] ?? null;
        }
        //test
        $arrParam["dc_cost2_id"] = $data["dc_cost2_id"];
        $arrParam["dc_sub_cost_id"] = $data["dc_sub_cost_id"] ?? null;
        $arrParam["tag"] = $data["tag"];
        $arrParam["i_type_bg"] = $data["i_type_bg"];
        $arrParam["i_none_fix"] = prNoneFixValue($data["i_type_bg"], $data["i_none_fix"] ?? 0);
        $arrParam["txtsub_cost"] = ($data["txtsub_cost"] == "*ถ้ามี" ? "" : $data["txtsub_cost"]);
        $arrParam["i_is_more"] = (($f_total_amt >= 500000) ? 1 : 0);
        $arrParam["d_doc_ref"] = $data["d_doc_ref"];
        $arrParam["f_total_amt"] = $f_total_amt;
        $arrParam["f_total_amt"] = $f_total_amt;
        $arrParam["i_purchase"] = $data["i_purchase"];
        $arrParam["tor_type_id"] = $data["tor_type_id"];
        $arrParam["i_yyyy"] = $data["i_yyyy"];

        //=====================================================================
        $arrParam["c_comment"] = $data["c_comment"];
        $arrParam["i_type_bg"] = $data["i_type_bg"];
        $arrParam["sp_type_id"] = $data["sp_type_id"];
        //        $arrParam[] = $data["i_enabled"];
        $arrParam["dc_user_update_id"] = $data["dc_user_update_id"];
        $arrParam["dc_user_update_cost_id"] = $data["dc_user_update_cost_id"];
        $arrParam["d_update"] = $data["d_update"];
        $arrParam["index_receive"] = $data["index_receive"];
        $arrParam["i_type_year"] = isset($data["i_type_year"]) ? intval($data["i_type_year"]) : null;
        $arrParam["mm_start"] = ($data["i_type_year"] ?? null) == 2 ? ($data["mm_start"] ?? null) : null;

        foreach ($arrParam as $fld => $value) {
            $arrValue[] = ($value != "") ? $value : null;
            $addField .= ",
                {$fld} = ?";
        }


        $sql = "UPDATE {$table} SET " . substr($addField, 1) . " WHERE {$keyName} = ?";
        $arrValue[] = $data["id"];
        $stmt = $db->QueryParam($sql, $arrValue);
        $id = $data["id"];
        if ($stmt && !prRestoreNoneFixFromParent($db, $id)) $stmt = false;
        if ($stmt && !prSyncNoneFixChildren($db, $id)) $stmt = false;

        // PR ก่อนปีงบประมาณ: ถ้าเดือน/ปีที่เลือกไม่ตรงกับเลข PR เดิม (เช่น PR25690900015 แต่เลือก ต.ค. 2569
        // ในปีงบ 2570) ให้ออกเลขใหม่ต่อจากเลขล่าสุดของ ปี+เดือน นั้น (SP_GEN_CODE ใช้ max+1 ของกลุ่มเดียวกัน)
        if (($data["i_type_year"] ?? null) == 2 && !empty($data["mm_start"]) && !empty($data["i_yyyy"])) {
            $mm_upd = str_pad(strval(intval($data["mm_start"])), 2, "0", STR_PAD_LEFT);
            $yBe_upd = intval($data["i_yyyy"]) + 543; // i_yyyy เป็น ค.ศ. ของปีงบ
            $calYear_upd = (intval($mm_upd) >= 10) ? $yBe_upd - 1 : $yBe_upd; // ต.ค.-ธ.ค. อยู่ปีปฏิทินก่อนปีงบ
            $bcm_upd = $calYear_upd . $mm_upd;
            $curCode_upd = $db->GetDataBySQL("SELECT c_code FROM sp_tor WHERE tor_id = ?", array($data["id"]));
            // ข้าม PR ลูกที่ใช้เลขร่วมกับ PR แม่ (มีมากกว่า 1 แถวใช้ c_code เดียวกัน)
            $shareCnt_upd = $db->GetDataBySQL("SELECT COUNT(*) FROM sp_tor WHERE c_code = ?", array($curCode_upd));
            if ($curCode_upd && substr($curCode_upd, 2, 6) != $bcm_upd && $shareCnt_upd <= 1) {
                $stmtGen_upd = $db->QueryParam("EXEC SP_GEN_CODE ?,?,?,?,?;", array((string) $c_code_gen, $bcm_upd, @$data['dc_user_update_id'], @$data['dc_user_update_cost_id'], $data["id"]));
                $rowGen_upd = $db->Fetch($stmtGen_upd);
                if (!empty($rowGen_upd["c_code_gen"]) && $rowGen_upd["reference_id"] == $data["id"]) {
                    $db->QueryParam("UPDATE {$table} SET c_code = ?, i_pr_year = ? WHERE {$keyName} = ?", array($rowGen_upd["c_code_gen"], $data["i_yyyy"], $data["id"]));
                }
            }
        }

        // ============== //
        $addField = null;
        $addValue = null;
        unset($arrParam);
        unset($arrValue);
        break;
    case "DELETE":
        $sql = "UPDATE {$table} SET i_enabled = 2
                    WHERE {$keyName} = ?";
        $arrParam = array($data["id"]);
        $stmt = $db->QueryParam($sql, $arrParam);
        break;

    case "LIST":
        ###########################################
        $mode = $_REQUEST["mode"] ?? null;
        $filter = $_REQUEST["filter"] ?? null;
        $value = $_REQUEST["value"] ?? null;
        $i_read = $_REQUEST["i_read"] ?? null;

        $root = "data";
        $data = array();

        $limit = $_REQUEST["limit"] ?? null;
        $dir = $_REQUEST["dir"] ?? null;
        $sort = $_REQUEST["sort"] ?? null;
        $start = $_REQUEST["start"] ?? null;

        function get($a) {
            return $a ?? 0;
        }

        if (!get($start)) {
            $start = 0;
        }
        if (!get($limit)) {
            $limit = 20;
        } else {
            $limit = ($limit + $start);
        }
        if (!get($dir)) {
            $dir = "DESC";
        }
        if (!get($sort)) {
            $sort = " s.c_code";
        }
        #################################
        $arrParam = array();
        $arrCountParam = array();
        $con = null;
        $conDtl = null;
        $wh = null;

        $type = $_REQUEST["type"] ?? null;
        $act = $_REQUEST["act"] ?? null;
        $tor_type_show = $_REQUEST['tor_type_show'] ?? null;
        $i_post = $_REQUEST['i_post'] ?? null;

        if ($type == "sp_working_dtl") {
            $tor_status_id = sqlIdSafe($_REQUEST["tor_status_id"] ?? null); // status id
            $i_alarm = $_REQUEST["i_alarm"] ?? null; // status id
            $i_pa = $_REQUEST["i_pa"] ?? null; // status id


            $step = (!empty($tor_status_id)) ? $tor_status_id : 0;
            $addConfDay1 = (!empty($i_alarm)) ? $i_alarm : 0;
            $addConfDay2 = (!empty($i_pa)) ? $i_pa : 0;

            if ($act == "SEARCH") {
                //   $wh .= ($_REQUEST['tor_type_id'] != 0) ? " and a.tor_type_id =" . sqlInt($_REQUEST['tor_type_id']) : "";
                $wh .= ($_REQUEST['c_code'] != "") ? " and a.c_code like '%" . sqlStr($_REQUEST['c_code']) . "%'" : "";
                $wh .= (@$_REQUEST['tag'] != "") ? " and a.tag like '%" . sqlStr(@$_REQUEST['tag']) . "%'" : "";
                $wh .= ($_REQUEST['dc_cost3_id'] != "0") ? " and a.dc_cost2_id like '%" . sqlStr($_REQUEST['dc_cost3_id']) . "%'" : "";
                $wh .= ($_REQUEST['c_name'] != '') ? " and a.c_name like '%" . sqlStr($_REQUEST['c_name']) . "%'" : "";
                $wh .= ($_REQUEST['d_doc_ref'] != '') ? " and a.d_doc_ref like '%" . sqlStr($_REQUEST['d_doc_ref']) . "%'" : "";
                $wh .= " and a.i_enabled =" . sqlInt($_REQUEST['i_enabled']);
                if ($i_post != 0) {
                    if ($i_post == 1) {
                        $wh .= " and tor_status_id is not null";
                    } else {
                        $wh .= " and tor_status_id is null";
                    }
                }
            } else {
                $wh .= ($tor_type_show == true) ? " and tor_status_id is null" : "";
            }


            $arrParam = array();
            $arrCountParam = array();
            $sqlTempTable = "SELECT a.tor_id
                                , a.po_expense_id
                                , a.po_creditor_id
                                , a.dc_expense_budget_type_id
                                , a.bg_budget_dtl_project_id
                                , ISNULL(a.dc_department_id,0) AS dc_department_id
                                , a.dc_cost_id
                                , a.dc_cost2_id
                                , a.i_is_rename
                                , a.index_receive
                                , a.txtsub_cost
                                , a.tor_type_id
                                , a.i_is_more
                                , ISNULL(a.i_purchase,1) AS i_purchase
                                , ISNULL(a.i_product_type,1) AS i_product_type
                                , ISNULL(a.i_hire_type,0) AS i_hire_type
                                , ISNULL(a.i_is_inv ,0) AS i_is_inv
                                , ISNULL(a.i_type_fix_rate ,0) AS i_type_fix_rate
                                , ISNULL(a.i_delivery_date,0) AS i_delivery_date
                                , a.i_step
                                , a.sp_emp_id
                                , a.i_forword
                                , a.i_backword
                                , a.tor_status_id
                                , a.i_type_bg
                                , a.i_enabled
                                , ROW_NUMBER() OVER (ORDER BY a.d_update DESC , a.i_edit DESC, a.tor_id DESC) AS row
                            FROM dbo.sp_tor a
                            WHERE a.i_type_bg <> 3 and a.i_is_notor<>1 and i_enabled = 1 " . $wh . $util->viewDepartment('a', $_SESSION["dc_department_id"]); //
            //             echo $sqlTempTable;
            //             exit;
            $arrParam[] = $start;
            $arrParam[] = $limit;
            $sqlMain = "SELECT a.* , s.c_code
                            , s.c_budget_dtl_project
                            , s.c_name
                            , s.c_department
                            , s.d_doc_ref
                            , s.tag
                            , (SELECT TOP 1 c_name FROM dbo.sp_department  WHERE dc_department_id=s.dc_department_id)  AS dc_department_name
                            , (SELECT TOP 1 c_name FROM dbo.sp_emp  WHERE sp_emp_id=s.sp_emp_id)  AS c_emp_name
                            , (SELECT TOP 1 c_code FROM dbo.sp_status_hdr WHERE sp_status_hdr_id=s.tor_status_id)  AS c_code_status
                            , (SELECT TOP 1 c_name FROM dbo.sp_status_hdr WHERE sp_status_hdr_id=s.tor_status_id)  AS c_name_status
                            , (SELECT TOP 1 c_name FROM dbo.sp_type_status WHERE sp_type_status_id=s.tor_type_id)  AS c_type_name
                            , isnull((select top 1 sp_tor_contract_id  from sp_tor_contract  where sp_tor_id = a.tor_id),0) as sp_contract_id
                            , ISNULL(s.i_purchase,1) AS i_purchase
                            , ISNULL(s.tor_type_id,1) AS tor_type_id
                            , s.f_period_amt
                            , s.f_total_amt
                            , ISNULL(s.i_parent,0) AS i_parent
                            , ISNULL(s.i_is_parent,0) AS i_is_parent
                            , s.start_date
                            , s.end_date
                            , s.i_edit
                            , s.i_type_bg
                            , s.i_is_upload
                            , s.upload
                            , s.c_comment
                            , s.c_remake
                            , s.i_yyyy
                            , s.i_none_fix
                            , s.i_type_year
                            , s.mm_start
                            , s.i_type_bg
                            , s.sp_type_id
                            , s.dc_sub_cost_id
                            , (select c_name_th from NMU_DATACENTER..dc_sub_cost where dc_sub_cost_id = s.dc_sub_cost_id ) as dc_sub_cost
                            , CONVERT(VARCHAR, s.d_doc_date, 120) AS d_doc_date
                            , CONVERT(VARCHAR, s.d_tor_date, 120) AS d_tor_date
                            , s.po_creditor_id
                            , (select top 1 i_enabled from sp_tor_delete where s.tor_id = sp_tor_id and i_enabled = 1 ) as sp_tor_delete
                            , (select top 1 c_comment from sp_tor_delete where s.tor_id = sp_tor_id and i_enabled = 1 ) as tor_delete_comment
                            , (select top 1 u.c_full_name from sp_tor_delete d inner join dbo.dc_user u on u.dc_user_id = d.dc_user_delete_id where s.tor_id = d.sp_tor_id and d.i_enabled = 1 order by d.sp_tor_delete_id desc ) as tor_delete_user
                            , (select top 1 c.c_name from sp_tor_delete d inner join dbo.dc_cost c on c.dc_cost_id = d.dc_user_cost_delete_id where s.tor_id = d.sp_tor_id and d.i_enabled = 1 order by d.sp_tor_delete_id desc ) as tor_delete_cost
                            , (select top 1 CONVERT(VARCHAR, d.d_delete, 120) from sp_tor_delete d where s.tor_id = d.sp_tor_id and d.i_enabled = 1 order by d.sp_tor_delete_id desc ) as tor_delete_date
                            , (SELECT TOP 1 c_name FROM dbo.po_creditor WHERE po_creditor_id=s.po_creditor_id)  AS po_creditor_idTxt
                            , (SELECT TOP 1 c_name FROM dbo.dc_cost WHERE dc_cost_id=a.dc_cost_id)  AS dc_cost_idTxt
                            , (SELECT TOP 1 c_name FROM dbo.dc_cost WHERE dc_cost_id=a.dc_cost2_id)  AS dc_cost2_idTxt
                            , (SELECT TOP 1 c_full_name FROM dbo.dc_user WHERE dc_user_id=s.dc_user_create_id) AS c_create_name
                            , (SELECT TOP 1 c_name FROM dbo.dc_cost WHERE dc_cost_id=s.dc_user_create_cost_id) AS c_cost_creat_name
                            , CONVERT(VARCHAR, d_create, 120) AS d_create
                            , (SELECT TOP 1 c_full_name FROM dbo.dc_user WHERE dc_user_id=s.dc_user_update_id) AS c_update_name
                            , (SELECT TOP 1 c_name FROM dbo.dc_cost WHERE dc_cost_id=s.dc_user_update_cost_id) AS c_cost_update_name
                            , CONVERT(VARCHAR, d_update, 120) AS d_update "
                    . " FROM ({$sqlTempTable}) a "
                    . " INNER JOIN dbo.sp_tor s ON s.tor_id=a.tor_id"
                    . " WHERE a.row > ? AND a.row <= ?";
            //             print_r($arrParam);
            //                         echo $sqlMain;
            //            exit;
            $stmt = $db->QueryParam($sqlMain, $arrParam);
            $i = $start + 1;
            $i_purchase = array(0 => '', 1 => 'ซื้อ', 2 => 'จ้าง', 3 => 'เช่า');
            $editArry = array(
                3 => '<span style="color:red"></span>' // พนักงานสายงาน
                ,
                2 => '<span style="color:red">ต้องแก้ไข</span>' // หัวหน้าสายงาน
                ,
                1 => '<span style="color:red">แก้ไขแล้ว</span>' // ธุระการ
                ,
                4 => '<span style="color:blue">แก้ไขแล้ว</span>',
                5 => '<span style="color:blue"></span>',
                6 => '<span style="color:blue"></span>'
            );

            while ($row = $db->Fetch($stmt)) {
                /* การจัดทำ PR ปกติ
                  การจัดทำ PR หลักโครงการต่อเนื่อง(ไม่จองเงิน)
                  การจัดทำ PR ย่อยโครงการต่อเนื่อง(จองเงิน)
                  การจัดทำ PR ไม่จองเงิน (ใช้เงินกันเหลื่อม)
                  การจัดทำ PR จองเงินข้ามส่งเบิก
                  การจัดทำ PR จองเงิsนทำถึงสัญญา
                  การจัดทำ PR จองเงินทำถึงตรวจรับ */
                $txtEdit = ($row['i_edit'] == (1 || 4 || 5 || 6)) ? $editArry[$row['i_edit']] : '';
                $i_type_bg = null;
                $i_type_bgTxt = null;
                $sp = null;
                if ($row["sp_tor_delete"] == 1) {
                    $sp = "<b style='color:#F43217'>" . $row["c_name"] . "</b>";
                }
                switch (intval($row["i_type_bg"])) {
                    case 0:
                        $i_type_bg = "color:#F43217";
                        $i_type_bgTxt = '';
                        break;
                    case 1:
                        $i_type_bg = "color:black";
                        $i_type_bgTxt = 'การจัดทำ PR ปกติ';
                        break;
                    case 2:
                        $i_type_bg = "color:#116CEF";
                        $i_type_bgTxt = 'การจัดทำ PR หลักโครงการต่อเนื่อง(ไม่จองเงิน)';
                        break;
                    case 3:
                        $i_type_bg = "color:#b085f5";
                        $i_type_bgTxt = 'การจัดทำ PR ย่อยโครงการต่อเนื่อง(จองเงิน)';
                        break;
                    case 4:
                        $i_type_bg = "color:#CD8114";
                        $i_type_bgTxt = 'การจัดทำ PR ไม่จองเงิน (ใช้เงินกันเหลื่อม)';
                        break;
                    case 5:
                        $i_type_bg = "color:#52CD14";
                        $i_type_bgTxt = 'การจัดทำ PR จองเงินข้ามส่งเบิก';
                        break;
                    case 6:
                        $i_type_bg = "color:#52CD14";
                        $i_type_bgTxt = 'การจัดทำ PR จองเงินทำถึงสัญญา';
                        break;
                    case 7:
                        $i_type_bg = "color:#52CD14";
                        $i_type_bgTxt = 'การจัดทำ PR จองเงินทำถึงตรวจรับ';
                        break;
                    case 14:
                        $i_type_bg = "color:#8B008B";
                        $i_type_bgTxt = 'PR ไม่จองเงิน (พิจารณาแยก)';
                        break;
                    default:
                        $i_type_bg = "color:#F43217";
                        $i_type_bgTxt = '';
                        break;
                }
                $c_codeStatus = "<b style='{$i_type_bg}'>" . $row["c_code"] . "</b>" . ($row["tor_status_id"] > 0 ? "<image id='img-" . $row['tor_id'] . "' src='../images/icons/database_start.png'/>" : "");
                // pure
                $temp = array(
                    "no" => $i++,
                    "id" => intval($row["tor_id"]),
                    "sp_tor_delete" => $sp,
                    "sp_tor_delete_flag" => $row["sp_tor_delete"] == 1 ? 1 : 0, // PR ถูกถอยรายการมาให้แก้ไข
                    "tor_delete_comment" => $row["tor_delete_comment"],
                    "tor_delete_user" => $row["tor_delete_user"] ?? null,
                    "tor_delete_cost" => $row["tor_delete_cost"] ?? null,
                    "tor_delete_date" => $row["tor_delete_date"] ?? null,
                    "sp_contract_id" => $row["sp_contract_id"],
                    "i_purchase" => intval($row["i_purchase"]), //i_purchase	i_product_type	i_hire_type	i_is_inv i_delivery_date
                    "i_product_type" => intval($row["i_product_type"]),
                    "i_hire_type" => intval($row["i_hire_type"]),
                    "i_is_inv" => intval($row["i_is_inv"]),
                    "i_type_fix_rate" => intval($row["i_type_fix_rate"]),
                    "i_delivery_date" => intval($row["i_delivery_date"]),
                    "i_type_bg" => intval($row["i_type_bg"]),
                    "i_type_bgTxt" => $i_type_bgTxt,
                    "i_step" => intval($row["i_step"]),
                    "index_receive" => $row["index_receive"],
                    "i_is_upload" => intval($row["i_is_upload"]),
                    "upload" => $row["upload"],
                    "c_emp_name" => $row["c_emp_name"],
                    "txtsub_cost" => $row["txtsub_cost"],
                    "i_forword" => intval($row["i_forword"]),
                    "i_backword" => intval($row["i_backword"]),
                    "i_edit" => intval($row["i_edit"]),
                    "i_type_bg" => intval($row["i_type_bg"]),
                    "sp_type_id" => intval($row["sp_type_id"]),
                    "dc_sub_cost_id" => intval($row["dc_sub_cost_id"]),
                    "dc_sub_cost" => $row["dc_sub_cost"],
                    "c_code" => $row["c_code"],
                    "c_codeStatus" => $c_codeStatus, //database_start.png
                    "bg_budget_dtl_project_id" => intval($row["bg_budget_dtl_project_id"]),
                    "i_is_more" => intval($row["i_is_more"]),
                    "f_total_amt" => number_format($row["f_total_amt"], 2),
                    "i_is_rename" => intval($row["i_is_rename"]),
                    "c_budget_dtl_project" => $row["c_budget_dtl_project"], //dc_department_name
                    "txtdc_department_idID" => $row["dc_department_name"], //
                    "c_name" => $row["c_name"],
                    "c_code_status" => $row["c_code_status"],
                    "c_name_status" => $row["c_name_status"],
                    "tor_status_id" => $row["tor_status_id"],
                    "dc_cost_id" => intval($row["dc_cost_id"]),
                    "dc_cost2_id" => intval($row["dc_cost2_id"]),
                    "tag" => ($row["tag"]),
                    "dc_cost_idTxt" => $row["dc_cost_idTxt"],
                    "dc_cost2_idTxt" => $row["dc_cost2_idTxt"] ?? '',
                    "dc_department_id" => intval($row["dc_department_id"]),
                    "c_department" => $row["c_department"],
                    "i_parent" => $row["i_parent"],
                    "i_is_parent" => $row["i_is_parent"],
                    "d_doc_ref" => $row["d_doc_ref"],
                    "i_yyyy" => $row["i_yyyy"],
                    "c_year" => intval($row["i_yyyy"] + 543),
                    "i_none_fix" => intval($row["i_none_fix"] ?? 0),
                    "i_type_year" => isset($row["i_type_year"]) ? intval($row["i_type_year"]) : null,
                    "mm_start" => $row["mm_start"] ?? null,
                    "tor_type_id" => $row["tor_type_id"],
                    "c_tor_type" => $row["c_type_name"], // $tor_type[$row["tor_type_id"]],
                    "i_purchase" => intval($row["i_purchase"]),
                    "c_purchase" => $i_purchase[$row["i_purchase"]],
                    "dc_expense_budget_type_id" => intval($row["dc_expense_budget_type_id"]),
                    "po_expense_id" => intval($row["po_expense_id"]),
                    "dc_user_create_id" => $row["c_create_name"],
                    "dc_user_create_cost_id" => $row["c_cost_creat_name"],
                    "d_tor_date" => ((empty($row["d_tor_date"])) ? "" : $date->extDateBuddha($row["d_tor_date"])), //d_tor_date
                    "d_doc_date" => ((empty($row["d_doc_date"])) ? "" : $date->extDateBuddha($row["d_doc_date"])), //d_tor_date
                    "d_create" => $date->extDateBuddha($row["d_create"]), //
                    "dc_user_update_id" => $row["c_update_name"],
                    "dc_user_update_cost_id" => $row["c_cost_update_name"],
                    "d_update" => $date->extDateBuddha($row["d_update"]),
                    "start_date" => $date->extDateBuddha($row["start_date"]),
                    "end_date" => $date->extDateBuddha($row["end_date"]),
                    "i_enabled" => intval($row["i_enabled"]),
                    "c_comment" => $row["c_comment"],
                    "c_remake" => $row["c_remake"],
                    "po_creditor_id" => intval($row["po_creditor_id"]),
                    "po_creditor_idTxt" => $row["po_creditor_idTxt"],
                );
                ${$root}[] = $temp;
            }

            $sqlCount = "select count(*) as totalCount from ({$sqlTempTable}) a";
            $totalCount = $db->GetDataBySQL($sqlCount, $arrCountParam);
            echo json_encode(array("debug" => true, "totalCount" => $totalCount, $root => ${$root}));
            exit();
        } else if ($type == "sp_working_dtl8") {
            $tor_status_id = sqlIdSafe($_REQUEST["tor_status_id"] ?? null); // status id
            $i_alarm = $_REQUEST["i_alarm"] ?? null; // status id
            $i_pa = $_REQUEST["i_pa"] ?? null; // status id


            $step = (!empty($tor_status_id)) ? $tor_status_id : 0;
            $addConfDay1 = (!empty($i_alarm)) ? $i_alarm : 0;
            $addConfDay2 = (!empty($i_pa)) ? $i_pa : 0;

            if ($act == "SEARCH") {
                $wh .= ($_REQUEST['tor_type_id'] != 0) ? " and a.tor_type_id =" . sqlInt($_REQUEST['tor_type_id']) : "";
                $wh .= ($_REQUEST['c_code'] != "") ? " and a.c_code like '%" . sqlStr($_REQUEST['c_code']) . "%'" : "";
                $wh .= (@$_REQUEST['tag'] != "") ? " and a.tag like '%" . sqlStr(@$_REQUEST['tag']) . "%'" : "";
                $wh .= ($_REQUEST['dc_cost3_id'] != "0") ? " and a.dc_cost2_id like '%" . sqlStr($_REQUEST['dc_cost3_id']) . "%'" : "";
                $wh .= ($_REQUEST['c_name'] != '') ? " and a.c_name like '%" . sqlStr($_REQUEST['c_name']) . "%'" : "";
                $wh .= ($_REQUEST['d_doc_ref'] != '') ? " and a.d_doc_ref like '%" . sqlStr($_REQUEST['d_doc_ref']) . "%'" : "";
                $wh .= " and a.i_enabled =" . sqlInt($_REQUEST['i_enabled']);
                if ($i_post != 0) {
                    if ($i_post == 1) {
                        $wh .= " and tor_status_id is not null";
                    } else {
                        $wh .= " and tor_status_id is null";
                    }
                }
            } else {
                $wh .= ($tor_type_show == true) ? " and tor_status_id is null" : "";
            }


            $arrParam = array();
            $arrCountParam = array();
            $sqlTempTable = "SELECT a.tor_id
                                , a.po_expense_id
                                , a.po_creditor_id
                                , a.dc_expense_budget_type_id
                                , a.bg_budget_dtl_project_id
                                , ISNULL(a.dc_department_id,0) AS dc_department_id
                                , a.dc_cost_id
                                , a.dc_cost2_id
                                , a.i_is_rename
                                , a.index_receive
                                , a.txtsub_cost
                                , a.tor_type_id
                                , a.i_is_more
                                , ISNULL(a.i_purchase,1) AS i_purchase
                                , ISNULL(a.i_product_type,1) AS i_product_type
                                , ISNULL(a.i_hire_type,0) AS i_hire_type
                                , ISNULL(a.i_is_inv ,0) AS i_is_inv
                                , ISNULL(a.i_type_fix_rate ,0) AS i_type_fix_rate
                                , ISNULL(a.i_delivery_date,0) AS i_delivery_date
                                , a.i_step
                                , a.sp_emp_id
                                , a.i_forword
                                , a.i_backword
                                , a.tor_status_id
                                , a.i_type_bg
                                , a.i_enabled
                                , ROW_NUMBER() OVER (ORDER BY a.d_update DESC , a.i_edit DESC, a.tor_id DESC) AS row
                            FROM dbo.sp_tor a
                            WHERE a.i_type_bg = 8 and a.i_is_notor<>1" . $wh . $util->viewDepartment('a', $_SESSION["dc_department_id"]); //
            //             echo $sqlTempTable;
            //             exit;
            $arrParam[] = $start;
            $arrParam[] = $limit;
            $sqlMain = "SELECT a.* , s.c_code
                            , s.c_budget_dtl_project
                            , s.c_name
                            , s.c_department
                            , s.d_doc_ref
                            , s.tag
                            , (SELECT TOP 1 c_name FROM dbo.sp_department  WHERE dc_department_id=s.dc_department_id)  AS dc_department_name
                            , (SELECT TOP 1 c_name FROM dbo.sp_emp  WHERE sp_emp_id=s.sp_emp_id)  AS c_emp_name
                            , (SELECT TOP 1 c_code FROM dbo.sp_status_hdr WHERE sp_status_hdr_id=s.tor_status_id)  AS c_code_status
                            , (SELECT TOP 1 c_name FROM dbo.sp_status_hdr WHERE sp_status_hdr_id=s.tor_status_id)  AS c_name_status
                            , (SELECT TOP 1 c_name FROM dbo.sp_type_status WHERE sp_type_status_id=s.tor_type_id)  AS c_type_name
                            , isnull((select top 1 sp_tor_contract_id  from sp_tor_contract  where sp_tor_id = a.tor_id),0) as sp_contract_id
                            , ISNULL(s.i_purchase,1) AS i_purchase
                            , ISNULL(s.tor_type_id,1) AS tor_type_id
                            , s.f_period_amt
                            , s.f_total_amt
                            , ISNULL(s.i_parent,0) AS i_parent
                            , ISNULL(s.i_is_parent,0) AS i_is_parent
                            , s.start_date
                            , s.end_date
                            , s.i_edit
                            , s.i_type_bg
                            , s.i_is_upload
                            , s.upload
                            , s.c_comment
                            , s.c_remake
                            , s.i_yyyy
                            , s.i_none_fix
                            , s.i_type_year
                            , s.mm_start
                            , s.i_type_bg
                            , s.sp_type_id
                            , CONVERT(VARCHAR, s.d_doc_date, 120) AS d_doc_date
                            , CONVERT(VARCHAR, s.d_tor_date, 120) AS d_tor_date
                            , s.po_creditor_id
                            , (SELECT TOP 1 c_name FROM dbo.po_creditor WHERE po_creditor_id=s.po_creditor_id)  AS po_creditor_idTxt
                            , (SELECT TOP 1 c_name FROM dbo.dc_cost WHERE dc_cost_id=a.dc_cost_id)  AS dc_cost_idTxt
                            , (SELECT TOP 1 c_name FROM dbo.dc_cost WHERE dc_cost_id=a.dc_cost2_id)  AS dc_cost2_idTxt
                            , (SELECT TOP 1 c_full_name FROM dbo.dc_user WHERE dc_user_id=s.dc_user_create_id) AS c_create_name
                            , (SELECT TOP 1 c_name FROM dbo.dc_cost WHERE dc_cost_id=s.dc_user_create_cost_id) AS c_cost_creat_name
                            , CONVERT(VARCHAR, d_create, 120) AS d_create
                            , (SELECT TOP 1 c_full_name FROM dbo.dc_user WHERE dc_user_id=s.dc_user_update_id) AS c_update_name
                            , (SELECT TOP 1 c_name FROM dbo.dc_cost WHERE dc_cost_id=s.dc_user_update_cost_id) AS c_cost_update_name
                            , CONVERT(VARCHAR, d_update, 120) AS d_update "
                    . " FROM ({$sqlTempTable}) a "
                    . " INNER JOIN dbo.sp_tor s ON s.tor_id=a.tor_id"
                    . " WHERE a.row > ? AND a.row <= ?";
            //             print_r($arrParam);
            //                         echo $sqlMain;
            //            exit;
            $stmt = $db->QueryParam($sqlMain, $arrParam);
            $i = $start + 1;
            $i_purchase = array(0 => '', 1 => 'ซื้อ', 2 => 'จ้าง', 3 => 'เช่า');
            $editArry = array(
                3 => '<span style="color:red"></span>' // พนักงานสายงาน
                ,
                2 => '<span style="color:red">ต้องแก้ไข</span>' // หัวหน้าสายงาน
                ,
                1 => '<span style="color:red">แก้ไขแล้ว</span>' // ธุระการ
                ,
                4 => '<span style="color:blue">แก้ไขแล้ว</span>',
                5 => '<span style="color:blue"></span>',
                6 => '<span style="color:blue"></span>'
            );

            while ($row = $db->Fetch($stmt)) {
                /* การจัดทำ PR ปกติ
                  การจัดทำ PR หลักโครงการต่อเนื่อง(ไม่จองเงิน)
                  การจัดทำ PR ย่อยโครงการต่อเนื่อง(จองเงิน)
                  การจัดทำ PR ไม่จองเงิน (ใช้เงินกันเหลื่อม)
                  การจัดทำ PR จองเงินข้ามส่งเบิก
                  การจัดทำ PR จองเงิsนทำถึงสัญญา
                  การจัดทำ PR จองเงินทำถึงตรวจรับ */
                $txtEdit = ($row['i_edit'] == (1 || 4 || 5 || 6)) ? $editArry[$row['i_edit']] : '';
                $i_type_bg = null;
                $i_type_bgTxt = null;
                switch (intval($row["i_type_bg"])) {
                    case 0:
                        $i_type_bg = "color:#F43217";
                        $i_type_bgTxt = '';
                        break;
                    case 1:
                        $i_type_bg = "color:black";
                        $i_type_bgTxt = 'การจัดทำ PR ปกติ';
                        break;
                    case 2:
                        $i_type_bg = "color:#116CEF";
                        $i_type_bgTxt = 'การจัดทำ PR หลักโครงการต่อเนื่อง(ไม่จองเงิน)';
                        break;
                    case 3:
                        $i_type_bg = "color:#b085f5";
                        $i_type_bgTxt = 'การจัดทำ PR ย่อยโครงการต่อเนื่อง(จองเงิน)';
                        break;
                    case 4:
                        $i_type_bg = "color:#CD8114";
                        $i_type_bgTxt = 'การจัดทำ PR ไม่จองเงิน (ใช้เงินกันเหลื่อม)';
                        break;
                    case 5:
                        $i_type_bg = "color:#52CD14";
                        $i_type_bgTxt = 'การจัดทำ PR จองเงินข้ามส่งเบิก';
                        break;
                    case 6:
                        $i_type_bg = "color:#52CD14";
                        $i_type_bgTxt = 'การจัดทำ PR จองเงินทำถึงสัญญา';
                        break;
                    case 7:
                        $i_type_bg = "color:#52CD14";
                        $i_type_bgTxt = 'การจัดทำ PR จองเงินทำถึงตรวจรับ';
                        break;
                    case 14:
                        $i_type_bg = "color:#8B008B";
                        $i_type_bgTxt = 'PR ไม่จองเงิน (พิจารณาแยก)';
                        break;
                    default:
                        $i_type_bg = "color:#F43217";
                        $i_type_bgTxt = '';
                        break;
                }
                $c_codeStatus = "<b style='{$i_type_bg}'>" . $row["c_code"] . "</b>" . ($row["tor_status_id"] > 0 ? "<image id='img-" . $row['tor_id'] . "' src='../images/icons/database_start.png'/>" : "");
                $temp = array(
                    "no" => $i++,
                    "id" => intval($row["tor_id"]),
                    "sp_contract_id" => $row["sp_contract_id"],
                    "i_purchase" => intval($row["i_purchase"]), //i_purchase	i_product_type	i_hire_type	i_is_inv i_delivery_date
                    "i_product_type" => intval($row["i_product_type"]),
                    "i_hire_type" => intval($row["i_hire_type"]),
                    "i_is_inv" => intval($row["i_is_inv"]),
                    "i_type_fix_rate" => intval($row["i_type_fix_rate"]),
                    "i_delivery_date" => intval($row["i_delivery_date"]),
                    "i_type_bg" => intval($row["i_type_bg"]),
                    "i_type_bgTxt" => $i_type_bgTxt,
                    "i_step" => intval($row["i_step"]),
                    "index_receive" => $row["index_receive"],
                    "i_is_upload" => intval($row["i_is_upload"]),
                    "upload" => $row["upload"],
                    "c_emp_name" => $row["c_emp_name"],
                    "txtsub_cost" => $row["txtsub_cost"],
                    "i_forword" => intval($row["i_forword"]),
                    "i_backword" => intval($row["i_backword"]),
                    "i_edit" => intval($row["i_edit"]),
                    "i_type_bg" => intval($row["i_type_bg"]),
                    "sp_type_id" => intval($row["sp_type_id"]),
                    "c_code" => $row["c_code"],
                    "c_codeStatus" => $c_codeStatus, //database_start.png
                    "bg_budget_dtl_project_id" => intval($row["bg_budget_dtl_project_id"]),
                    "i_is_more" => intval($row["i_is_more"]),
                    "f_total_amt" => number_format($row["f_total_amt"], 2),
                    "i_is_rename" => intval($row["i_is_rename"]),
                    "c_budget_dtl_project" => $row["c_budget_dtl_project"], //dc_department_name
                    "txtdc_department_idID" => $row["dc_department_name"], //
                    "c_name" => $row["c_name"],
                    "c_code_status" => $row["c_code_status"],
                    "c_name_status" => $row["c_name_status"],
                    "tor_status_id" => $row["tor_status_id"],
                    "dc_cost_id" => intval($row["dc_cost_id"]),
                    "dc_cost2_id" => intval($row["dc_cost2_id"]),
                    "tag" => ($row["tag"]),
                    "dc_cost_idTxt" => $row["dc_cost_idTxt"],
                    "dc_cost2_idTxt" => $row["dc_cost2_idTxt"] ?? '',
                    "dc_department_id" => intval($row["dc_department_id"]),
                    "c_department" => $row["c_department"],
                    "i_parent" => $row["i_parent"],
                    "i_is_parent" => $row["i_is_parent"],
                    "d_doc_ref" => $row["d_doc_ref"],
                    "i_yyyy" => $row["i_yyyy"],
                    "c_year" => intval($row["i_yyyy"] + 543),
                    "i_none_fix" => intval($row["i_none_fix"] ?? 0),
                    "i_type_year" => isset($row["i_type_year"]) ? intval($row["i_type_year"]) : null,
                    "mm_start" => $row["mm_start"] ?? null,
                    "tor_type_id" => $row["tor_type_id"],
                    "c_tor_type" => $row["c_type_name"], // $tor_type[$row["tor_type_id"]],
                    "i_purchase" => intval($row["i_purchase"]),
                    "c_purchase" => $i_purchase[$row["i_purchase"]],
                    "dc_expense_budget_type_id" => intval($row["dc_expense_budget_type_id"]),
                    "po_expense_id" => intval($row["po_expense_id"]),
                    "dc_user_create_id" => $row["c_create_name"],
                    "dc_user_create_cost_id" => $row["c_cost_creat_name"],
                    "d_tor_date" => ((empty($row["d_tor_date"])) ? "" : $date->extDateBuddha($row["d_tor_date"])), //d_tor_date
                    "d_doc_date" => ((empty($row["d_doc_date"])) ? "" : $date->extDateBuddha($row["d_doc_date"])), //d_tor_date
                    "d_create" => $date->extDateBuddha($row["d_create"]), //
                    "dc_user_update_id" => $row["c_update_name"],
                    "dc_user_update_cost_id" => $row["c_cost_update_name"],
                    "d_update" => $date->extDateBuddha($row["d_update"]),
                    "start_date" => $date->extDateBuddha($row["start_date"]),
                    "end_date" => $date->extDateBuddha($row["end_date"]),
                    "i_enabled" => intval($row["i_enabled"]),
                    "c_comment" => $row["c_comment"],
                    "c_remake" => $row["c_remake"],
                    "po_creditor_id" => intval($row["po_creditor_id"]),
                    "po_creditor_idTxt" => $row["po_creditor_idTxt"],
                );
                ${$root}[] = $temp;
            }

            $sqlCount = "select count(*) as totalCount from ({$sqlTempTable}) a";
            $totalCount = $db->GetDataBySQL($sqlCount, $arrCountParam);
            echo json_encode(array("debug" => true, "totalCount" => $totalCount, $root => ${$root}));
            exit();
        }
        break;
    case "LISTCREDITOR2": // creaditor in contract
        ###########################################
        $root = "data";
        $data = array();

        $sqlMain = "SELECT a.sp_tor_id
                        , a.dc_creditor_id
                        --, a.c_name AS creditor_name
                        , (SELECT c_name FROM NMU.dbo.dc_creditor aa WHERE aa.dc_creditor_id = a.dc_creditor_id) AS creditor_name
                        , (SELECT c_tax_number_imp FROM NMU.dbo.dc_creditor aa WHERE aa.dc_creditor_id = a.dc_creditor_id) AS c_tax_number_imp
                        , b.c_code
                        , b.sp_tor_contract_id
                        , b.c_doc_ref
                        , b.i_is_po
                        , b.c_name
                        , b.i_is_warranty
                        , b.i_is_warranty_book
                        , b.f_total_amt AS f_total_amt
                        , b.book_no
                        , b.book_seq
                        , CONVERT(VARCHAR, b.d_book_date, 120) AS d_book_date
                        , b.f_warranty_amt
                        , b.c_remark
                        , b.cashiercheque_on
                        , b.cashiercheque_seq
                        , CONVERT(VARCHAR, b.d_cashiercheque_data, 120) AS d_cashiercheque_data
                        , b.f_warranty_cashiercheque
                        , b.c_remark_cashiercheque
                        , b.book_warranty_no
                        , CONVERT(VARCHAR, b.d_return_warranty, 120) AS d_return_warranty
                        , b.c_return_warranty
                        , b.c_return_comment
                        , CONVERT(VARCHAR, b.d_book_warranty_date, 120) AS d_book_warranty_date
                        , b.dc_bank_id
                        , (SELECT c_code+' '+c_name FROM dc_bank aa WHERE aa.dc_bank_id = b.dc_bank_id) AS dc_bank_idID_Name
                        , b.f_book_warranty_amt
                        , CONVERT(VARCHAR, b.d_book_warranty_end, 120) AS d_book_warranty_end
                        , b.c_remark1

                        , CONVERT(VARCHAR, d_doc_date, 120) AS d_doc_date
                        , CONVERT(VARCHAR, d_due_date, 120) AS d_due_date
                        ,(SELECT COUNT(sp_gl_monthly_hdr_id) FROM sp_gl_monthly_hdr aa WHERE aa.sp_tor_contract_id = b.sp_tor_contract_id AND aa.i_enabled = 1) AS i_is_expense_monthly
                    FROM dbo.sp_tor_victory a
                    INNER JOIN dbo.sp_tor_contract b ON b.sp_tor_id=a.sp_tor_id AND b.dc_creditor_id = a.dc_creditor_id
                    WHERE a.sp_tor_id=?"; // . $wh . $util->viewDepartment('a', $_SESSION["dc_department_id"]);
        $stmt = $db->QueryParam($sqlMain, array($_REQUEST['tor_id']));
        $i = @$start + 1;
        while ($row = $db->Fetch($stmt)) {
            $temp = array(
                "no" => $i++,
                "sp_tor_contract_id" => intval($row["sp_tor_contract_id"]),
                "id" => intval($row["dc_creditor_id"]),
                "c_code" => $row["c_code"] == null ? '' : $row["c_code"],
                "c_doc_ref" => $row["c_doc_ref"],
                "d_doc_date0" => ((empty($row["d_doc_date"])) ? "" : $date->extDateBuddha($row["d_doc_date"])), //d_tor_date  ,
                "d_due_date" => ((empty($row["d_due_date"])) ? "" : $date->extDateBuddha($row["d_due_date"])), //d_tor_date  ,
                "c_name" => $row["c_name"],
                "d_return_warranty" => ((empty($row["d_return_warranty"])) ? "" : $date->extDateBuddha($row["d_return_warranty"])), //d_tor_date  ,
                "c_return_warranty" => intval($row["c_return_warranty"]),
                "c_return_comment" => intval($row["c_return_comment"]),
                "sp_tor_id" => intval($row["sp_tor_id"]),
                "dc_creditor_id" => intval($row["dc_creditor_id"]),
                "creditor_name" => $row["creditor_name"],
                "c_tax_number_imp" => $row["c_tax_number_imp"],
                "f_total_amt" => number_format($row["f_total_amt"], 2),
                "i_is_po" => $row["i_is_po"],
                "i_is_warranty" => $row["i_is_warranty"],
                "i_is_warranty_book" => $row["i_is_warranty_book"],
                "book_no" => $row["book_no"],
                "book_seq" => $row["book_seq"],
                "d_book_date" => ((empty($row["d_book_date"])) ? "" : $date->extDateBuddha($row["d_book_date"])),
                "f_warranty_amt" => $row["f_warranty_amt"],
                "c_remark" => $row["c_remark"],
                "cashiercheque_on" => $row["cashiercheque_on"],
                "cashiercheque_seq" => $row["cashiercheque_seq"],
                "d_cashiercheque_data" => ((empty($row["d_cashiercheque_data"])) ? "" : $date->extDateBuddha($row["d_cashiercheque_data"])),
                "f_warranty_cashiercheque" => $row["f_warranty_cashiercheque"],
                "c_remark_cashiercheque" => $row["c_remark_cashiercheque"],
                "book_warranty_no" => $row["book_warranty_no"],
                "d_book_warranty_date" => ((empty($row["d_book_warranty_date"])) ? "" : $date->extDateBuddha($row["d_book_warranty_date"])),
                "dc_bank_id" => $row["dc_bank_id"],
                "dc_bank_idID_Name" => $row["dc_bank_idID_Name"],
                "f_book_warranty_amt" => number_format($row["f_book_warranty_amt"], 2),
                "d_book_warranty_end" => ((empty($row["d_book_warranty_end"])) ? "" : $date->extDateBuddha($row["d_book_warranty_end"])),
                "c_remark1" => $row["c_remark1"],
                "i_is_expense_monthly" => $row["i_is_expense_monthly"],
            );
            ${$root}[] = $temp;
        }
        // print_r(${$root}); exit;
        echo json_encode(array("debug" => true, "totalCount" => $i, $root => ${$root}));
        exit();

        break;

    case "CANCEL_SP_TOR_EVENT":
        // $root = "data";
        // $data = array();
        // $msg = "";

        $addField = null;
        $addValue = null;
        unset($data);
        unset($arrValue);

        $arrParam[] = 2;
        $arrParam[] = $_SESSION['user_id'];
        $arrParam[] = $_SESSION["dc_cost_id"];
        $arrParam[] = date("Y-m-d H:i:s");
        $arrParam[] = intval($_REQUEST["sp_tor_event_id"]);

        $sql = "UPDATE dbo.sp_tor_event SET
        i_enabled = ?
        ,dc_user_update_id = ?
        ,dc_user_update_cost_id= ?
        ,d_update = ?
         WHERE sp_tor_event_id = ?";
        $stmt = $db->QueryParam($sql, $arrParam);
        // echo json_encode(array("success" => true));

        break;

    //LISTCONTRACT
    case "LISTCREDITOR": // creaditor in contract
        ###########################################
        $root = "data";
        $data = array();

        $sqlMain = "SELECT a.sp_tor_id
                        , a.dc_creditor_id
                        --, a.c_name AS creditor_name
                        , (SELECT inv_name FROM NMU.dbo.dc_creditor aa WHERE aa.dc_creditor_id = a.dc_creditor_id) AS creditor_name
                        , (SELECT c_tax_number_imp FROM NMU.dbo.dc_creditor aa WHERE aa.dc_creditor_id = a.dc_creditor_id) AS c_tax_number_imp
                        , b.c_code
                        , b.i_enabled
                        , b.reasion_cancle
                        , b.sp_tor_contract_id
                        , b.c_doc_ref
                        , b.i_is_po
                        , b.c_name
                        , b.i_is_warranty
                        , b.i_is_warranty_book
                        , b.f_total_amt AS f_total_amt
                        , b.book_no
                        , b.i_delivery as i_day
                        , b.book_seq
                        , CONVERT(VARCHAR, b.d_book_date, 120) AS d_book_date
                        , b.f_warranty_amt
                        , b.c_remark
                        , b.cashiercheque_on
                        , b.cashiercheque_seq
                        , CONVERT(VARCHAR, b.d_cashiercheque_data, 120) AS d_cashiercheque_data
                        , b.f_warranty_cashiercheque
                        , b.c_remark_cashiercheque
                        , b.book_warranty_no
                        , CONVERT(VARCHAR, b.d_book_warranty_date, 120) AS d_book_warranty_date
                        , b.dc_bank_id
                        , (SELECT c_code+' '+c_name FROM dc_bank aa WHERE aa.dc_bank_id = b.dc_bank_id) AS dc_bank_idID_Name
                        , b.f_book_warranty_amt
                        , CONVERT(VARCHAR, b.d_book_warranty_end, 120) AS d_book_warranty_end
                        , b.c_remark1
                        , b.i_is_period
                        , b.i_is_join_venture
                        , CONVERT(VARCHAR, b.d_doc_date, 120) AS d_doc_date
                        , CONVERT(VARCHAR, b.d_due_date, 120) AS d_due_date
                        , b.i_is_monthly AS i_is_expense_monthly
                        , b.i_working_day
                        , (select top 1 po_expense_id from sp_tor where tor_id = b.sp_tor_id) po_expense_id
                        , (select top 1  CONVERT(VARCHAR, d_create , 120) from sp_doc_gen where ref_id = b.sp_tor_id  ) as d_start_contract

                    FROM dbo.sp_tor_victory a
                    INNER JOIN dbo.sp_tor_contract b ON b.sp_tor_id=a.sp_tor_id AND b.dc_creditor_id = a.dc_creditor_id
                    WHERE b.i_enabled IN (1, 2) and a.sp_tor_id=?

                    UNION

					SELECT b.sp_tor_id
                        , b.dc_creditor_id
                        --, a.c_name AS creditor_name
                        , (SELECT inv_name FROM NMU.dbo.dc_creditor aa WHERE aa.dc_creditor_id = b.dc_creditor_id) AS creditor_name
                        , (SELECT c_tax_number_imp FROM NMU.dbo.dc_creditor aa WHERE aa.dc_creditor_id = b.dc_creditor_id) AS c_tax_number_imp
                        , b.c_code
                        , b.i_enabled
                        , b.reasion_cancle
                        , b.sp_tor_contract_id
                        , b.c_doc_ref
                        , b.i_is_po
                        , b.c_name
                        , b.i_is_warranty
                        , b.i_is_warranty_book
                        , b.f_total_amt AS f_total_amt
                        , b.book_no
                        , b.i_delivery as i_day
                        , b.book_seq
                        , CONVERT(VARCHAR, b.d_book_date, 120) AS d_book_date
                        , b.f_warranty_amt
                        , b.c_remark
                        , b.cashiercheque_on
                        , b.cashiercheque_seq
                        , CONVERT(VARCHAR, b.d_cashiercheque_data, 120) AS d_cashiercheque_data
                        , b.f_warranty_cashiercheque
                        , b.c_remark_cashiercheque
                        , b.book_warranty_no
                        , CONVERT(VARCHAR, b.d_book_warranty_date, 120) AS d_book_warranty_date
                        , b.dc_bank_id
                        , (SELECT c_code+' '+c_name FROM dc_bank aa WHERE aa.dc_bank_id = b.dc_bank_id) AS dc_bank_idID_Name
                        , b.f_book_warranty_amt
                        , CONVERT(VARCHAR, b.d_book_warranty_end, 120) AS d_book_warranty_end
                        , b.c_remark1
                        , b.i_is_period
                        , b.i_is_join_venture
                        , CONVERT(VARCHAR, b.d_doc_date, 120) AS d_doc_date
                        , CONVERT(VARCHAR, b.d_due_date, 120) AS d_due_date
                        , b.i_is_monthly AS i_is_expense_monthly
                        , b.i_working_day
                        , (select top 1 po_expense_id from sp_tor where tor_id = b.sp_tor_id) po_expense_id
                        , (select top 1  CONVERT(VARCHAR, d_create , 120) from sp_doc_gen where ref_id = b.sp_tor_id  ) as d_start_contract

                    FROM dbo.sp_tor_contract b
                    WHERE b.i_enabled IN (1, 2) and b.sp_tor_id= ? "; // . $wh . $util->viewDepartment('a', $_SESSION["dc_department_id"]);
        $stmt = $db->QueryParam($sqlMain, array($_REQUEST['tor_id'], $_REQUEST['tor_id']));
        $i = @$start + 1;

        while ($row = $db->Fetch($stmt)) {
            $temp = array(
                "no" => $i++,
                "sp_tor_contract_id" => intval($row["sp_tor_contract_id"]),
                "id" => intval($row["dc_creditor_id"]),
                "c_code" => $row["c_code"] == null ? '' : $row["c_code"],
                "i_enabled" => intval($row["i_enabled"]),
                "reasion_cancle" => $row["reasion_cancle"],
                "c_doc_ref" => $row["c_doc_ref"],
                "d_doc_date" => $row["d_doc_date"] == '' ? $date->extDateBuddha(date('Y-m-d')) : $date->extDateBuddha($row["d_doc_date"]),
                "d_contract_date" => $row["d_doc_date"] == '' ? $date->extDateBuddha(date('Y-m-d')) : $date->extDateBuddha($row["d_doc_date"]),
                "d_due_date" => ((empty($row["d_due_date"])) ? "" : $date->extDateBuddha($row["d_due_date"])), //d_tor_date  ,
                "d_start_contract" => ((empty($row["d_start_contract"])) ? "" : $date->extDateBuddha($row["d_start_contract"])), //d_tor_date  ,
                "c_name" => $row["c_name"],
                "po_expense_id" => $row["po_expense_id"],
                "sp_tor_id" => intval($row["sp_tor_id"]),
                "dc_creditor_id" => intval($row["dc_creditor_id"]),
                "creditor_name" => $row["creditor_name"],
                "c_tax_number_imp" => $row["c_tax_number_imp"],
                "f_total_amt" => number_format($row["f_total_amt"], 2),
                "i_is_po" => $row["i_is_po"],
                "i_working_day" => $row["i_working_day"],
                "i_day" => $row["i_day"],
                "i_is_join_venture" => $row["i_is_join_venture"],
                "i_is_period" => $row["i_is_period"],
                /*                "i_is_inv"                      => $row["i_is_inv"],                                   */
                "i_is_warranty" => $row["i_is_warranty"],
                "i_is_warranty_book" => $row["i_is_warranty_book"],
                "book_no" => $row["book_no"],
                "book_seq" => $row["book_seq"],
                "d_book_date" => ((empty($row["d_book_date"])) ? "" : $date->extDateBuddha($row["d_book_date"])),
                "f_warranty_amt" => $row["f_warranty_amt"],
                "c_remark" => $row["c_remark"],
                "cashiercheque_on" => $row["cashiercheque_on"],
                "cashiercheque_seq" => $row["cashiercheque_seq"],
                "d_cashiercheque_data" => ((empty($row["d_cashiercheque_data"])) ? "" : $date->extDateBuddha($row["d_cashiercheque_data"])),
                "f_warranty_cashiercheque" => $row["f_warranty_cashiercheque"],
                "c_remark_cashiercheque" => $row["c_remark_cashiercheque"],
                "book_warranty_no" => $row["book_warranty_no"],
                "d_book_warranty_date" => ((empty($row["d_book_warranty_date"])) ? "" : $date->extDateBuddha($row["d_book_warranty_date"])),
                "dc_bank_id" => $row["dc_bank_id"],
                "dc_bank_idID_Name" => $row["dc_bank_idID_Name"],
                "f_book_warranty_amt" => number_format($row["f_book_warranty_amt"], 2),
                "d_book_warranty_end" => ((empty($row["d_book_warranty_end"])) ? "" : $date->extDateBuddha($row["d_book_warranty_end"])),
                "c_remark1" => $row["c_remark1"],
                "i_is_expense_monthly" => $row["i_is_expense_monthly"],
            );

            ${$root}[] = $temp;
        }
        // print_r(${$root}); exit;
        echo json_encode(array("debug" => true, "totalCount" => $i, $root => ${$root}));
        exit();

        break;
    //LISTCONTRACT
    case "LISTCONTRACT":
        ###########################################
        $root = "data";
        $data = array();

        $sqlMain = "SELECT a.sp_tor_id , a.dc_creditor_id , a.c_name
                    FROM dbo.sp_tor_victory a
                    INNER JOIN dbo.sp_tor_contract b ON b.
                    WHERE a.sp_tor_id=?"; // . $wh . $util->viewDepartment('a', $_SESSION["dc_department_id"]);
        $stmt = $db->QueryParam($sqlMain, array($_REQUEST['tor_id']));
        $i = $start + 1;
        while ($row = $db->Fetch($stmt)) {
            $temp = array(
                "no" => $i++,
                "id" => intval($row["dc_creditor_id"]),
                "sp_tor_id" => intval($row["sp_tor_id"]),
                "dc_creditor_id" => intval($row["dc_creditor_id"]),
                "c_name" => $row["c_name"]
            );
            ${$root}[] = $temp;
        }

        echo json_encode(array("debug" => true, "totalCount" => $i, $root => ${$root}));
        exit();
        break;
    case "LISTPROHDRPERIOD":
        ###########################################
        $root = "data";
        $data = array();
        $con = '';
        if (@$_REQUEST['sp_po_id'] > 0) {
            $con = " and sp_po_id = " . sqlInt($_REQUEST['sp_po_id']);
        }

        $sqlMain = "SELECT a.sp_tor_hdr_period_id
                        , a.sp_tor_contract_id
                        , b.c_code  AS c_doc_ref_contract
                        , b.dc_creditor_id
                        , (SELECT c_name FROM NMU.dbo.dc_creditor WHERE dc_creditor_id = b.dc_creditor_id ) AS dc_creditor_name
                       -- , (select top 1 dc_expense_budget_type_id from dbo.sp_tor where tor_id = b.sp_tor_id)  as dc_expense_budget_type_id
                        , (select top 1 i_yyyy from dbo.sp_tor where tor_id = b.sp_tor_id)  as i_yyyy
                        , (select top 1 po_expense_id from dbo.sp_tor where tor_id = b.sp_tor_id)  as po_expense_id
                        , a.sp_po_id
                        , CONVERT(VARCHAR,a.d_doc_date, 120) AS d_doc_date
                        , a.c_contract_code
                        , a.i_day
                        , a.i_alert
                        , a.i_is_status
                        , a.i_period
                        , a.bg_reserve_money_id
                        , a.f_total_amt
                        , a.i_is_last
                        , a.i_pr_type1
                        , a.c_discription
                        , a.[dc_expense_budget_type_id]
                        , a.[bg_reserve_money_id]
                        , (select COUNT(*) from sp_tor_dtl_period aa where a.sp_tor_hdr_period_id = aa.sp_tor_hdr_period_id ) as dtl_period_count
                        , CONVERT(VARCHAR, d_period_date, 120) AS d_period_date

                    FROM dbo.sp_tor_hdr_period a
                    INNER JOIN sp_tor_contract b ON b.sp_tor_contract_id = a.sp_tor_contract_id
                    WHERE a.sp_tor_contract_id=? {$con}"; // . $wh . $util->viewDepartment('a', $_SESSION["dc_department_id"]);
        // echo $sqlMain .'/*'; echo $_REQUEST['sp_tor_contract_id']; echo '*/'; exit;
        $stmt = $db->QueryParam($sqlMain, array($_REQUEST['sp_tor_contract_id']));
        $i = @$start + 1;
        while ($row = $db->Fetch($stmt)) {
            $temp = array(
                "no" => $i++,
                "id" => intval($row["sp_tor_hdr_period_id"]),
                "dc_creditor_id" => $row["dc_creditor_id"],
                "dc_creditor_name" => $row["dc_creditor_name"],
                "sp_tor_contract_id" => intval($row["sp_tor_contract_id"]),
                "i_yyyy" => intval($row["i_yyyy"]), //i_yyyy dc_expense_budget_type_id po_expense_id
                "po_expense_id" => intval($row["po_expense_id"]),
                "c_contract_code" => $row["c_contract_code"],
                "c_doc_ref_contract" => $row["c_doc_ref_contract"],
                "sp_po_id" => intval($row["sp_po_id"]),
                "i_period" => intval($row["i_period"]),
                "bg_reserve_money_id" => intval($row["bg_reserve_money_id"]),
                "f_total_amt" => number_format($row["f_total_amt"], 2),
                // "d_period_date"			=> ((empty($row["d_period_date"])) ? "" : $date->extDateBuddha($row["d_period_date"])), //d_tor_date  ,
                "d_period_date" => $date->extDateBuddha($row["d_period_date"]),
                "d_doc_date" => $date->extDateBuddha($row["d_doc_date"]),
                "i_day" => $row["i_day"],
                "i_alert" => $row["i_alert"],
                "i_is_last" => $row["i_is_last"],
                "i_pr_type1" => $row["i_pr_type1"],
                "dc_expense_budget_type_id" => $row["dc_expense_budget_type_id"],
                "bg_reserve_money_id" => $row["bg_reserve_money_id"],
                "c_discription" => $row["c_discription"],
                "dtl_period_count" => $row["dtl_period_count"]
            );
            ${$root}[] = $temp;
        }

        echo json_encode(array("debug" => true, "totalCount" => $i, $root => ${$root}));
        exit();

        break;
    case "LISTHDRPERIOD_NEW":
        ###########################################
        $root = "data";
        $data = array();
        $con = '';
        if (@$_REQUEST['sp_po_id'] > 0) {
            $con = " and sp_po_id = " . sqlInt($_REQUEST['sp_po_id']);
        }

        $i_enabled = sqlIdSafe($_REQUEST['i_enabled'] ?? 1);

        $sqlMain = "SELECT a.sp_tor_hdr_period_id
                        , a.sp_tor_contract_id
                        , b.c_code  AS c_doc_ref_contract
                        , b.i_contract_status
                        , b.dc_creditor_id
                        , (SELECT c_name FROM NMU.dbo.dc_creditor WHERE dc_creditor_id = b.dc_creditor_id ) AS dc_creditor_name
                        , receivingDepartment.c_name AS receiving_department_name
                        , (select top 1 i_yyyy from dbo.sp_tor where tor_id = b.sp_tor_id)  as i_yyyy
                        , (select top 1 po_expense_id from dbo.sp_tor where tor_id = b.sp_tor_id)  as po_expense_id
                        , a.sp_po_id
                        , CONVERT(VARCHAR,a.d_doc_date, 120) AS d_doc_date
                        , a.c_contract_code
                        , a.i_day
                        , a.i_alert
                        , a.i_is_status
                        , a.i_period
                        , a.dc_cost_id
                        , a.bg_reserve_money_id
                        , a.f_total_amt
                        , a.i_is_last
                        , a.dc_cost_id
                        , a.i_pr_type1
                        , pr.dc_cost2_id
                        , a.c_discription
                        , c.po_expense_id as po_expense_per_dtl_id
                        , a.c_discription
                        , a.c_discription
                        , c.i_product_type as i_product_typehdr
                        , c.i_hire_type as i_hire_type
                        , c.i_is_item
                        , (select c_name from " . DB_CENTER . "dc_expense_budget_type where dc_expense_budget_type_id = a.dc_expense_budget_type_id) as dc_expense_budget_type_txt
                        , a.dc_creditor_id as dc_creditor_period_id
                        , (SELECT c_name FROM NMU.dbo.dc_creditor WHERE dc_creditor_id = a.dc_creditor_id ) AS dc_creditor_period_name
                        , (SELECT c_tax_number_imp FROM NMU.dbo.dc_creditor WHERE dc_creditor_id = a.dc_creditor_id ) AS c_tax_number_imp
                        , a.i_joint_venture
                        , a.dc_expense_budget_type_id
                        , (select max(c_code) from sp_check_period_hdr where a.sp_tor_hdr_period_id = sp_tor_hdr_period_id  )  as check_code
                        , (select max(coalesce(h2.c_arrive_code, mn2.c_arrive_code))
                             from sp_check_period_hdr h2
                             left join sp_mn_contract_hdr mn2 on mn2.sp_mn_contract_hdr_id = h2.sp_mn_contract_hdr_id
                            where h2.sp_tor_hdr_period_id = a.sp_tor_hdr_period_id )  as arrive_code
                        , a.[bg_reserve_money_id]
                        , (select COUNT(*) from sp_tor_dtl_period aa where a.sp_tor_hdr_period_id = aa.sp_tor_hdr_period_id and i_enabled = 1 ) as dtl_period_count
                        , CONVERT(VARCHAR, a.d_period_date, 120) AS d_period_date
                    FROM dbo.sp_tor_hdr_period a
                    INNER JOIN sp_tor_contract b ON b.sp_tor_contract_id = a.sp_tor_contract_id
                    LEFT JOIN dbo.sp_tor pr ON pr.tor_id = b.sp_tor_id
                    LEFT JOIN " . DB_CENTER . "dc_cost receivingDepartment ON receivingDepartment.dc_cost_id = pr.dc_cost2_id
                    LEFT JOIN sp_tor_dtl_period c ON a.sp_tor_hdr_period_id = c.sp_tor_hdr_period_id and c.i_enabled = 1
                    WHERE  a.sp_tor_contract_id=? {$con} and a.i_enabled = {$i_enabled}
                    order by a.i_period
                    ";
        // echo $sqlMain .'/*'; echo $_REQUEST['sp_tor_contract_id']; echo '*/'; exit; dtl_period_count sp_check_period
        $stmt = $db->QueryParam($sqlMain, array($_REQUEST['sp_tor_contract_id']));
        $check = $db->GetDataBySQL("select  f_total_amt as f_total_con from sp_tor_contract  a  where  a.sp_tor_contract_id = ?", array(sqlInt($_REQUEST["sp_tor_contract_id"] ?? 0)));
        if (@$_REQUEST["show_sql"]) {
            /*             * ****echo sql***** */
            $sql = (@$sqlMain) ? $sqlMain : $sql;
            $arr = (@$arrParam) ? $arrParam : ((@$arrValue) ? $arrValue : array());

            $sql = str_replace('?', '#-#', $sql);
            foreach ($arr as $fld => $value) {
                $sql = preg_replace('/#-#/', "'" . $value . "'", $sql, 1);
            }
            echo $sql;
            exit;
            /*             * ***************** */
        }
        $i = @$start + 1;
        $total = 0;
        while ($row = $db->Fetch($stmt)) {
            $temp = array(
                "no" => $i++,
                "id" => intval($row["sp_tor_hdr_period_id"]),
                "sp_check_period" => $row["check_code"],
                "c_arrive_code" => $row["arrive_code"],
                "dc_creditor_id" => $row["dc_creditor_id"],
                "i_product_typehdr" => $row["i_product_typehdr"],
                "i_hire_type" => $row["i_hire_type"],
                "dc_creditor_period_id" => $row["dc_creditor_period_id"],
                "dc_creditor_id2ID_Name" => $row["dc_creditor_period_name"],
                "dc_creditor_period_name" => $row["dc_creditor_period_name"],
                "c_tax_number_imp" => $row["c_tax_number_imp"],
                "i_joint_venture" => $row["i_joint_venture"],
                "i_contract_status" => $row["i_contract_status"],
                "dc_creditor_name" => $row["dc_creditor_name"],
                "sp_tor_contract_id" => intval($row["sp_tor_contract_id"]),
                "i_yyyy" => intval($row["i_yyyy"]), //i_yyyy dc_expense_budget_type_id po_expense_id
                "po_expense_id" => intval($row["po_expense_id"]),
                "i_is_item" => intval($row["i_is_item"]),
                "po_expense_per_dtl_id" => intval($row["po_expense_per_dtl_id"]),
                "c_contract_code" => $row["c_contract_code"],
                "c_doc_ref_contract" => $row["c_doc_ref_contract"],
                "sp_po_id" => intval($row["sp_po_id"]),
                "i_period" => intval($row["i_period"]),
                "dc_cost2_id" => $row["dc_cost2_id"],
                "dc_cost_id" => intval($row["dc_cost_id"]),
                "bg_reserve_money_id" => intval($row["bg_reserve_money_id"]),
                "f_total_amt" => number_format($row["f_total_amt"], 2),
                // "d_period_date"                 => ((empty($row["d_period_date"])) ? "" : $date->extDateBuddha($row["d_period_date"])), //d_tor_date  ,
                "d_period_date" => $date->extDateBuddha($row["d_period_date"]),
                "d_doc_date" => $date->extDateBuddha($row["d_doc_date"]),
                "i_day" => $row["i_day"],
                "i_alert" => $row["i_alert"],
                "i_is_last" => $row["i_is_last"],
                "i_pr_type1" => $row["i_pr_type1"],
                "dc_expense_budget_type_id" => $row["dc_expense_budget_type_id"],
                "dc_expense_budget_type_txt" => $row["dc_expense_budget_type_txt"],
                "bg_reserve_money_id" => $row["bg_reserve_money_id"],
                "c_discription" => $row["c_discription"],
                "dtl_period_count" => $row["dtl_period_count"]
            );
            ${$root}[] = $temp;
            $total += $row["f_total_amt"];
        }
        ${$root}[] = array(
            "no" => 9999,
            "f_total_amt" => "<span style='font-weight:bold;color:blue;'>" . number_format($total, 2) . "</span>"
        );
        ${$root}[] = array(
            "no" => 9998,
            "f_total_amt" => "<span style='font-weight:bold;color:green;'>" . number_format($check, 2) . "</span>"
        );
        ${$root}[] = array(
            "no" => 9997,
            "f_total_amt" => "<span style='font-weight:bold;color:red;'>" . number_format($check - $total, 2) . "</span>"
        );
        echo json_encode(array("debug" => true, "totalCount" => $i, $root => ${$root}));
        exit();

        break;
    //LISTDTLPERIOD
    case "LISTHDRPERIOD":
        ###########################################
        $root = "data";
        $data = array();
        $con = '';
        if (@$_REQUEST['sp_po_id'] > 0) {
            $con = " and sp_po_id = " . sqlInt($_REQUEST['sp_po_id']);
        }
        $i_enabled = sqlIdSafe($_REQUEST['i_enabled'] ?? 1);
        require_once __DIR__ . '/projectPeriodBudget.php';
        $advanceColumn = intval($db->GetDataBySQL("SELECT COL_LENGTH('dbo.sp_tor_hdr_period','i_project_advance_pay')",array())) > 0;
        $advanceSelect = $advanceColumn ? 'ISNULL(a.i_project_advance_pay,0)' : '0';
        $paidApply = projectPeriodAnnualPaidApply('a',1);
        $overlapApply = projectPeriodOverlapApply('a',1);
        $usedExpression = projectPeriodFundingUsedExpression('a');
        $sqlMain = "SELECT a.sp_tor_hdr_period_id
                        , {$advanceSelect} AS i_project_advance_pay
                        , CONVERT(varchar(40),annualPaid.amount) AS period_annual_paid
                        , CONVERT(varchar(40),annualPaid.disbursed_amount) AS period_annual_disbursed
                        , CONVERT(varchar(40),annualPaid.reserved_amount) AS period_annual_reserved
                        , periodOverlap.codes AS period_overlap_codes
                        , b.i_booking_bg AS contract_booking_bg
                        , CONVERT(varchar(40),{$usedExpression}) AS period_funding_used
                        , a.sp_tor_contract_id
                        , b.c_code  AS c_doc_ref_contract
                        , b.i_contract_status
                        , b.dc_creditor_id
                        , (SELECT c_name FROM NMU.dbo.dc_creditor WHERE dc_creditor_id = b.dc_creditor_id ) AS dc_creditor_name
                        , receivingDepartment.c_name AS receiving_department_name
                        , (select top 1 i_yyyy from dbo.sp_tor where tor_id = b.sp_tor_id)  as i_yyyy
                        , (select top 1 po_expense_id from dbo.sp_tor where tor_id = b.sp_tor_id)  as po_expense_id
                        , a.sp_po_id
                        , CONVERT(VARCHAR,a.d_doc_date, 120) AS d_doc_date
                        , a.c_contract_code
                        , a.i_day
                        , a.i_alert
                        , a.i_is_status
                        , a.i_period
                        , a.dc_cost_id
                        , a.bg_reserve_money_id
                        , a.f_total_amt
                        , a.i_is_last
                        , c.i_is_item
                        , a.dc_cost_id
                        , a.i_pr_type1
                        , (select top 1 dc_cost2_id from sp_tor where tor_id = b.sp_tor_id ) as dc_cost2_id
                        , a.c_discription
                        , a.c_discription
                        , a.i_is_product_last
                        , c.i_product_type as i_product_typehdr
                        , c.i_hire_type as i_hire_type
                        , a.dc_creditor_id as dc_creditor_period_id
                        , (SELECT c_name FROM NMU.dbo.dc_creditor WHERE dc_creditor_id = a.dc_creditor_id ) AS dc_creditor_period_name
                        , (SELECT c_tax_number_imp FROM NMU.dbo.dc_creditor WHERE dc_creditor_id = a.dc_creditor_id ) AS c_tax_number_imp
                        , a.i_joint_venture
                        , a.dc_expense_budget_type_id
                        , (select max(c_code) from sp_check_period_hdr where a.sp_tor_hdr_period_id = sp_tor_hdr_period_id)  as check_code
                        , (select max(coalesce(h2.c_arrive_code, mn2.c_arrive_code))
                             from sp_check_period_hdr h2
                             left join sp_mn_contract_hdr mn2 on mn2.sp_mn_contract_hdr_id = h2.sp_mn_contract_hdr_id
                            where h2.sp_tor_hdr_period_id = a.sp_tor_hdr_period_id)  as arrive_code
                        , a.[bg_reserve_money_id]
                        , (select COUNT(*) from sp_tor_dtl_period aa where a.sp_tor_hdr_period_id = aa.sp_tor_hdr_period_id and i_enabled = 1 ) as dtl_period_count
                        , CONVERT(VARCHAR, a.d_period_date, 120) AS d_period_date
                    FROM dbo.sp_tor_hdr_period a
                    INNER JOIN sp_tor_contract b ON b.sp_tor_contract_id = a.sp_tor_contract_id
                    LEFT JOIN dbo.sp_tor pr ON pr.tor_id = b.sp_tor_id
                    LEFT JOIN " . DB_CENTER . "dc_cost receivingDepartment ON receivingDepartment.dc_cost_id = pr.dc_cost2_id
                    OUTER APPLY (SELECT TOP 1 d.i_is_item, d.i_product_type, d.i_hire_type FROM dbo.sp_tor_dtl_period d WHERE d.sp_tor_hdr_period_id=a.sp_tor_hdr_period_id AND d.i_enabled=1 ORDER BY d.sp_tor_dtl_period_id) c
                    {$paidApply}
                    {$overlapApply}
                    WHERE  a.sp_tor_contract_id=? {$con} and a.i_enabled = {$i_enabled}
                    order by a.i_period,a.i_period_contract
                    ";
        // echo $sqlMain .'/*'; echo $_REQUEST['sp_tor_contract_id']; echo '*/'; exit; dtl_period_count
        $stmt = $db->QueryParam($sqlMain, array($_REQUEST['sp_tor_contract_id']));
        require_once __DIR__ . '/projectPeriodBudget.php';
        $fundingLimit = projectPeriodFundingLimit($db,(int)$_REQUEST['sp_tor_contract_id'],1);
        $check = $fundingLimit === null ? 0 : $fundingLimit / 100;
        $total = 0;
        $i = @$start + 1;
        while ($row = $db->Fetch($stmt)) {
            $temp = array(
                "no" => $i++,
                "id" => intval($row["sp_tor_hdr_period_id"]),
                "period_annual_paid" => $row["period_annual_paid"],
                "period_funding_source" => projectPeriodFundingSource($row),
                "i_project_advance_pay" => (bool)$row["i_project_advance_pay"],
                "period_funding_used" => $row["period_funding_used"],
                "sp_check_period" => $row["check_code"],
                "c_arrive_code" => $row["arrive_code"],
                "dc_creditor_id" => $row["dc_creditor_id"],
                "i_product_typehdr" => $row["i_product_typehdr"],
                "i_hire_type" => $row["i_hire_type"],
                "dc_creditor_period_id" => $row["dc_creditor_period_id"],
                "dc_creditor_id2ID_Name" => $row["dc_creditor_period_name"],
                "dc_creditor_period_name" => $row["dc_creditor_period_name"],
                "c_tax_number_imp" => $row["c_tax_number_imp"],
                "i_joint_venture" => $row["i_joint_venture"],
                "i_contract_status" => $row["i_contract_status"],
                "dc_creditor_name" => $row["dc_creditor_name"],
                "sp_tor_contract_id" => intval($row["sp_tor_contract_id"]),
                "i_yyyy" => intval($row["i_yyyy"]), //i_yyyy dc_expense_budget_type_id po_expense_id
                "po_expense_id" => intval($row["po_expense_id"]),
                "c_contract_code" => $row["c_contract_code"],
                "i_is_item" => $row["i_is_item"],
                "c_doc_ref_contract" => $row["c_doc_ref_contract"],
                "sp_po_id" => intval($row["sp_po_id"]),
                "i_period" => intval($row["i_period"]),
                "i_is_product_last" => intval($row["i_is_product_last"]),
                "dc_cost2_id" => $row["dc_cost2_id"],
                "receiving_department_name" => $row["receiving_department_name"],
                "dc_cost_id" => intval($row["dc_cost_id"]),
                "bg_reserve_money_id" => intval($row["bg_reserve_money_id"]),
                "f_total_amt" => number_format($row["f_total_amt"], 2),
                // "d_period_date"			=> ((empty($row["d_period_date"])) ? "" : $date->extDateBuddha($row["d_period_date"])), //d_tor_date  ,
                "d_period_date" => $date->extDateBuddha($row["d_period_date"]),
                "d_doc_date" => $date->extDateBuddha($row["d_doc_date"]),
                "i_day" => $row["i_day"],
                "i_alert" => $row["i_alert"],
                "i_is_last" => $row["i_is_last"],
                "i_pr_type1" => $row["i_pr_type1"],
                "dc_expense_budget_type_id" => $row["dc_expense_budget_type_id"],
                "bg_reserve_money_id" => $row["bg_reserve_money_id"],
                "c_discription" => $row["c_discription"],
                "dtl_period_count" => $row["dtl_period_count"]
            );
            ${$root}[] = $temp;
            $total += $row["period_funding_used"];
        }
        ${$root}[] = array(
            "no" => 9999,
            "f_total_amt" => "<span style='font-weight:bold;color:blue;'>" . number_format($total, 2) . "</span>"
        );
        ${$root}[] = array(
            "no" => 9998,
            "period_limit" => number_format($check,2,".",""),
            "f_total_amt" => "<span style='font-weight:bold;color:green;'>" . number_format($check, 2) . "</span>"
        );
        ${$root}[] = array(
            "no" => 9997,
            "f_total_amt" => "<span style='font-weight:bold;color:red;'>" . number_format(max(0,$check - $total), 2) . "</span>"
        );
        echo json_encode(array("debug" => true, "totalCount" => $i, $root => ${$root}));
        exit();
    //LISTDTLPERIOD

    case "contractStatus";
        ######################################################################################
        $root = "data";
        $data = array();
        $con = '';
        $user_name = $_SESSION['user_name'];
        $iStatusContract = $_REQUEST['i_contract_status'] ?? 1;
        $sqlMain = "Update  sp_tor_contract set i_contract_status = ?
                    where sp_tor_contract_id  = " . sqlInt($_REQUEST['sp_tor_contract_id']) . " and i_enabled = 1  ";
        $stmt = $db->QueryParam($sqlMain, [$iStatusContract, $_REQUEST['sp_tor_contract_id']]);
//        echo $db->debugSql($sqlMain, [$iStatusContract, $_REQUEST['sp_tor_contract_id']]);
//        exit();
        break;
    case "SUMcontract";
        ######################################################################################
        $root = "data";
        $data = array();
        $con = '';
        $user_name = $_SESSION['user_name'];
        // print_r($_SESSION) ;
        $sqlMain = "select sum(f_total_amt) as f_total_amt ,isnull(COUNT(sp_tor_hdr_period_id),0) as sum_period   from sp_tor_hdr_period
                    where sp_tor_contract_id  = " . sqlInt($_REQUEST['sp_tor_contract_id']) . " and i_enabled = 1  ";
        $stmt = $db->QueryParam($sqlMain, array($_REQUEST['sp_tor_contract_id']));
        $sum_check = $db->GetDataBySQL("select isnull(sum(f_total_amt),0) as sum_check  from sp_tor_hdr_period a
        INNER  join sp_check_period_hdr b on a.sp_tor_hdr_period_id = b.sp_tor_hdr_period_id where b.c_code is not null and a.sp_tor_contract_id = ?", array(sqlInt($_REQUEST["sp_tor_contract_id"] ?? 0)));
        $sp_tor_che = $db->GetDataBySQL("select sum(f_total_amt) as sum_period  from sp_tor_hdr_period where sp_tor_contract_id = ?", array(sqlInt($_REQUEST["sp_tor_contract_id"] ?? 0)));
        $i = @$start + 1;
        while ($row = $db->Fetch($stmt)) {
            $temp = array(
                "no" => $i++,
                "f_total_amt" => intval($row["f_total_amt"]),
                "f_total_amt2" => number_format($row["f_total_amt"], 2),
                "sum_period" => intval($row["sum_period"]),
                "sum_check" => intval($sum_check),
                "sum_check2" => number_format($sum_check, 2),
                "user_name" => $user_name,
            );
            ${$root}[] = $temp;
        }

        echo json_encode(array("debug" => true, "totalCount" => $i, $root => ${$root}));
        exit();
        break;
    //SUMcontract
    case "storeSumPeriod";
        ######################################################################################
        $root = "data";
        $data = array();
        $con = '';
        $user_name = $_SESSION['user_name'];
        // print_r($_SESSION) ;
        $sqlMain = "DECLARE @sp_tor_hdr_period INT = " . sqlInt($_REQUEST['sp_tor_hdr_period_id']) . " ;
        select sum(f_net_total_price) as f_total_amt
        ,isnull(COUNT(sp_tor_hdr_period_id),0) as sum_period
        ,(select f_total_amt from sp_tor_hdr_period where sp_tor_hdr_period_id = @sp_tor_hdr_period) as sum_period_hdr
        from sp_tor_dtl_period
        where sp_tor_hdr_period_id = @sp_tor_hdr_period  and i_enabled = 1 ;
        ";
        $stmt = $db->QueryParam($sqlMain, array($_REQUEST['sp_tor_hdr_period_id']));
        $i = @$start + 1;
        while ($row = $db->Fetch($stmt)) {
            $temp = array(
                "no" => $i++,
                "f_total_amt" => intval($row["f_total_amt"]),
                "f_total_amt2" => number_format($row["f_total_amt"], 2),
                "sum_period" => intval($row["sum_period"]),
                "sum_period_hdr" => $row["sum_period_hdr"],
                "user_name" => $user_name,
            );
            ${$root}[] = $temp;
        }

        echo json_encode(array("debug" => true, "totalCount" => $i, $root => ${$root}));
        exit();
        break;
    //SUMcontract
    case "SumSubsidy";
        ######################################################################################
        $root = "data";
        $data = array();
        $con = '';
        // $user_name =  $_SESSION['user_name'];
        // print_r($_SESSION) ;
        $sqlMain = " select
                            isnull(aa.po_expense_id,0) as po_expense_id
                            ,(select c_name from nmu..bg_expense where aa.po_expense_id = bg_expense_id) as  po_expense
                            ,isnull(aa.dc_expense_budget_type_id,0) as dc_expense_budget_type_id
                            ,(select c_name from dc_expense_budget_type where aa.dc_expense_budget_type_id = dc_expense_budget_type_id) as  dc_expense_budget_type
                            ,SUM(ISNULL(aa.f_total_amt, 0)) AS Sum_total
                        from sp_tor  aa
                        RIGHT  join sp_tor_item bb on aa.tor_id = bb.tor_id
                        where aa.i_period_bg = 1
                            and aa.bg_reserve_money1_id is null
                            and bb.sp_status_hdr_id= 13
                            and isnull(aa.po_expense_id,0) > 0
                            and aa.i_yyyy =  2023
                            and aa.i_type_bg =  1
                            and aa.po_expense_id = " . sqlInt($_REQUEST['po_expense_id']) . "
                            and aa.dc_expense_budget_type_id = " . sqlInt($_REQUEST['dc_expense_budget_type_id']) . "
                        group by aa.po_expense_id
                        ,aa.dc_expense_budget_type_id ";
        $stmt = $db->QueryParam($sqlMain, array($_REQUEST['po_expense_id']));
        // /******echo sql******/
        // $sql = (@$sqlMain) ? $sqlMain : $sql;
        // $arr = (@$arrParam) ? $arrParam : ((@$arrValue) ? $arrValue : array());
        // $sql = str_replace('?', '#-#', $sql);
        // foreach ($arr as $fld => $value) {
        //  $sql = preg_replace('/#-#/', "'" . $value . "'", $sql, 1);
        // }
        // echo $sql; exit;
        // /********************/
        // $sum_check = $db->GetDataBySQL("select isnull(sum(f_total_amt),0) as sum_check  from sp_tor_hdr_period a
        // INNER  join sp_check_period_hdr b on a.sp_tor_hdr_period_id = b.sp_tor_hdr_period_id where b.c_code is not null and a.sp_tor_contract_id = ?", array($_REQUEST["sp_tor_contract_id"]));
        // $sp_tor_che = $db->GetDataBySQL("select sum(f_total_amt) as sum_period  from sp_tor_hdr_period where sp_tor_contract_id = ?", array($_REQUEST["sp_tor_contract_id"]));
        $i = @$start + 1;
        while ($row = $db->Fetch($stmt)) {
            $temp = array(
                "no" => $i++,
                "po_expense_id" => $row["po_expense_id"],
                "po_expense" => $row["po_expense"],
                "dc_expense_budget_type_id" => $row["dc_expense_budget_type_id"],
                "dc_expense_budget_type" => $row["dc_expense_budget_type"],
                "Sum_total" => intval($row["Sum_total"]),
                "Sum_total2" => number_format($row["Sum_total"], 2),
                    // "sum_period" => intval($row["sum_period"]),
                    // "sum_check" => intval($sum_check),
                    // "sum_check2" => number_format($sum_check, 2),
                    // "user_name" => $user_name,
            );
            ${$root}[] = $temp;
        }

        echo json_encode(array("debug" => true, "totalCount" => $i, $root => ${$root}));
        exit();
        break;

    case "List_Contract_Number":
        $mode = @$_REQUEST["type"] ?? null;
        $filter = @$_REQUEST["filter"] ?? null;
        $value = @$_REQUEST["value"] ?? null;
        $i_read = @$_REQUEST["i_read"] ?? null;
        ###################
        $root = "data";
        $data = array();
        ###################
        $limit = @$_REQUEST["limit"] ?? null;
        $dir = @$_REQUEST["dir"] ?? null;
        $sort = @$_REQUEST["sort"] ?? null;
        $start = @$_REQUEST["start"] ?? null;

        function get($a) {
            return $a ?? 0;
        }

        if (!get($start)) {
            $start = 0;
        }
        if (!get($limit)) {
            $limit = 20;
        } else {
            $limit = ($limit + $start);
        }
        if (!get($dir)) {
            $dir = "DESC";
        }
        if (!get($sort)) {
            $sort = " s.c_code";
        }
        $keyin = "";
        $arrParam = array();
        $arrCountParam = array();
        $con = "";
        if ($mode == "SEARCH") {
            if ($filter && $filter !== "") {
                if ($filter === "c_tax_number_imp")
                    $con .= " and b.c_tax_number_imp like ?";
                if ($filter === "c_name")
                    $con .= " and b.c_name like ?";
                $arrParam[] = "%{$value}%";
                $arrCountParam[] = "%{$value}%";
            }
        }
        $emp_id = $_SESSION['sp_emp_id'] ?? null;
        $sqlTempTable = " select
    b.dc_creditor_id
    ,(select c_tax_number_imp+ ' : ' +inv_name from nmu.dbo.dc_creditor where b.dc_creditor_id = dc_creditor_id ) as name_creditor
    ,b.sp_tor_contract_id
    , a.tor_id
    , b.sp_emp_id
    ,(select top 1 c_name from sp_emp aa where aa.sp_emp_id = b.sp_emp_id) as  txtsp_emp_idID
    , b.c_name
    , b.c_code
    , b.f_total_amt
    , dc_department_id
    , CONVERT(VARCHAR,b.d_doc_date, 120) AS d_doc_date
    ,row_number() over(order by b.sp_tor_id ) as row
    from sp_tor a
    inner join sp_tor_contract b on b.sp_tor_id = a. tor_id
    where  i_is_notor = 1
    and a.sp_emp_id = {$emp_id}
    ";

        $arrParam[] = $start;
        $arrParam[] = $limit;

        $sqlMain = "select *  from ({$sqlTempTable}) a WHERE a.row > ? and a.row <= ?";
        if (!empty($_SESSION['user_id']) && $_SESSION['user_id'] == 1 and isset($_REQUEST['sql'])) {
            echo $db->debugSql($sqlMain, $arrParam);
            exit();
        }
        $stmt = $db->QueryParam($sqlMain, $arrParam);
        $i = $start + 1;
        while ($row = $db->Fetch($stmt)) {
            $temp = array(
                "row" => $i++,
                "sp_tor_contract_id" => $row["sp_tor_contract_id"],
                "tor_id" => $row["tor_id"],
                "txtsp_emp_idID" => $row["txtsp_emp_idID"],
                "c_name" => $row["c_name"],
                "c_code" => $row["c_code"],
                "dc_department_id" => $row["dc_department_id"],
                "name_creditor" => $row["name_creditor"],
                "dc_creditor_id" => $row["dc_creditor_id"],
                "d_doc_date" => $date->extDateBuddha($row["d_doc_date"]),
                "f_total_amt" => number_format($row["f_total_amt"], 2),
            );
            ${$root}[] = $temp;
        }
        $sqlCount = "select count(*) as totalCount from ({$sqlTempTable}) a";

        $totalCount = $db->GetDataBySQL($sqlCount, array());
        echo json_encode(array("debug" => true, "totalCount" => $totalCount, $root => ${$root}));
        exit;
        break;

    case "LISTDTLPERIOD":
        ########################################### NEW LOAOD
        $root = "data";
        $data = array();

        $sqlMain = "SELECT b.f_value
                        , b.c_name AS dc_unit_name
                        , a.sp_tor_dtl_id
                        , a.sp_tor_id
                        , a.dc_creditor_id
                        , a.c_name
                        , a.dc_bg_budget_type_id
                        , a.po_expense_id
                        , a.f_net_unit_price
                        , a.f_net_total_price
                        , a.i_qty
                        , ISNULL(c.i_qty,0) AS i_qty2
                        , a.i_used
                        , a.i_balance
                        , a.f_unit_price
                    FROM dbo.sp_tor_dtl a
                    LEFT JOIN dbo.dc_unit_type b ON b.dc_unit_type_id=a.dc_unit_type_id
                    LEFT JOIN dbo.sp_tor_dtl_period c ON c.sp_tor_dtl_id = a.sp_tor_dtl_id AND c.sp_tor_hdr_period_id=?
                    WHERE a.sp_tor_id=?"; // . $wh . $util->viewDepartment('a', $_SESSION["dc_department_id"]);

        $stmt = $db->QueryParam($sqlMain, array($_REQUEST['sp_tor_hdr_period_id'], $_REQUEST['tor_id'])); //sp_tor_hdr_period_id
        $i = $start + 1;
        while ($row = $db->Fetch($stmt)) {
            $temp = array(
                "no" => $i++,
                "id" => intval($row["sp_tor_dtl_id"]),
                "c_name" => $row["c_name"],
                "dc_unit_name" => $row["dc_unit_name"],
                "f_net_unit_price" => number_format($row["f_net_unit_price"], 2),
                "f_net_total_price" => number_format($row["f_net_total_price"], 2),
                "i_qty" => intval($row["i_qty"]), //จำนวนทั้งหมด
                "i_qty2" => intval($row["i_qty2"]), // จำนวนในงวด
                "i_used" => intval($row["i_used"]),
                "i_balance" => intval($row["i_balance"]),
                "sp_tor_id" => intval($row["sp_tor_id"]),
                "po_expense_id" => intval($row["po_expense_id"]),
                "dc_bg_budget_type_id" => intval($row["dc_bg_budget_type_id"])
            );
            ${$root}[] = $temp;
        }

        echo json_encode(array("debug" => true, "totalCount" => $i, $root => ${$root}));
        exit();

        break;
    case "LISTDTLPERIODUSED":
        ###########################################
        $root = "data";
        $data = array();

        $sqlMain = "SELECT b.f_value
                        ,(select top 1  i_contract_status from sp_tor_contract cc where (select top 1  sp_tor_contract_id from sp_tor_hdr_period c where a.sp_tor_hdr_period_id = c.sp_tor_hdr_period_id )  =  cc.sp_tor_contract_id  ) as i_contract_status
                        , a.sp_tor_hdr_period_id
                        , a.sp_tor_dtl_period_id
                        , a.dc_unit_type_id
                        , b.c_name AS dc_unit_name
                        , a.sp_tor_dtl_id
                        , a.sp_tor_id
                        , (select c_code +' '+c_name from NMU_EIS..bg_expense where bg_expense_id = a.po_expense_id) as c_expense
                        , a.dc_creditor_id
                        , a.c_name
                        , a.dc_bg_budget_type_id
                        , a.po_expense_id
                        , a.i_qty
                        , a.inv_mode_id
                        , a.am_mode_id
                        , a.i_hire_type
                        , a.i_product_type
                        , a.i_is_inv
                        , a.i_is_item
                        , a.f_net_unit_price
                        , a.f_net_total_price
                    FROM sp_tor_dtl_period a
                    LEFT JOIN dc_unit_type b ON b.dc_unit_type_id=a.dc_unit_type_id
                    WHERE a.sp_tor_hdr_period_id = ? and  a.i_enabled = 1 ";

        $stmt = $db->QueryParam($sqlMain, array($_REQUEST['sp_tor_hdr_period_id']));
        $i = @$start + 1;
        $f_total_amt = 0;
        $qty = 0;
        while ($row = $db->Fetch($stmt)) {
            $f_total_amt += $row["f_net_total_price"];
            $qty += $row["i_qty"];
            $temp = array(
                "no" => $i++,
                "sp_tor_dtl_period_id" => intval($row["sp_tor_dtl_period_id"]),
                "sp_tor_hdr_period_id" => intval($row["sp_tor_hdr_period_id"]),
                "sp_tor_dtl_id" => intval($row["sp_tor_dtl_id"]),
                "c_name" => $row["c_name"],
                "c_expense" => $row["c_expense"],
                "i_contract_status" => $row["i_contract_status"],
                "dc_unit_type_id" => $row["dc_unit_type_id"],
                "dc_unit_name" => $row["dc_unit_name"],
                "f_net_unit_price" => number_format($row["f_net_unit_price"], 2),
                "f_net_total_price" => number_format($row["f_net_total_price"], 2),
                "i_qty" => intval($row["i_qty"]),
                "i_is_item" => intval($row["i_is_item"]),
                "i_qty_amt" => $qty,
                "i_hire_type" => intval($row["i_hire_type"]),
                "i_product_type" => intval($row["i_product_type"]),
                "inv_mode_id" => intval($row["inv_mode_id"]),
                "am_mode_id" => intval($row["am_mode_id"]),
                "i_is_inv" => intval($row["i_is_inv"]),
                "f_total_amt" => number_format($f_total_amt, 2),
                "sp_tor_id" => intval($row["sp_tor_id"]),
                "po_expense_id" => intval($row["po_expense_id"]),
                "dc_bg_budget_type_id" => intval($row["dc_bg_budget_type_id"])
            );
            ${$root}[] = $temp;
        }

        echo json_encode(array("debug" => true, "totalCount" => $i, $root => ${$root}));
        exit();

        break;
    //LISTDTLPERIODUSED
    case "LISTDTL":

        ###########################################
        $root = "data";
        $data = array();
        /* ALTER TABLE NMU_ERP.dbo.sp_tor_dtl ADD am_mode_id int;
          ALTER TABLE NMU_ERP.dbo.sp_tor_dtl ADD inv_mode_id int;
          ALTER TABLE NMU_ERP.dbo.sp_tor_dtl ADD sp_bg_mode_id int;
          ALTER TABLE NMU_ERP.dbo.sp_tor_dtl ADD f_peroid_amt decimal (18,2) ; */
        $sqlMain = "SELECT b.f_value
                        , b.c_name AS dc_unit_name
                        , a.dc_unit_type_id
                        , a.sp_tor_dtl_id
                        , a.sp_tor_id
                        , a.dc_creditor_id
                        , a.i_hire_type
                        , a.am_mode_id
                        , a.inv_mode_id
                        , a.sp_bg_mode_id
                        , a.f_peroid_amt
                        , a.i_is_inv
                        , isnull(a.i_product_type,0) as i_product_type
                        , a.c_name
                        , a.dc_bg_budget_type_id
                        , a.po_expense_id
                        , a.f_disc_price
                        , a.i_qty
                        , a.f_unit_price
                        , a.f_net_total_price
                        , a.i_pr_type1
                        , a.bg_reserve_money_id
                    FROM sp_tor_dtl a
                    LEFT JOIN dc_unit_type b ON b.dc_unit_type_id=a.dc_unit_type_id
                    WHERE a.sp_tor_id=?"; // . $wh . $util->viewDepartment('a', $_SESSION["dc_department_id"]);
        //  echo $sqlMain .'/*'; print_r($_REQUEST['tor_id']); echo '*/'; exit;
        $stmt = $db->QueryParam($sqlMain, array($_REQUEST['tor_id']));
        $i = @$start + 1;
        $total_sum = 0;
        while ($row = $db->Fetch($stmt)) {
            $total = $row["i_qty"] * $row["f_unit_price"];
            $temp = array(
                "no" => $i++,
                "id" => intval($row["sp_tor_dtl_id"]),
                "c_name" => $row["c_name"],
                "dc_unit_type_id" => $row["dc_unit_type_id"],
                "i_hire_type" => $row["i_hire_type"],
                "dc_unit_name" => $row["dc_unit_name"],
                "i_is_inv" => $row["i_is_inv"] == 1 ? true : false,
                "i_product_type" => $row["i_product_type"],
                "f_net_total_price" => number_format($row["f_net_total_price"], 2),
                "i_pr_type1" => $row["i_pr_type1"],
                "f_unit_price" => number_format($row["f_unit_price"], 2),
                "inv_mode_id" => intval($row["inv_mode_id"]),
                "am_mode_id" => intval($row["am_mode_id"]),
                "sp_bg_mode_id" => intval($row["sp_bg_mode_id"]),
                "f_peroid_amt" => intval($row["f_peroid_amt"]),
                "f_total_amt" => number_format($total, 2),
                "i_qty" => intval($row["i_qty"]),
                "sp_tor_id" => intval($row["sp_tor_id"]),
                "po_expense_id" => intval($row["po_expense_id"]),
                "dc_expense_budget_type_id" => intval($row["dc_bg_budget_type_id"]),
                "bg_reserve_money_id" => intval($row["bg_reserve_money_id"])
            );
            ${$root}[] = $temp;
            $total_sum += $total;
        }

        echo json_encode(array("debug" => true, 'totalSum' => $total_sum, "totalCount" => $i, $root => ${$root}));
        exit();

        break;
    case "UP_SP_TOR_DTL":

        $root = "data";
        $data = array();
        $msg = "";

        // ============== //
        $addField = null;
        $addValue = null;
        unset($data);
        unset($arrValue);
        // ============== //

        $data["sp_tor_id"] = $_REQUEST['id'] ?? null;
        $data["dc_bg_budget_type_id"] = $_REQUEST["dc_expense_budget_type_idTxtID"];
        $data["po_expense_id"] = $_REQUEST["po_expense_idID"];
        $data["i_hire_type"] = $_REQUEST["i_hire_type2ID"];

        if ($_REQUEST["i_hire_type2ID"] == 1) {
            $data["i_product_type"] = $_REQUEST["i_product_type2ID"] ?? null;
            $data["i_is_inv"] = $_REQUEST["i_is_inv"] ?? null;
        } else {
            $data["i_product_type"] = '';
            $data["i_is_inv"] = '';
        }
        //----------------------------------------------------------------------------
        if ($_REQUEST["i_product_type2ID"] == 1) {
            $data["inv_mode_id"] = $_REQUEST["inv_mode_idID"] ?? null;
            $data["am_mode_id"] = 0;
        } else {
            $data["inv_mode_id"] = 0;
            $data["am_mode_id"] = $_REQUEST["am_mode_idID"] ?? null;
        }
        $data["sp_bg_mode_id"] = 0; //$_REQUEST["sp_bg_mode_id"] ?? null;
        $data["f_net_total_price"] = str_replace(",", "", $_REQUEST["f_net_total_amt"] ?? null);
        $data["f_peroid_amt"] = 0; //str_replace(",", "", $_REQUEST["f_bg_peroid"] ?? null);
        //----------------------------------------------------------------------------
        $data["c_name"] = $_REQUEST["c_nameID"];
        $data["f_unit_price"] = $_REQUEST["f_unit_costID"];
        $data["i_qty"] = str_replace(",", "", $_REQUEST["i_qtyID"]) / 1;
        $data["dc_unit_type_id"] = $_REQUEST["dc_unit_type_idID"];

        $data["dc_user_update_id"] = $_SESSION["user_id"];
        $data["dc_user_update_cost_id"] = $_SESSION["dc_cost_id"];
        $data["d_update"] = date("Y-m-d H:i:s");

        if ($_REQUEST["dtl_id"] > 0) {
            foreach ($data as $fldA => $value) {
                if ($addField == ('am_mode_id' || 'inv_mode_id')) {
                    $arrValue[] = $value;
                    $addField .= ", {$fldA} = ?";
                } else {
                    $arrValue[] = ($value != "") ? $value : null;
                    $addField .= ", {$fldA} = ?";
                }
            }
            $arrValue[] = $_REQUEST["dtl_id"];
            $sql = "UPDATE sp_tor_dtl SET " . substr($addField, 1) . " WHERE sp_tor_dtl_id = ?";
            $stmt = $db->QueryParam($sql, $arrValue);
        } else {
            $data["dc_user_create_id"] = $_SESSION["user_id"];
            $data["dc_user_create_cost_id"] = $_SESSION["dc_cost_id"];
            $data["d_create"] = date("Y-m-d H:i:s");

            foreach ($data as $fld => $value) {
                //                if ($addField == ('am_mode_id' || 'inv_mode_id')) {
                //                    $arrValue[] = $value;
                //                    $addField .= ", {$fld}";
                //                    $addValue .= ", ?";
                //                } else {
                //                    $arrValue[] = ($value != "") ? $value : null;
                //                    $addField .= ", {$fld}";
                //                    $addValue .= ", ?";
                //                }
                $arrValue[] = ($value != "") ? $value : null;
                $addField .= ", {$fld}";
                $addValue .= ", ?";
            }

            $sql = "
            SET NOCOUNT ON
                INSERT INTO sp_tor_dtl (" . substr($addField, 1) . ") VALUES (" . substr($addValue, 1) . ");
                SELECT @@IDENTITY as id;";
            //            echo $sql;
            //            print_r($arrValue);
            //            exit();
            $stmt = $db->QueryParam($sql, $arrValue);
        }

        // ============== //
        $addField = null;
        $addValue = null;
        unset($data);
        unset($arrValue);
        // ============== //

        break;
    case "UPDATE_TOR_BG_CHECKING":
        $arrValue[] = $_REQUEST["bg_reserve_money_id"] ?? null;
        $arrValue[] = $_REQUEST["dc_expense_budget_type"] ?? null;
        $arrValue[] = $_REQUEST["hdr_id"] ?? null;
        $ii = $_REQUEST["ii"] ?? null;
        if ($ii == 1) {
            $iii = null;
        } else {
            $iii = $ii;
        }
        $sql = "UPDATE dbo.sp_tor SET bg_reserve_money" . $ii . "_id =? , dc_expense_budget_type" . $iii . "_id = ? WHERE tor_id = ?";
        $stmt = $db->QueryParam($sql, $arrValue);
        break;
    case "UPDATE_CONTRACT_BG_CHECKING": //แหล่งเงินที่ 1
        $arrValue[] = $_REQUEST["bg_reserve_money1_id"] ?? null;
        $arrValue[] = $_REQUEST["i_pr_type1"] ?? null;
        $arrValue[] = $_REQUEST["dc_expense_budget_type"] ?? null;
        $arrValue[] = str_replace(",", "", $_REQUEST["f_type_amt"] ?? null);
        $arrValue[] = $_REQUEST["sp_tor_contract_id"] ?? null;
        $ii = $_REQUEST["ii"] ?? null;
        if ($ii == 1) {
            $iii = null;
        } else {
            $iii = $ii;
        }
        $sql = "UPDATE dbo.sp_tor_contract SET bg_reserve_money" . $ii . "_id =? , i_pr_type1=? , dc_expense_budget_type" . $iii . "_id = ? , f_type_amt=? WHERE sp_tor_contract_id = ?";
        $stmt = $db->QueryParam($sql, $arrValue);
        break;
    case "UPDATE_TOR_BG":
        $arrValue = array();
        $ii = $_REQUEST["ii"] ?? null;
        $arrValue[] = $_REQUEST["bg_reserve_money_id"] ?? null;

        // sync จำนวนเงิน/แหล่งเงิน/ประเภทการจอง ของแหล่งนี้ลง sp_tor ด้วย (กันยอดเงิน f_typeN_amt หาย)
        $amtCol = "f_type" . ($ii == 1 ? "" : $ii) . "_amt";
        $btCol  = "dc_expense_budget_type" . ($ii == 1 ? "" : $ii) . "_id";
        $prCol  = "i_pr_type" . $ii;
        $bgSyncSql = "";
        if (isset($_REQUEST["f_type_amt"]) && $_REQUEST["f_type_amt"] !== "") {
            $bgSyncSql .= ", {$amtCol} = ?";
            $arrValue[] = str_replace(",", "", $_REQUEST["f_type_amt"]);
        }
        if (!empty($_REQUEST["dc_expense_budget_type_id"])) {
            $bgSyncSql .= ", {$btCol} = ?";
            $arrValue[] = $_REQUEST["dc_expense_budget_type_id"];
        }
        if (isset($_REQUEST["i_pr_type"]) && $_REQUEST["i_pr_type"] !== "") {
            $bgSyncSql .= ", {$prCol} = ?";
            $arrValue[] = $_REQUEST["i_pr_type"];
        }

        $planSql = "";
        if (isset($_REQUEST["plan_status"])) {
            $planSql = ", plan_status = ?, plan_code = ?, plan_seq = ?";
            $arrValue[] = $_REQUEST["plan_status"];
            $arrValue[] = $_REQUEST["plan_code"] ?? null;
            $arrValue[] = $_REQUEST["plan_seq"] ?? null;
        }
        // เซฟหมายเหตุที่พิมพ์ไว้ ตอนกดจองเงินด้วย
        $remakeSql = "";
        if (isset($_REQUEST["c_remake"])) {
            $remakeSql = ", c_remake = ?";
            $arrValue[] = $_REQUEST["c_remake"];
        }
        $arrValue[] = $_REQUEST["hdr_id"] ?? null;
        $sql = "UPDATE dbo.sp_tor SET bg_reserve_money" . $ii . "_id =?" . $bgSyncSql . $planSql . $remakeSql . " WHERE tor_id = ?";
        $stmt = $db->QueryParam($sql, $arrValue);
        break;
    case "UPDATE_TOR_DTL_BG":
        $arrValue[] = $_REQUEST["bg_reserve_money_id"] ?? null;
        $arrValue[] = $_REQUEST["sp_dtl_id"] ?? null;
        $sql = "UPDATE dbo.sp_tor_dtl SET bg_reserve_money_id =? WHERE sp_tor_dtl_id = ?";
        $stmt = $db->QueryParam($sql, $arrValue);
        break;
    case "Update_Dc_Tax_Customer_Pdf":
        // exit;
        $arrValue[] = $_REQUEST["i_is_upload"] ?? null;
        $arrValue[] = $_REQUEST["sp_tor_hdr_period_id"] ?? null;
        $sql = "UPDATE dbo.sp_tor_hdr_period SET i_is_upload =? WHERE sp_tor_hdr_period_id = ?";
        $stmt = $db->QueryParam($sql, $arrValue);
        break;
    case "UPDATE_CONTRACT_BG": //แหล่งเงินที่ 1
        $arrValue[] = $_REQUEST["bg_reserve_money1_id"] ?? null;
        $arrValue[] = $_REQUEST["i_pr_type1"] ?? null;
        $arrValue[] = str_replace(",", "", $_REQUEST["f_type_amt"] ?? null);
        $arrValue[] = $_REQUEST["sp_tor_contract_id"] ?? null;
        $sql = "UPDATE dbo.sp_tor_contract SET bg_reserve_money1_id =?, i_pr_type1=? , f_type_amt=? WHERE sp_tor_contract_id = ?";
        $stmt = $db->QueryParam($sql, $arrValue);
        break;
    case "UPDATE_CONTRACT2_BG": //แหล่งเงินที่ 2
        $arrValue[] = $_REQUEST["bg_reserve_money2_id"] ?? null;
        $arrValue[] = $_REQUEST["i_pr_type2"] ?? null;
        $arrValue[] = str_replace(",", "", $_REQUEST["f_type2_amt"] ?? null);
        $arrValue[] = $_REQUEST["sp_tor_contract_id"] ?? null;
        $sql = "UPDATE dbo.sp_tor_contract SET bg_reserve_money2_id =?, i_pr_type2=? ,  f_type2_amt=? WHERE sp_tor_contract_id = ?";
        $stmt = $db->QueryParam($sql, $arrValue);
        break;
    case "UPDATE_CONTRACT3_BG": //แหล่งเงินที่ 3
        $arrValue[] = $_REQUEST["bg_reserve_money3_id"] ?? null;
        $arrValue[] = $_REQUEST["i_pr_type3"] ?? null;
        $arrValue[] = str_replace(",", "", $_REQUEST["f_type3_amt"] ?? null);
        $arrValue[] = $_REQUEST["sp_tor_contract_id"] ?? null;
        $sql = "UPDATE dbo.sp_tor_contract SET bg_reserve_money3_id =?, i_pr_type3=? ,  f_type3_amt=? WHERE sp_tor_contract_id = ?";
        $stmt = $db->QueryParam($sql, $arrValue);
        break;
    case "UPDATE_CONTRACT_BG_OVERLAP2": //แหล่งเงินที่ 1
        $arrValue[] = $_REQUEST["bg_reserve_overlap_id"] ?? null;
        $arrValue[] = $_REQUEST["sp_tor_contract_id"] ?? null;
        /* เก็บทั้ง id และเลข/ปีใบกันจากรายการจองจริง เพื่อไม่ให้ใบที่ 2
         * หายหลัง reload และให้ preflight ตรวจสอบเลขใบกันได้ถูกต้อง */
        $sql = "UPDATE c
                SET c.bg_reserve_overlap_id = ?,
                    c.c_overlap2 = ro.c_code_overlap,
                    c.i_yyyy_overlap2 = CONVERT(varchar(10), ro.i_year),
                    c.i_overlap = 2,
                    c.d_update = GETDATE()
                FROM dbo.sp_tor_contract c
                LEFT JOIN NMU_EIS.dbo.bg_reserve_overlap ro
                  ON ro.bg_reserve_overlap_id = ?
                WHERE c.sp_tor_contract_id = ?";
        /* first parameter is the id being saved; the join and WHERE each need
         * their own parameter because QueryParam does not duplicate values. */
        $arrValue = array(
            $_REQUEST["bg_reserve_overlap_id"] ?? null,
            $_REQUEST["bg_reserve_overlap_id"] ?? null,
            $_REQUEST["sp_tor_contract_id"] ?? null
        );
        $stmt = $db->QueryParam($sql, $arrValue);
        break;
    case "UPDATE_CONTRACT_BG_OVERLAP": //แหล่งเงินที่ 1
        $arrValue[] = $_REQUEST["c_overlap"] ?? null;
        $arrValue[] = $_REQUEST["sp_tor_contract_id"] ?? null;
        $sql = "UPDATE dbo.sp_tor_contract set c_overlap=?, i_overlap = 1 WHERE sp_tor_contract_id = ?";
        $stmt = $db->QueryParam($sql, $arrValue);
        break;

    case "UPDATE_CONTRACT_BG_OVERLAP2_CHECK": //แหล่งเงินที่ 1
        $arrValue[] = $_REQUEST["bg_reserve_overlap_id"] ?? null;
        $arrValue[] = $_REQUEST["sp_check_period_hdr_id"] ?? null;
        $sql = "UPDATE dbo.sp_check_period_hdr set bg_reserve_overlap_id=?, i_overlap = 2 WHERE sp_check_period_hdr_id = ?";
        $stmt = $db->QueryParam($sql, $arrValue);
        break;
    case "UPDATE_CONTRACT_BG_OVERLAP_CHECK": //แหล่งเงินที่ 1
        $arrValue[] = $_REQUEST["c_overlap"] ?? null;
        $arrValue[] = $_REQUEST["sp_check_period_hdr_id"] ?? null;
        $sql = "UPDATE dbo.sp_check_period_hdr set c_overlap=?, i_overlap = 1 WHERE sp_check_period_hdr_id = ?";
        $stmt = $db->QueryParam($sql, $arrValue);
        break;
    case "UPDATE_CONTRACT_CLOSE_BG":
        $i = $_REQUEST["ii"] ?? null;
        $arrValue[] = 1;
        $arrValue[] = $_REQUEST["sp_tor_contract_id"] ?? null;
        $sql = "UPDATE dbo.sp_tor_contract SET bg_reserve_i_last{$i} =? WHERE sp_tor_contract_id = ?";
        $stmt = $db->QueryParam($sql, $arrValue);
        break;
    case "UP_SP_TOR_DTL1":

        $root = "data";
        $data = array();
        $msg = "";

        // ============== //
        $addField = null;
        $addValue = null;
        unset($data);
        unset($arrValue);
        // ============== //

        $data["sp_tor_id"] = $_REQUEST['id'] ?? null;
        $data["dc_bg_budget_type_id"] = $_REQUEST["dc_expense_budget_type_idTxtID"];
        $data["po_expense_id"] = $_REQUEST["po_expense_idID"];
        $data["i_hire_type"] = $_REQUEST["i_hire_type2ID"];

        if ($_REQUEST["i_hire_type2ID"] == 1) {
            $data["i_product_type"] = $_REQUEST["i_product_type2ID"] ?? null;
            $data["i_is_inv"] = 0;
        } else {
            $data["i_product_type"] = '';
            $data["i_is_inv"] = 0;
        }
        //----------------------------------------------------------------------------
        if ($_REQUEST["i_product_type2ID"] == 1) {
            $data["inv_mode_id"] = 0; //= $_REQUEST["inv_mode_idID"] ?? null;
            $data["am_mode_id"] = 0;
        } else {
            $data["inv_mode_id"] = 0;
            $data["am_mode_id"] = $_REQUEST["am_mode_idID"] ?? null;
        }
        $data["sp_bg_mode_id"] = 0; //$_REQUEST["sp_bg_mode_id"] ?? null;
        $data["f_net_total_price"] = 0; //= str_replace(",", "", $_REQUEST["f_net_total_amt"] ?? null);
        $data["f_peroid_amt"] = 0; //str_replace(",", "", $_REQUEST["f_bg_peroid"] ?? null);
        //----------------------------------------------------------------------------
        $data["c_name"] = $_REQUEST["c_nameID"];
        $data["f_unit_price"] = $_REQUEST["f_unit_costID"];
        $data["i_qty"] = str_replace(",", "", $_REQUEST["i_qtyID"]) / 1;
        $data["dc_unit_type_id"] = $_REQUEST["dc_unit_type_idID"];
        $data["i_pr_type1"] = $_REQUEST["i_pr_type1"] ?? null;

        $data["dc_user_update_id"] = $_SESSION["user_id"];
        $data["dc_user_update_cost_id"] = $_SESSION["dc_cost_id"];
        $data["d_update"] = date("Y-m-d H:i:s");

        if ($_REQUEST["dtl_id"] > 0) {
            foreach ($data as $fldA => $value) {
                if ($addField == ('am_mode_id' || 'inv_mode_id')) {
                    $arrValue[] = $value;
                    $addField .= ", {$fldA} = ?";
                } else {
                    $arrValue[] = ($value != "") ? $value : null;
                    $addField .= ", {$fldA} = ?";
                }
            }
            $arrValue[] = $_REQUEST["dtl_id"];
            $sql = "UPDATE sp_tor_dtl SET " . substr($addField, 1) . " WHERE sp_tor_dtl_id = ?";
            // /******echo sql******/
            // $sql = (@$sqlMain) ? $sqlMain : $sql;
            // $arr = (@$arrParam) ? $arrParam : ((@$arrValue) ? $arrValue : array());
            // $sql = str_replace('?', '#-#', $sql);
            // foreach ($arr as $fld => $value) {
            //  $sql = preg_replace('/#-#/', "'" . $value . "'", $sql, 1);
            // }
            // echo $sql; exit;
            // /********************/
            //             echo $sql . '/*';
            //            print_r($arrValue);
            //            echo '*/';
            //            exit;
            $stmt = $db->QueryParam($sql, $arrValue);
        } else {
            $data["dc_user_create_id"] = $_SESSION["user_id"];
            $data["dc_user_create_cost_id"] = $_SESSION["dc_cost_id"];
            $data["d_create"] = date("Y-m-d H:i:s");

            foreach ($data as $fld => $value) {
                //                if ($addField == ('am_mode_id' || 'inv_mode_id')) {
                //                    $arrValue[] = $value;
                //                    $addField .= ", {$fld}";
                //                    $addValue .= ", ?";
                //                } else {
                //                    $arrValue[] = ($value != "") ? $value : null;
                //                    $addField .= ", {$fld}";
                //                    $addValue .= ", ?";
                //                }
                $arrValue[] = ($value != "") ? $value : null;
                $addField .= ", {$fld}";
                $addValue .= ", ?";
            }

            $sql = "
                SET NOCOUNT ON
                    INSERT INTO sp_tor_dtl (" . substr($addField, 1) . ") VALUES (" . substr($addValue, 1) . ");
                    SELECT @@IDENTITY as id;";
            //            echo $sql;
            //            print_r($arrValue);
            //            exit();
            $stmt = $db->QueryParam($sql, $arrValue);
        }

        // ============== //
        $addField = null;
        $addValue = null;
        unset($data);
        unset($arrValue);
        // ============== //

        break;

    case "DELETE_TOR_DTL":
        $sql = "DECLARE  @sp_tor_dtl_id bigint =  ?
        INSERT INTO sp_tor_dtl_delete (sp_tor_dtl_id
        ,sp_tor_id
        ,c_name
        ,i_qty
        ,i_used
        ,i_balance
        ,dc_unit_type_id
        ,c_unit
        ,bg_reserve_money_id
        ,i_pr_type1
        ,dc_bg_budget_type_id
        ,i_product_type
        ,i_is_inv
        ,po_expense_id
        ,dc_creditor_id
        ,i_hire_type
        ,f_disc_price
        ,f_unit_price
        ,f_total_price
        ,f_net_disc_price
        ,f_net_unit_price
        ,f_net_total_price
        ,dc_user_create_id
        ,dc_user_create_cost_id
        ,dc_user_create_department_id
        ,d_create
        ,dc_user_update_id
        ,dc_user_update_cost_id
        ,dc_user_update_department_id
        ,d_update
        ,f_peroid_amt
        ,inv_mode_id
        ,am_mode_id
        ,sp_bg_mode_id
        )
        SELECT sp_tor_dtl_id
        , sp_tor_id
        , c_name
        , i_qty
        , i_used
        , i_balance
        , dc_unit_type_id
        , c_unit
        , bg_reserve_money_id
        , i_pr_type1
        , dc_bg_budget_type_id
        , i_product_type
        , i_is_inv
        , po_expense_id
        , dc_creditor_id
        , i_hire_type
        , f_disc_price
        , f_unit_price
        , f_total_price
        , f_net_disc_price
        , f_net_unit_price
        , f_net_total_price
        , dc_user_create_id
        , dc_user_create_cost_id
        , dc_user_create_department_id
        , d_create
        , dc_user_update_id
        , dc_user_update_cost_id
        , dc_user_update_department_id
        , d_update
        , f_peroid_amt
        , inv_mode_id
        , am_mode_id
        , sp_bg_mode_id
        FROM sp_tor_dtl
        WHERE sp_tor_dtl_id = @sp_tor_dtl_id ;

        DELETE sp_tor_dtl
        WHERE sp_tor_dtl_id = @sp_tor_dtl_id ;";
        $arrParam = array($_REQUEST["id"]);
        $stmt = $db->QueryParam($sql, $arrParam);

        break;
    case "LIST_POP_CREDITOR":
        $mode = @$_REQUEST["type"] ?? null;
        $filter = @$_REQUEST["filter"] ?? null;
        $value = @$_REQUEST["value"] ?? null;
        $i_read = @$_REQUEST["i_read"] ?? null;
        ###################
        $root = "data";
        $data = array();
        ###################
        $limit = @$_REQUEST["limit"] ?? null;
        $dir = @$_REQUEST["dir"] ?? null;
        $sort = @$_REQUEST["sort"] ?? null;
        $start = @$_REQUEST["start"] ?? null;

        function get($a) {
            return $a ?? 0;
        }

        if (!get($start)) {
            $start = 0;
        }
        if (!get($limit)) {
            $limit = 20;
        } else {
            $limit = ($limit + $start);
        }
        if (!get($dir)) {
            $dir = "DESC";
        }
        if (!get($sort)) {
            $sort = " s.c_code";
        }
        $keyin = "";
        $arrParam = array();
        $arrCountParam = array();

        $sqlTempTable = "SELECT
                            ROW_NUMBER() OVER (ORDER BY d_create DESC) AS row
                            ,dc_creditor_id
                        FROM NMU.dbo.dc_creditor
                        WHERE i_enable = 1 AND i_delete = 2 and i_key in(1)
                        -- and i_key =  1
            ";
        if ($mode == "SEARCH") {
            if ($filter && $filter !== "") {
                if ($filter === "c_tax_number_imp")
                    $sqlTempTable .= " and c_tax_number_imp like ?";
                else if ($filter === "c_name")
                    $sqlTempTable .= " and c_name like ?";
                $arrParam[] = "%{$value}%";
                $arrCountParam[] = "%{$value}%";
            }
        }

        $arrParam[] = $start;
        $arrParam[] = $limit;

        $sqlMain = "SELECT a.dc_creditor_id
                        ,isnull(s.c_tax_number_imp,'') as c_tax_number_imp
                        ,s.inv_name
                    FROM ({$sqlTempTable}) a
                    INNER JOIN NMU.dbo.dc_creditor s ON a.dc_creditor_id = s.dc_creditor_id
                    WHERE a.row > ? AND a.row <= ?";
        $stmt = $db->QueryParam($sqlMain, $arrParam);
        $i = $start + 1;
        while ($row = $db->Fetch($stmt)) {
            $temp = array(
                "no" => $i++,
                "dc_creditor_id" => $row["dc_creditor_id"],
                "c_tax_number_imp" => $row["c_tax_number_imp"],
                "c_name" => $row["inv_name"],
            );
            ${$root}[] = $temp;
        }
        $sqlCount = "SELECT COUNT(*) AS totalCount FROM ({$sqlTempTable}) a";
        $totalCount = $db->GetDataBySQL($sqlCount, $arrCountParam);
        echo json_encode(array("debug" => true, "totalCount" => $totalCount, $root => ${$root}));
        exit;
        break;
    case "LIST_POP_CREDITOR_VICTORY":
        $mode = @$_REQUEST["type"] ?? null;
        $filter = @$_REQUEST["filter"] ?? null;
        $value = @$_REQUEST["value"] ?? null;
        $i_read = @$_REQUEST["i_read"] ?? null;
        ###################
        $root = "data";
        $data = array();
        ###################
        $limit = @$_REQUEST["limit"] ?? null;
        $dir = @$_REQUEST["dir"] ?? null;
        $sort = @$_REQUEST["sort"] ?? null;
        $start = @$_REQUEST["start"] ?? null;

        function get($a) {
            return $a ?? 0;
        }

        if (!get($start)) {
            $start = 0;
        }
        if (!get($limit)) {
            $limit = 20;
        } else {
            $limit = ($limit + $start);
        }
        if (!get($dir)) {
            $dir = "DESC";
        }
        if (!get($sort)) {
            $sort = " s.c_code";
        }
        $keyin = "";
        $arrParam = array();
        $arrCountParam = array();
        $con = "";
        if ($mode == "SEARCH") {
            if ($filter && $filter !== "") {
                if ($filter === "c_tax_number_imp")
                    $con .= " and b.c_tax_number_imp like ?";
                if ($filter === "c_name")
                    $con .= " and b.c_name like ?";
                $arrParam[] = "%{$value}%";
                $arrCountParam[] = "%{$value}%";
            }
        }
        $sqlTempTable = "SELECT
                            ROW_NUMBER() OVER (ORDER BY a.dc_creditor_id DESC) AS row
                            ,a.dc_creditor_id
                        FROM sp_tor_victory a
                        INNER JOIN " . DB_NMU . " dc_creditor b ON a.dc_creditor_id = b.dc_creditor_id AND b.i_enable = 1 AND b.i_delete = 2
                        WHERE a.sp_tor_id = " . sqlInt($_REQUEST['id']) . "
                            AND EXISTS (SELECT 1 FROM sp_tor_bidder_dtl bd WHERE bd.sp_tor_bidder_dtl_id = a.sp_tor_bidder_dtl_id) -- ผู้ชนะที่ใบเสนอราคาหายไปแล้ว ห้ามเอามาลงนาม (ยอดจะเป็น 0)
                            AND (SELECT aa.dc_creditor_id FROM sp_tor_contract aa WHERE aa.i_enabled =1 and aa.dc_creditor_id = a.dc_creditor_id AND aa.sp_tor_id = " . sqlInt($_REQUEST['id']) . ") IS NULL
                            {$con}
                        GROUP BY a.dc_creditor_id";

        $arrParam[] = $start;
        $arrParam[] = $limit;

        $sqlMain = "SELECT
                        a.*
                        ,s.c_tax_number_imp
                        ,s.inv_name as c_name
                        ,(
                            SELECT SUM(f_unit_price*i_qty)
                            FROM sp_tor_victory aa
                            INNER JOIN sp_tor_bidder_dtl bb ON aa.sp_tor_bidder_dtl_id = bb.sp_tor_bidder_dtl_id AND bb.dc_creditor_id = a.dc_creditor_id
                            WHERE aa.sp_tor_id = " . sqlInt($_REQUEST['id']) . " and EXISTS (
                                            SELECT 1
                                            FROM sp_tor_dtl
                                            WHERE sp_tor_dtl.sp_tor_dtl_id = aa.sp_tor_dtl_id
                                        )
                            and aa.i_enabled = 1
                        )  AS f_total_price
                    FROM ({$sqlTempTable}) a
                    INNER JOIN NMU.dbo.dc_creditor s ON a.dc_creditor_id = s.dc_creditor_id
                    WHERE a.row > ? AND a.row <= ? and i_enable = 1";
        $stmt = $db->QueryParam($sqlMain, $arrParam);
        $i = $start + 1;
        while ($row = $db->Fetch($stmt)) {
            $temp = array(
                "no" => $i++,
                "dc_creditor_id" => $row["dc_creditor_id"],
                "c_tax_number_imp" => $row["c_tax_number_imp"],
                "c_name" => $row["c_name"],
                "f_total_price" => number_format($row["f_total_price"], 2),
            );
            ${$root}[] = $temp;
        }
        $sqlCount = "select count(*) as totalCount from ({$sqlTempTable}) a";

        $totalCount = $db->GetDataBySQL($sqlCount, $arrCountParam);
        echo json_encode(array("debug" => true, "totalCount" => $totalCount, $root => ${$root}));
        exit;
        break;
    case "LIST_TOR_DTL_ST0006": // creaditor in contract
        ###########################################
        $root = "data";
        $data = array();

        $sqlMain = "SELECT * FROM (
                        SELECT
                            a.sp_tor_dtl_id
                            , a.sp_tor_id
                            , a.c_name
                            , a.i_qty
                            , a.i_used
                            , a.i_balance
                            , a.dc_unit_type_id
                            , a.c_unit
                            , a.dc_bg_budget_type_id
                            ,(SELECT c_name FROM dc_unit_type aa WHERE a.dc_unit_type_id = aa.dc_unit_type_id) AS dc_unit_type_name
                            , a.i_product_type
                            , a.i_is_inv
                            , a.po_expense_id
                            , a.dc_creditor_id
                            , i_hire_type
                            , f_disc_price
                            , f_unit_price
                            , f_total_price
                            , f_net_disc_price
                            , f_net_unit_price
                            , f_net_total_price
                            ,(SELECT COUNT(aa.sp_tor_dtl_id) FROM sp_tor_victory aa WHERE a.sp_tor_dtl_id = aa.sp_tor_dtl_id) AS i_is_victory
                        FROM sp_tor_dtl a
                      --  INNER JOIN sp_tor_bidder_hdr h on h.sp_tor_bidder_hdr_id=a.sp_tor_bidder_hdr_id and h.i_enabled=1
                        WHERE a.sp_tor_id = ?
                    ) a ORDER BY a.i_is_victory";

        $arrParam[] = $_REQUEST['sp_tor_id'];
        $stmt = $db->QueryParam($sqlMain, $arrParam);
        $i = @$start + 1;
        while ($row = $db->Fetch($stmt)) {
            $temp = array(
                "no" => $i++,
                "sp_tor_dtl_id" => $row["sp_tor_dtl_id"],
                "sp_tor_id" => $row["sp_tor_id"],
                "c_name" => $row["c_name"],
                "i_qty" => $row["i_qty"],
                "i_used" => $row["i_used"],
                "i_balance" => $row["i_balance"],
                "dc_unit_type_id" => $row["dc_unit_type_id"],
                "dc_unit_type_name" => $row["dc_unit_type_name"],
                "dc_bg_budget_type_id" => $row["dc_bg_budget_type_id"],
                "i_product_type" => $row["i_product_type"],
                "i_is_inv" => $row["i_is_inv"],
                "po_expense_id" => $row["po_expense_id"],
                "dc_creditor_id" => $row["dc_creditor_id"],
                "i_hire_type" => $row["i_hire_type"],
                "f_disc_price" => $row["f_disc_price"],
                "i_is_victory" => $row["i_is_victory"] > 0 ? 1 : 0,
                "f_unit_price" => number_format($row["f_unit_price"], 2),
                "f_total_price" => number_format($row["i_qty"] * $row["f_unit_price"], 2),
            );
            ${$root}[] = $temp;
        }
        // print_r(${$root}); exit;
        echo json_encode(array("debug" => true, "totalCount" => $i, $root => ${$root}));
        exit();

        break;
    case "LIST_BIDDER_DTL_ST0006": // creaditor in contract
        ###########################################
        $root = "data";
        $data = array();

        $sqlMain = "SELECT
                        (SELECT aa.dc_creditor_id FROM sp_tor_victory aa WHERE b.sp_tor_dtl_id = aa.sp_tor_dtl_id) AS victory
                        ,sp_tor_bidder_dtl_id
                        ,a.dc_creditor_id
                        ,c.c_name AS dc_creditor_name
                        ,a.f_unit_price AS f_bid_unit_price
                        ,a.i_qty AS i_bid_qty
                        ,b.f_unit_price AS f_unit_price
                        ,b.i_qty
                        ,(SELECT c_name FROM dc_unit_type aa WHERE b.dc_unit_type_id = aa.dc_unit_type_id) AS dc_unit_type_name
                    FROM sp_tor_bidder_dtl a
                        INNER JOIN sp_tor_dtl b ON a.sp_tor_dtl_id = b.sp_tor_dtl_id
                        INNER JOIN NMU.dbo.dc_creditor c ON a.dc_creditor_id = c.dc_creditor_id
                    WHERE a.sp_tor_id = ? AND a.i_enabled = 1
                        AND a.sp_tor_dtl_id = ?
                    ORDER BY a.d_create DESC";

        $arrParam[] = $_REQUEST['sp_tor_id'];
        $arrParam[] = $_REQUEST['sp_tor_dtl_id'];
        // /******echo sql******/
        // $sql = (@$sqlMain) ? $sqlMain : $sql;
        // $arr = (@$arrParam) ? $arrParam : ((@$arrValue) ? $arrValue : array());
        // $sql = str_replace('?', '#-#', $sql);
        // foreach ($arr as $fld => $value) {
        //     $sql = preg_replace('/#-#/', "'" . $value . "'", $sql, 1);
        // }
        // echo $sql; exit;
        // /********************/
        $stmt = $db->QueryParam($sqlMain, $arrParam);
        $i = @$start + 1;
        while ($row = $db->Fetch($stmt)) {
            $temp = array(
                "no" => $i++,
                "CheckColumn" => $row["victory"] == $row["dc_creditor_id"] ? true : false,
                "i_is_victory" => $row["victory"] > 0 ? 1 : 0,
                "sp_tor_bidder_dtl_id" => $row["sp_tor_bidder_dtl_id"],
                "dc_creditor_id" => $row["dc_creditor_id"],
                "dc_creditor_name" => $row["dc_creditor_name"],
                "f_bid_unit_price" => number_format($row["f_bid_unit_price"], 2),
                "i_bid_qty" => $row["i_bid_qty"],
                "f_bid_total_price" => number_format($row["f_bid_unit_price"] * $row["i_bid_qty"], 2),
                "f_unit_price" => number_format($row["f_unit_price"], 2),
                "i_qty" => $row["i_qty"],
                "f_total_price" => number_format($row["f_unit_price"] * $row["i_qty"], 2),
                "dc_unit_type_name" => $row["dc_unit_type_name"],
            );
            ${$root}[] = $temp;
        }
        echo json_encode(array("debug" => true, "totalCount" => $i, $root => ${$root}));
        exit();

        break;
    case "ALL_BIDDER":
        $root = "data";
        $data = array();

        $sqlMain = "SELECT b.dc_creditor_id ,b.c_tax_number_imp, b.inv_name as c_name
            FROM sp_tor_bidder_dtl a
            INNER JOIN sp_tor_bidder_hdr h on h.sp_tor_bidder_hdr_id=a.sp_tor_bidder_hdr_id and h.i_enabled=1
            INNER JOIN NMU.dbo.dc_creditor b ON a.dc_creditor_id = b.dc_creditor_id
            WHERE h.sp_tor_id = ?";

        $arrParam[] = $_REQUEST['sp_tor_id'];
        $stmt = $db->QueryParam($sqlMain, $arrParam);
        $i = @$start + 1;

        ${$root}[] = array(
            "id" => "0",
            "c_name" => "- ไม่เลือก -"
        );

        while ($row = $db->Fetch($stmt)) {
            $temp = array(
                "id" => $row["dc_creditor_id"],
                "c_name" => $row["c_name"],
            );
            ${$root}[] = $temp;
        }

        echo json_encode(array("debug" => true, "totalCount" => $i, $root => ${$root}));
        exit();

        break;
    case "ALL_STATUS_MENU":
        $root = "data";
        $data = array(); // ประกาศ Array มารองรับข้อมูลไว้ก่อน ป้องกันกรณี Query ไม่พบข้อมูล

        $sqlMain = "SELECT
                    i.id,
                    (SELECT c_name FROM sp_status_hdr WHERE sp_status_hdr_id = i.sp_status_hdr_id) AS c_menu,
                    i.sp_status_hdr_id, i.i_forword, i.i_backword,
                    i.d_tor_status_date, i.d_tor_before_status_date
                FROM sp_tor_item i
                WHERE i.tor_id = ?
                ORDER BY i.id;";

        $arrParam = array($_REQUEST['id'] ?? null); // กำหนดค่า Parameter เป็น Array ให้ชัดเจน
        $stmt = $db->QueryParam($sqlMain, $arrParam);

        $totalCount = 0; // เริ่มนับจำนวนแถวจาก 0

        while ($row = $db->Fetch($stmt)) {
            $temp = array(
                "id" => $row["sp_status_hdr_id"],
                "c_name" => $row["c_menu"],
            );
            $data[] = $temp; // เก็บข้อมูลลงใน $data แทนการใช้ ${$root} เพื่อความคลีน
            $totalCount++;   // นับจำนวนแถวที่เจอจริงใน loop
        }

        // กำหนด Header ให้ Client/Browser ทราบว่าเป็นข้อมูลประเภท JSON
        header('Content-Type: application/json; charset=utf-8');

        // ส่งผลลัพธ์ออกไป โดยใช้ค่า $root ("data") เป็น Key ของ Array ข้อมูล
        echo json_encode(array(
            "debug" => true,
            "totalCount" => $totalCount,
            $root => $data
        ));

        exit();
        break;
    case "REVERSE_TO_NEWTOR":
        // ถอย PR กลับไปหน้า "จัดทำ PR" = ล้างสถานะ (tor_status_id = NULL) + ลบประวัติขั้นตอนทั้งหมด
        $id = sqlIdSafe($_REQUEST['id'] ?? null);
        if (!empty($id)) {
            // เก็บสถานะเดิมไว้ก่อนล้าง เพื่อใช้เป็น sp_status_hdr_id ของ sp_tor_delete (กัน FK พัง)
            $prevStatusId = $db->GetDataBySQL("SELECT tor_status_id FROM dbo.sp_tor WHERE tor_id = ?", array($id));
            $sql = "UPDATE dbo.sp_tor
                        SET tor_status_id = NULL
                          , tor_status_back_id = NULL
                          , i_step = NULL
                          , i_edit = NULL
                          , i_menu_edit = NULL
                          , i_forword = NULL
                          , i_backword = NULL
                          , dc_user_update_id = ?
                          , dc_user_update_cost_id = ?
                          , d_update = ?
                        WHERE tor_id = ?;
                    DELETE FROM sp_tor_item WHERE tor_id = ?;
                    DELETE FROM sp_tor_pa_item WHERE tor_id = ?;
                    DELETE FROM sp_tor_alert_item WHERE tor_id = ?;";
            $stmt = $db->QueryParam($sql, array(
                $_SESSION['user_id'], $_SESSION['dc_cost_id'], date('Y-m-d H:i:s'),
                $id, $id, $id, $id
            ));

            // บันทึกเหตุผลการถอยรายการ -> หน้า "จัดทำ PR" แสดง PR เป็นตัวแดง + (แก้ไข)
            // และ double click เพื่อดูหมายเหตุว่าต้องแก้ไขอะไร (โครงสร้างเดียวกับ mode Cancel_Tor / RETURNMENU)
            $db->QueryParam(
                "UPDATE sp_tor_delete SET i_enabled = 2 WHERE sp_tor_id = ? AND i_enabled = 1",
                array($id)
            );
            $spDel = array(
                "sp_tor_id" => $id,
                "sp_emp_id" => $_REQUEST['sp_emp_id'] ?? null,
                "sp_status_hdr_id" => $prevStatusId, // ใช้สถานะเดิมก่อนถอย (จัดทำ PR ไม่มีสถานะปลายทาง)
                "d_delete" => $info[3],
                "dc_user_delete_id" => $info[1],
                "dc_user_cost_delete_id" => $info[2],
                "c_comment" => $_REQUEST['c_comment_delete'] ?? null,
                "i_type_delete" => 3, // 3 = ถอยรายการ (reverse) ให้แก้ไข
                "i_enabled" => 1,     // ต้องส่ง 1 ตรง ๆ (คอลัมน์นี้ไม่มี default)
            );
            $spDelField = null;
            $spDelMark = null;
            $spDelValue = array();
            foreach ($spDel as $fld => $value) {
                $spDelField .= ", {$fld}";
                $spDelMark .= ", ?";
                $spDelValue[] = ($value === "" || $value === null) ? ($fld === "i_enabled" ? 1 : null) : $value;
            }
            $stmt2 = $db->QueryParam(
                "INSERT INTO sp_tor_delete (" . substr($spDelField, 1) . ") VALUES (" . substr($spDelMark, 1) . ");",
                $spDelValue
            );
        }
        $re_id = $id;
        break;
    case "RETURNMENU":
        $root = "data";
        $data = array();

        $stmt2 = true;
        $stmt3 = true;
        $sqlMain = "
                UPDATE sp_tor
                SET tor_status_id = ? "
                . " , dc_user_update_id =? "
                . " , dc_user_update_cost_id =? "
                . " , d_update = ?"
                . " WHERE tor_id = ?;"
                // ลบประวัติ step ที่เลยจุดที่ถอยไป เพื่อให้ re-forward เริ่มนับใหม่จากสถานะที่ถอยกลับมา
                // (ถ้าไม่ลบ UPDATENEXTSTEP จะคำนวณ step ถัดไปเพี้ยน เช่น ข้ามมอบหมายฝ่ายงานไปประกาศแผน e-GP)
                // เงื่อนไข id > (MAX id ของสถานะเป้าหมาย): ถ้าไม่พบสถานะเป้าหมาย subquery = NULL -> ไม่ลบอะไร (ปลอดภัย)
                . " DELETE FROM sp_tor_item"
                . "  WHERE tor_id = ?"
                . "    AND id > (SELECT MAX(id) FROM sp_tor_item WHERE tor_id = ? AND sp_status_hdr_id = ?);";

        $val = $_REQUEST['sp_status_hdr_id'] ?? null;
        $id = sqlIdSafe($_REQUEST['id'] ?? null);
//        echo $db->debugSql($sqlMain,  array($val,  $info[1],$info[2],$info[3],  $id));
//        exit();
        $stmt = $db->QueryParam($sqlMain, array(
            $val, $info[1], $info[2], $info[3], $id,
            $id, $id, $val,
        ));
        $re_id = $id;

        // บันทึกเหตุผลการถอยรายการ -> ให้เมนูปลายทาง (เช่น จัดสรรเงินงบประมาณ ST0001.1)
        // แสดง PR เป็นตัวแดง + (แก้ไข) และ double click เพื่อดูหมายเหตุว่าต้องแก้ไขอะไร
        // ปิด flag เดิม (ถ้ามี) กันซ้ำ แล้วค่อย insert รายการใหม่ (โครงสร้างเดียวกับ mode Cancel_Tor)
        $db->QueryParam(
            "UPDATE sp_tor_delete SET i_enabled = 2 WHERE sp_tor_id = ? AND i_enabled = 1",
            array($id)
        );
        $spDel = array(
            "sp_tor_id" => $id,
            "sp_emp_id" => $_REQUEST['sp_emp_id'] ?? null,
            "sp_status_hdr_id" => $val,
            "d_delete" => $info[3],
            "dc_user_delete_id" => $info[1],
            "dc_user_cost_delete_id" => $info[2],
            "c_comment" => $_REQUEST['c_comment_delete'] ?? null,
            "i_type_delete" => 3, // 3 = ถอยรายการ (reverse) ให้แก้ไข
            "i_enabled" => 1,     // ต้องส่ง 1 ตรง ๆ (คอลัมน์นี้ไม่มี default) ไม่งั้น list ที่กรอง i_enabled = 1 จะไม่เจอ
        );
        $spDelField = null;
        $spDelMark = null;
        $spDelValue = array();
        foreach ($spDel as $fld => $value) {
            $spDelField .= ", {$fld}";
            $spDelMark .= ", ?";
            // i_enabled ต้องยอมให้เป็น 0/1 ได้ ห้ามแปลงเป็น null
            $spDelValue[] = ($value === "" || $value === null) ? ($fld === "i_enabled" ? 1 : null) : $value;
        }
        $stmt2 = $db->QueryParam(
            "INSERT INTO sp_tor_delete (" . substr($spDelField, 1) . ") VALUES (" . substr($spDelMark, 1) . ");",
            $spDelValue
        );
        break;
    case "BIDDER_SELECT":
        $root = "data";
        $data = array();

        $sqlMain = "SELECT
            (SELECT isnull(aa.dc_creditor_id,0) FROM sp_tor_victory aa WHERE b.sp_tor_dtl_id = aa.sp_tor_dtl_id) AS victory
            ,sp_tor_bidder_dtl_id
            ,a.sp_tor_dtl_id
            ,a.dc_creditor_id
            ,b.c_name
            ,c.c_name AS dc_creditor_name
            ,a.f_unit_price AS f_bid_unit_price
            ,a.i_qty AS i_bid_qty
            ,b.f_unit_price AS f_unit_price
            ,b.i_qty
            ,(SELECT c_name FROM dc_unit_type aa WHERE b.dc_unit_type_id = aa.dc_unit_type_id) AS dc_unit_type_name
        FROM sp_tor_bidder_dtl a
            INNER JOIN sp_tor_dtl b ON a.sp_tor_dtl_id = b.sp_tor_dtl_id
            INNER JOIN NMU.dbo.dc_creditor c ON a.dc_creditor_id = c.dc_creditor_id
        WHERE a.sp_tor_id = ?  AND a.i_enabled = 1
            AND a.dc_creditor_id = ?	--AND a.sp_tor_dtl_id = '40255'
        ORDER BY a.d_create DESC";

        $arrParam[] = $_REQUEST['sp_tor_id'];
        $arrParam[] = $_REQUEST['dc_creditor_id'];
        $stmt = $db->QueryParam($sqlMain, $arrParam);
        $i = @$start + 1;

        while ($row = $db->Fetch($stmt)) {
            $temp = array(
                "no" => $i++,
                "CheckColumn" => $row["victory"] == $row["dc_creditor_id"] ? true : false,
                "i_is_victory" => $row["victory"] > 0 ? 1 : 0,
                "victory_id" => $row["victory"],
                "dc_creditor_id" => $row["dc_creditor_id"],
                "sp_tor_bidder_dtl_id" => $row["sp_tor_bidder_dtl_id"],
                "sp_tor_dtl_id" => $row["sp_tor_dtl_id"],
                "c_name" => $row["c_name"],
                "dc_creditor_name" => $row["dc_creditor_name"],
                "f_bid_unit_price" => number_format($row["f_bid_unit_price"], 2),
                "i_bid_qty" => $row["i_bid_qty"],
                "f_bid_total_price" => number_format($row["f_bid_unit_price"] * $row["i_bid_qty"], 2),
                "f_unit_price" => number_format($row["f_unit_price"], 2),
                "i_qty" => $row["i_qty"],
                "f_total_price" => number_format($row["f_unit_price"] * $row["i_qty"], 2),
                "dc_unit_type_name" => $row["dc_unit_type_name"],
            );
            ${$root}[] = $temp;
        }

        echo json_encode(array("debug" => true, "totalCount" => $i, $root => ${$root}));
        exit();

        break;
    case "LIST_BIDDER_DTL_in_TOR_DTL":
        $root = "data";
        $data = array();

        $sqlMain = "SELECT
                        (
                            SELECT sp_tor_bidder_dtl_id FROM sp_tor_bidder_dtl aa
                            WHERE aa.sp_tor_bidder_hdr_id = ?
                                AND aa.sp_tor_dtl_id = a.sp_tor_dtl_id
                                AND aa.i_enabled = 1
                                AND aa.dc_creditor_id = ?
                        ) AS sp_tor_bidder_dtl_id
                        ,CASE
                            WHEN (
                                SELECT sp_tor_dtl_id
                                FROM sp_tor_bidder_dtl aa
                                WHERE aa.sp_tor_bidder_hdr_id = ?
                                    AND aa.sp_tor_dtl_id = a.sp_tor_dtl_id
                                    AND aa.i_enabled = 1
                                    AND aa.dc_creditor_id = ?
                                ) IS NULL
                            THEN 0
                            ELSE 1
                        END AS CheckColumn
                        ,(
                            SELECT f_unit_price
                            FROM sp_tor_bidder_dtl aa
                            WHERE aa.sp_tor_bidder_hdr_id = ?
                                AND aa.sp_tor_dtl_id = a.sp_tor_dtl_id
                                AND aa.i_enabled = 1
                                AND aa.dc_creditor_id = ?
                        ) AS f_bid_unit_price
                        , sp_tor_dtl_id
                        , sp_tor_id
                        , c_name
                        , i_qty
                        , i_used
                        , i_balance
                        , dc_unit_type_id
                        , c_unit
                        , dc_bg_budget_type_id
                        , (select  c_name from dc_expense_budget_type where dc_expense_budget_type_id = a.dc_bg_budget_type_id ) as dc_expense_budget_type_name
                        , i_product_type
                        , i_is_inv
                        , po_expense_id
                        , dc_creditor_id
                        , i_hire_type
                        , f_disc_price
                        , f_unit_price
                        , f_total_price
                        , f_net_disc_price
                        , f_net_unit_price
                        , f_net_total_price
                        ,(
                            SELECT f_rate_vat
                            FROM sp_tor_bidder_dtl aa
                            WHERE aa.sp_tor_bidder_hdr_id = ? AND aa.sp_tor_dtl_id = a.sp_tor_dtl_id
                            AND aa.i_enabled = 1  AND aa.dc_creditor_id = ?
                        ) AS f_rate_vat
                        ,(
                            SELECT f_vat_amt
                            FROM sp_tor_bidder_dtl aa
                            WHERE aa.sp_tor_bidder_hdr_id = ? AND aa.sp_tor_dtl_id = a.sp_tor_dtl_id
                            AND aa.i_enabled = 1  AND aa.dc_creditor_id = ?
                        ) AS f_vat_amt
                        ,(
                            SELECT f_vat_edit_amt
                            FROM sp_tor_bidder_dtl aa
                            WHERE aa.sp_tor_bidder_hdr_id = ? AND aa.sp_tor_dtl_id = a.sp_tor_dtl_id
                            AND aa.i_enabled = 1  AND aa.dc_creditor_id = ?
                        ) AS f_vat_edit_amt
                        ,(
                            SELECT f_total_add_vat_amt
                            FROM sp_tor_bidder_dtl aa
                            WHERE aa.sp_tor_bidder_hdr_id = ? AND aa.sp_tor_dtl_id = a.sp_tor_dtl_id
                            AND aa.i_enabled = 1  AND aa.dc_creditor_id = ?
                        ) AS f_total_add_vat_amt

                    FROM sp_tor_dtl a
                    WHERE sp_tor_id= ?";

        $arrParam[] = $_REQUEST['sp_tor_bidder_hdr_id'];
        $arrParam[] = $_REQUEST['dc_creditor_id'];
        $arrParam[] = $_REQUEST['sp_tor_bidder_hdr_id'];
        $arrParam[] = $_REQUEST['dc_creditor_id'];
        $arrParam[] = $_REQUEST['sp_tor_bidder_hdr_id'];
        $arrParam[] = $_REQUEST['dc_creditor_id'];
        /* NEW OOOORR 1 */
        $arrParam[] = $_REQUEST['sp_tor_bidder_hdr_id'];
        $arrParam[] = $_REQUEST['dc_creditor_id'];
        /* NEW OOOORR 2 */
        $arrParam[] = $_REQUEST['sp_tor_bidder_hdr_id'];
        $arrParam[] = $_REQUEST['dc_creditor_id'];
        /* NEW OOOORR 3 */
        $arrParam[] = $_REQUEST['sp_tor_bidder_hdr_id'];
        $arrParam[] = $_REQUEST['dc_creditor_id'];
        /* NEW OOOORR 4 */
        $arrParam[] = $_REQUEST['sp_tor_bidder_hdr_id'];
        $arrParam[] = $_REQUEST['dc_creditor_id'];
        /* NEW OOOORR */
        $arrParam[] = $_REQUEST['sp_tor_id'];
        $stmt = $db->QueryParam($sqlMain, $arrParam);
        $i = @$start + 1;
        while ($row = $db->Fetch($stmt)) {
            $temp = array(
                "no" => $i++,
                "CheckColumn" => $row["CheckColumn"] == 1 ? true : false,
                "sp_tor_bidder_dtl_id" => $row["sp_tor_bidder_dtl_id"],
                "sp_tor_dtl_id" => $row["sp_tor_dtl_id"],
                "sp_tor_id" => $row["sp_tor_id"],
                "c_name" => $row["c_name"],
                "i_qty" => $row["i_qty"],
                "f_bid_unit_price" => $row["f_bid_unit_price"],
                "f_bid_total_price" => $row["f_bid_unit_price"] * $row["i_qty"],
                "i_used" => $row["i_used"],
                "i_balance" => $row["i_balance"],
                "dc_expense_budget_type_name" => $row["dc_expense_budget_type_name"],
                "dc_unit_type_id" => $row["dc_unit_type_id"],
                "c_unit" => $row["c_unit"],
                "dc_bg_budget_type_id" => $row["dc_bg_budget_type_id"],
                "i_product_type" => $row["i_product_type"],
                "i_is_inv" => $row["i_is_inv"],
                "po_expense_id" => $row["po_expense_id"],
                "dc_creditor_id" => $row["dc_creditor_id"],
                "i_hire_type" => $row["i_hire_type"],
                "f_disc_price" => $row["f_disc_price"],
                "f_unit_price" => number_format($row["f_unit_price"], 2),
                "f_rate_vat" => number_format($row["f_rate_vat"], 2),
                "f_vat_amt" => number_format($row["f_vat_amt"], 2),
                "f_vat_edit_amt" => number_format($row["f_vat_edit_amt"], 2),
                "f_total_add_vat_amt" => number_format($row["f_total_add_vat_amt"], 2),
                "f_total_price" => number_format($row["i_qty"] * $row["f_unit_price"], 2),
            );
            ${$root}[] = $temp;
        }
        // print_r(${$root}); exit;
        echo json_encode(array("debug" => true, "totalCount" => $i, $root => ${$root}));
        exit();

        break;
    case "CHECK_CREDITOR":
        $root = "data";
        $data = array();
        $sqlMain = "SELECT c_name FROM NMU.dbo.dc_creditor WHERE c_tax_number_imp = ? ORDER BY c_name";
        $arrParam[] = $_REQUEST['c_tax_number_imp'];
        $stmt = $db->QueryParam($sqlMain, $arrParam);
        $i = 0;
        while ($row = $db->Fetch($stmt)) {
            $temp = array(
                "no" => $i++,
                "dc_creditor_name" => $row["c_name"],
            );
            ${$root}[] = $temp;
        }
        // print_r(${$root}); exit;
        echo json_encode(
                array(
                    "success" => "Success",
                    "c_tax_number_imp" => $_REQUEST["c_tax_number_imp"],
                    "dc_creditor_name" => $_REQUEST["dc_creditor_name"],
                    "debug" => true,
                    "totalCount" => $i,
                    $root => ${$root}
                )
        );
        exit();

        break;
    case "ADD_CREDITOR":
        $root = "data";
        $data = array();
        $msg = "";
        // ============== //
        $addField = null;
        $addValue = null;
        unset($data);
        unset($arrValue);
        // ============== //
        $data["c_name"] = $_REQUEST["dc_creditor_name"];
        $data["c_tax_number_imp"] = $_REQUEST["c_tax_number_imp"];
        $data["i_enable"] = 1;
        $data["i_delete"] = 2;

        $data["dc_user_update_id"] = $_SESSION["user_id"];
        $data["dc_user_update_cost_id"] = $_SESSION["dc_cost_id"];
        $data["d_update"] = date("Y-m-d H:i:s");
        // if ($_REQUEST['sp_tor_bidder_hdr_id'] == null) {  // ****** ADD ******
        $data["dc_user_create_id"] = $_SESSION["user_id"];
        $data["dc_user_create_cost_id"] = $_SESSION["dc_cost_id"];
        $data["d_create"] = date("Y-m-d H:i:s");

        foreach ($data as $fld => $value) {
            $arrValue[] = ($value != "") ? $value : null;
            $addField .= ",
            {$fld}";
            $addValue .= ", ?";
        }

        $sql = "SET NOCOUNT ON
                INSERT INTO NMU.dbo.dc_creditor (" . substr($addField, 1) . ") VALUES (" . substr($addValue, 1) . ");";
        $stmt = $db->QueryParam($sql, $arrValue);
        // } else if ($_REQUEST['sp_tor_bidder_hdr_id'] > 0) { // ****** EDIT ******
        //     foreach ($data as $fldA => $value) {
        //         $arrValue[] = ($value != "") ? $value : null;
        //         $addField .= ", {$fldA} = ?";
        //     }
        //     $arrValue[] = $_REQUEST["sp_tor_bidder_hdr_id"];
        //     $sql = "UPDATE sp_tor_bidder_hdr SET " . substr($addField, 1) . " WHERE sp_tor_bidder_hdr_id = ?";
        //     $stmt = $db->QueryParam($sql, $arrValue);
        // }

        $addField = null;
        $addValue = null;
        unset($data);
        unset($arrValue);
        break;
    case "LIST_SP_TOR_BIDDER_HDR":
        $root = "data";
        $data = array();
        $sqlMain = "SELECT
                        a.sp_tor_bidder_hdr_id
                        , a.sp_tor_id
                        , a.dc_creditor_id
                        , b.c_tax_number_imp
                        , b.c_name AS dc_creditor_name
                        , CONVERT(VARCHAR,a.d_doc_date, 120) AS d_doc_date
                        , a.c_discription
                        , a.i_enabled
                        , isnull(a.i_is_guarantee,0) as i_is_guarantee
                        , a.d_doc_guarantee_ref
                        , CONVERT(VARCHAR,a.d_guarantee_date, 120) AS d_guarantee_date
                        , (select c_name from dc_bank where  a.dc_bank_id = dc_bank_id ) as dc_bank_name
                        , a.dc_bank_id
                        , isnull(a.f_total_guarantee,0) as f_total_guarantee
                        , a.dc_user_create_id
                        , a.dc_user_create_cost_id
                        , a.dc_user_create_department_id
                        , CONVERT(VARCHAR,a.d_create, 120) AS d_create
                        , a.dc_user_update_id
                        , a.dc_user_update_cost_id
                        , a.dc_user_update_department_id
                        , CONVERT(VARCHAR,a.d_update , 120) AS d_update
                        , (select count(sp_tor_bidder_dtl_id) from sp_tor_bidder_dtl aa where aa.sp_tor_bidder_hdr_id = a.sp_tor_bidder_hdr_id) AS bid_count
                    FROM sp_tor_bidder_hdr a
                    INNER JOIN NMU.dbo.dc_creditor b ON a.dc_creditor_id = b.dc_creditor_id
                    WHERE a.sp_tor_id = ? AND a.i_enabled = 1
                    ORDER BY a.d_create DESC";
        $stmt = $db->QueryParam($sqlMain, array($_REQUEST['sp_tor_id']));
        $i = @$start + 1;
        while ($row = $db->Fetch($stmt)) {
            $temp = array(
                "no" => $i++,
                "sp_tor_bidder_hdr_id" => $row["sp_tor_bidder_hdr_id"],
                "sp_tor_id" => $row["sp_tor_id"],
                "dc_creditor_id" => $row["dc_creditor_id"],
                "i_is_guarantee" => $row["i_is_guarantee"],
                "d_doc_guarantee_ref" => $row["d_doc_guarantee_ref"],
                "d_guarantee_date" => $row["d_guarantee_date"],
                "dc_bank_name" => $row["dc_bank_name"],
                "dc_bank_id" => $row["dc_bank_id"],
                "f_total_guarantee" => number_format($row["f_total_guarantee"], 2),
                "c_tax_number_imp" => $row["c_tax_number_imp"],
                "dc_creditor_name" => $row["dc_creditor_name"],
                "d_doc_date" => $date->extDateBuddha($row["d_doc_date"]),
                "c_discription" => $row["c_discription"],
                "i_enabled" => $row["i_enabled"],
                "dc_user_create_id" => $row["dc_user_create_id"],
                "dc_user_create_cost_id" => $row["dc_user_create_cost_id"],
                "dc_user_create_department_id" => $row["dc_user_create_department_id"],
                "d_create" => $date->extDateBuddha($row["d_create"]),
                "dc_user_update_id" => $row["dc_user_update_id"],
                "dc_user_update_cost_id" => $row["dc_user_update_cost_id"],
                "dc_user_update_department_id" => $row["dc_user_update_department_id"],
                "d_update" => $date->extDateBuddha($row["d_update"]),
                "bid_count" => $row["bid_count"],
            );
            ${$root}[] = $temp;
        }
        // print_r(${$root}); exit;
        echo json_encode(array("debug" => true, "totalCount" => $i, $root => ${$root}));
        exit();

        break;

    case "UP_SP_TOR_BIDDER_HDR":
        $root = "data";
        $data = array();
        $msg = "";
        // ============== //
        $addField = null;
        $addValue = null;
        unset($data);
        unset($arrValue);
        // ============== //

        $data["sp_tor_id"] = $_REQUEST["sp_tor_id"];
        $data["dc_creditor_id"] = $_REQUEST["dc_creditor_id"];
        $data["i_enabled"] = 1;

        $data["dc_user_update_id"] = $_SESSION["user_id"];
        $data["d_update"] = date("Y-m-d H:i:s");

        $f1 = $db->GetDataBySQL('select COUNT(*) from sp_tor_bidder_hdr  where i_enabled = 1 and sp_tor_id = ? and dc_creditor_id = ?', array($_REQUEST["sp_tor_id"], $_REQUEST["dc_creditor_id"]));
        if ($f1 > 0) {
            $stmt = false;
            $sql = "exists bidder ";
            break;
        } else if ($_REQUEST['sp_tor_bidder_hdr_id'] == null) {  // ****** ADD ******
            $data["dc_user_create_id"] = $_SESSION["user_id"];
            $data["dc_user_create_cost_id"] = $_SESSION["dc_cost_id"];
            $data["d_create"] = date("Y-m-d H:i:s");
            $data["i_is_guarantee"] = $_REQUEST["i_is_guarantee"] ?? null;
            $data["d_doc_guarantee_ref"] = $_REQUEST["d_doc_guarantee_ref"] ?? null;
            $data["d_guarantee_date"] = $date->bc_to_ad($_REQUEST['d_guarantee_date']) ?? null;
            $data["dc_bank_id"] = $_REQUEST["dc_bank_id"] ?? null;
            $data["f_total_guarantee"] = str_replace(",", "", $_REQUEST["f_total_guarantee"]) ?? null;
            // $_REQUEST["f_total_guarantee"];
            unset($arrValue);
            foreach ($data as $fld => $value) {
                $arrValue[] = ($value != "") ? $value : null;
                $addField .= ", {$fld}";
                $addValue .= ", ?";
            }

            $sql = "
                    SET NOCOUNT ON
                    UPDATE sp_tor_dtl set c_name = '" . sqlStr($_REQUEST['c_name']) . "' where sp_tor_id = " . sqlInt($_REQUEST['sp_tor_id']) . "
                    INSERT INTO sp_tor_bidder_hdr (" . substr($addField, 1) . ") VALUES (" . substr($addValue, 1) . ");";
            $stmt = $db->QueryParam($sql, $arrValue);
        } else if ($_REQUEST['sp_tor_bidder_hdr_id'] > 0) { // ****** EDIT ******
            foreach ($data as $fldA => $value) {
                $arrValue[] = ($value != "") ? $value : null;
                $addField .= ", {$fldA} = ?";
            }
            $arrValue[] = $_REQUEST["sp_tor_bidder_hdr_id"];
            $sql = "UPDATE sp_tor_bidder_hdr SET " . substr($addField, 1) . " WHERE sp_tor_bidder_hdr_id = ?";

            $stmt = $db->QueryParam($sql, $arrValue);
        }

        $addField = null;
        $addValue = null;
        unset($data);
        unset($arrValue);

        break;
    case "DELETE_SP_TOR_BIDDER_HDR":
        $sql = "update sp_tor_bidder_hdr set i_enabled =2
                WHERE sp_tor_bidder_hdr_id = ? ;
                update sp_tor_bidder_dtl set i_enabled =2
                WHERE sp_tor_bidder_hdr_id = ? ;";
        $arrValue[] = $_REQUEST['id'] ?? null;
        $arrValue[] = $_REQUEST['id'] ?? null;
        $stmt = $db->QueryParam($sql, $arrValue);
        break;
    case "DELETE_SP_TOR_BIDDER_DTL":
        // ไม่ลบ sp_tor_victory ที่อ้างถึง: ถ้าเสนอราคาใหม่ในรายการเดิม/เจ้าหนี้เดิม UP_SP_TOR_BIDDER_DTL จะ re-point ผู้ชนะไปแถวใหม่ให้เอง
        $sql = "DELETE sp_tor_bidder_dtl
                    WHERE sp_tor_bidder_dtl_id = ? ;";
        $arrValue[] = $_REQUEST['id'] ?? null;
        $stmt = $db->QueryParam($sql, $arrValue);
        break;
    case "UP_SP_TOR_VICTORY":
        $root = "data";
        $data = array();

        $mode = $_REQUEST["mode"];
        $arrParam = array();
        $addField = null;
        $addValue = null;
        $arrValue = array();
        $Arr = json_decode($_REQUEST["data"], true);
        foreach ($Arr as $fldd) {

            $data["sp_tor_id"] = $fldd["sp_tor_id"];
            $data["sp_tor_dtl_id"] = $fldd["sp_tor_dtl_id"];
            $data["sp_tor_bidder_dtl_id"] = $fldd["sp_tor_bidder_dtl_id"];
            $data["dc_creditor_id"] = $fldd["dc_creditor_id"];
            $data["c_name"] = $fldd["c_name"];
            $data["i_enabled"] = 1;

            $data["dc_user_update_id"] = $_SESSION["user_id"];
            $data["dc_user_update_cost_id"] = $_SESSION["dc_cost_id"];
            $data["d_update"] = date("Y-m-d H:i:s");
            $data["dc_user_create_id"] = $_SESSION["user_id"];
            $data["dc_user_create_cost_id"] = $_SESSION["dc_cost_id"];
            $data["d_create"] = date("Y-m-d H:i:s");

            foreach ($data as $fld => $value) {
                $arrValue[] = ($value != "") ? $value : null;
                $addField .= ",
                {$fld}";
                $addValue .= ", ?";
            }

            $sql = "
                    SET NOCOUNT ON
                    INSERT INTO sp_tor_victory (" . substr($addField, 1) . ") VALUES (" . substr($addValue, 1) . ");
                    SELECT @@IDENTITY as id;";

            $stmt = $db->QueryParam($sql, $arrValue);
            $ss_id = $db->Fetch($stmt);
            $re_id = $ss_id["id"];

            $addField = null;
            $addValue = null;
            unset($data);
            unset($arrValue);
        }
        break;
    case "DELETE_SP_TOR_VICTORY":

        $sql = "DELETE sp_tor_victory
                    WHERE sp_tor_bidder_dtl_id = ?";
        $arrParam = array($_REQUEST["id"]);
        $stmt = $db->QueryParam($sql, $arrParam);

        break;
    case "UP_SP_TOR_BIDDER_DTL":
        $root = "data";
        $data = array();

        $mode = $_REQUEST["mode"];
        $arrParam = array();
        $addField = null;
        $addValue = null;
        $arrValue = array();
        $Arr = json_decode($_REQUEST["data"], true);
        //       print_r($Arr);
        //        exit();
        foreach ($Arr as $fldd) {

            $data["sp_tor_bidder_hdr_id"] = $fldd["sp_tor_bidder_hdr_id"];
            $data["sp_tor_id"] = $fldd["sp_tor_id"];
            $data["sp_tor_dtl_id"] = $fldd["sp_tor_dtl_id"];
            $data["dc_creditor_id"] = $fldd["dc_creditor_id"];
            $data["dc_unit_type_id"] = $fldd["dc_unit_type_id"];
            $data["c_name"] = $fldd["c_name"];
            $data["i_qty"] = $fldd["i_qty"];
            $data["f_unit_price"] = str_replace(",", "", $fldd["f_unit_price"]);
            /*       [f_rate_vat] => 7.00
              [f_vat_amt] => 70.00
              [f_vat_edit_amt] => 0.02
              [f_total_add_vat_amt] => 1069.98
             */
            $data["f_rate_vat"] = str_replace(",", "", $fldd["f_rate_vat"]);
            $data["f_vat_amt"] = str_replace(",", "", $fldd["f_vat_amt"]);
            $data["f_vat_edit_amt"] = str_replace(",", "", $fldd["f_vat_edit_amt"]);
            $data["f_total_add_vat_amt"] = str_replace(",", "", $fldd["f_total_add_vat_amt"]);
            $data["f_unit_price"] = str_replace(",", "", $fldd["f_unit_price"]);
            $data["i_enabled"] = 1;

            $data["dc_user_update_id"] = $_SESSION["user_id"];
            $data["dc_user_update_cost_id"] = $_SESSION["dc_cost_id"];
            $data["d_update"] = date("Y-m-d H:i:s");

            $data["dc_user_create_id"] = $_SESSION["user_id"];
            $data["dc_user_create_cost_id"] = $_SESSION["dc_cost_id"];
            $data["d_create"] = date("Y-m-d H:i:s");

            foreach ($data as $fld => $value) {
                $arrValue[] = ($value != "") ? $value : null;
                $addField .= ",
                {$fld}";
                $addValue .= ", ?";
            }

            $sql = "
                    SET NOCOUNT ON
                    INSERT INTO sp_tor_bidder_dtl (" . substr($addField, 1) . ") VALUES (" . substr($addValue, 1) . ");
                    SELECT @@IDENTITY as id;";
            //            echo $sql;
            //            print_r($arrValue);
            //            exit();

            $stmt = $db->QueryParam($sql, $arrValue);
            $ss_id = $db->Fetch($stmt);
            $re_id = $ss_id["id"];

            // ผู้ชนะ (sp_tor_victory) ของรายการ/เจ้าหนี้เดียวกัน ที่ชี้ไปแถวเสนอราคาที่ถูกลบไปแล้ว (กำพร้า)
            // -> ย้ายมาชี้แถวใหม่นี้ ไม่งั้นตอนลงนามสัญญา ยอดสัญญา = SUM(bidder x victory) ได้ NULL/0
            if (!empty($re_id)) {
                $db->QueryParam("UPDATE v SET v.sp_tor_bidder_dtl_id = ?
                                 FROM sp_tor_victory v
                                 WHERE v.sp_tor_id = ? AND v.sp_tor_dtl_id = ? AND v.dc_creditor_id = ? AND v.i_enabled = 1
                                   AND NOT EXISTS (SELECT 1 FROM sp_tor_bidder_dtl b WHERE b.sp_tor_bidder_dtl_id = v.sp_tor_bidder_dtl_id)",
                        array($re_id, $fldd["sp_tor_id"], $fldd["sp_tor_dtl_id"], $fldd["dc_creditor_id"]));
            }

            $addField = null;
            $addValue = null;
            unset($data);
            unset($arrValue);
        }
        break;

    case "TOR_VICTORY":

        $root = "data";
        $data = array();

        $sqlMain = "SELECT
                        a.sp_tor_id
                        ,a.dc_creditor_id
                        ,b.c_name AS dc_creditor_name
                        ,a.i_enabled
                    FROM  sp_tor_victory a
                    INNER JOIN NMU.dbo.dc_creditor b ON a.dc_creditor_id = b.dc_creditor_id
                    WHERE a.i_enabled = 1 AND b.i_enable = 1 AND a.sp_tor_id = ?";

        $arrParam = array($_REQUEST["sp_tor_id"]);
        $stmt = $db->QueryParam($sqlMain, $arrParam);
        $i = 0;
        while ($row = $db->Fetch($stmt)) {
            $i++;
            $temp = array(
                "no" => $i,
                "id" => $i,
                "sp_tor_id" => intval($row["sp_tor_id"]),
                "dc_creditor_id" => $row["dc_creditor_id"],
                "dc_creditor_id_old" => $row["dc_creditor_id"],
                "dc_creditor_name" => $row["dc_creditor_name"],
                "i_enabled" => $row["i_enabled"],
            );
            ${$root}[] = $temp;
        }

        echo json_encode(array("debug" => true, "totalCount" => $i, $root => ${$root}));
        exit();
        break;
    case "UPDATE_TOR_VICTORY":
        // echo $_REQUEST["sp_tor_id"]; exit;
        // echo $_REQUEST["dc_bg_budget_type_id"];
        // echo '<br>'.$_REQUEST["i_enabled"];
        // echo '<br>'.$_REQUEST["dc_expense_budget_type_id"]; exit;
        ###########################################
        $root = "data";
        $data = array();
        $msg = "";

        // ============== //
        $addField = null;
        $addValue = null;
        unset($data);
        unset($arrValue);
        // ============== //
        $DATA = $db->GetDataBySQL('select COUNT(sp_tor_id) AS data_num from sp_tor_victory where sp_tor_id = ? and dc_creditor_id = ? and i_enabled = 1', array($_REQUEST["sp_tor_id"], $_REQUEST["dc_creditor_id_old"]));
        // echo $DATA ; exit;
        $data["sp_tor_id"] = $_REQUEST["sp_tor_id"];
        $data["dc_creditor_id"] = $_REQUEST["dc_creditor_id"];
        $data["c_name"] = $_REQUEST["dc_creditor_name"];
        $data["i_enabled"] = $_REQUEST["i_enabled"];

        $data["dc_user_update_id"] = $_SESSION["user_id"];
        $data["dc_user_update_cost_id"] = $_SESSION["dc_cost_id"];
        $data["d_update"] = date("Y-m-d H:i:s");
        if ($DATA > 0) {
            foreach ($data as $fldA => $value) {
                $arrValue[] = ($value != "") ? $value : null;
                $addField .= ", {$fldA} = ?";
            }
            $arrValue[] = $_REQUEST["sp_tor_id"];
            $arrValue[] = $_REQUEST["dc_creditor_id_old"];
            $sql = "UPDATE sp_tor_victory SET " . substr($addField, 1) . " WHERE sp_tor_id = ? and dc_creditor_id = ?";
            // echo $sql .'/*'; print_r($arrValue); echo '*/'; exit;
            $stmt = $db->QueryParam($sql, $arrValue);
        } else {
            $data["dc_user_create_id"] = $_SESSION["user_id"];
            $data["dc_user_create_cost_id"] = $_SESSION["dc_cost_id"];
            $data["d_create"] = date("Y-m-d H:i:s");

            foreach ($data as $fld => $value) {
                $arrValue[] = ($value != "") ? $value : null;
                $addField .= ", {$fld}";
                $addValue .= ", ?";
            }

            $sql = "
                    SET NOCOUNT ON
                    INSERT INTO sp_tor_victory (" . substr($addField, 1) . ") VALUES (" . substr($addValue, 1) . ");
                    SELECT @@IDENTITY as id;";
            // echo $sql .'/*'; print_r($arrValue); echo '*/'; exit;
            $stmt = $db->QueryParam($sql, $arrValue);
        }

        $addField = null;
        $addValue = null;
        unset($data);
        unset($arrValue);

        break;
    case "DELETE_TOR_VICTORY":
        $sql = "DELETE sp_tor_victory
            WHERE sp_tor_id = ? and dc_creditor_id = ?";
        $arrValue[] = $_REQUEST["tor_id"];
        $arrValue[] = $_REQUEST["dc_creditor_id"];
        // echo $sql .'/*'; print_r($arrValue); echo '*/'; exit;
        $stmt = $db->QueryParam($sql, $arrValue);
        break;
    case "CANCEL_SIGNED_CONTRACT":
        header('Content-Type: application/json; charset=utf-8');
        $contractId = (int)($_POST['sp_tor_contract_id'] ?? 0);
        $torId = (int)($_POST['tor_id'] ?? 0);
        $reason = trim((string)($_POST['reason'] ?? ''));
        if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !$contractId || !$torId || $reason === '' || mb_strlen($reason, 'UTF-8') > 1000) {
            echo json_encode(['success' => false, 'msg' => 'กรุณาระบุเหตุผลการยกเลิกไม่เกิน 1,000 ตัวอักษร']);
            exit;
        }
        $updateSql = "UPDATE dbo.sp_tor_contract
                         SET i_enabled = 2, reasion_cancle = ?, d_update = GETDATE()
                       WHERE sp_tor_contract_id = ? AND i_enabled = 1";
        $stmt = sqlsrv_query($db->conn, $updateSql, [$reason, $contractId]);
        $result = false;
        if ($stmt !== false) {
            sqlsrv_free_stmt($stmt);
            $check = sqlsrv_query($db->conn, "SELECT i_enabled FROM dbo.sp_tor_contract WHERE sp_tor_contract_id = ?", [$contractId]);
            $row = $check ? sqlsrv_fetch_array($check, SQLSRV_FETCH_ASSOC) : false;
            if ($check) sqlsrv_free_stmt($check);
            $result = ['updated' => ($row && (int)$row['i_enabled'] === 2) ? 1 : 0,
                       'success' => ($row && (int)$row['i_enabled'] === 2) ? 1 : 0];
        }
        if (!$result) {
            error_log('CANCEL_SIGNED_CONTRACT ' . $contractId . ': ' . json_encode(sqlsrv_errors()));
        }
        $messages = [50001 => 'ยังไม่ได้เพิ่มคอลัมน์เหตุผลยกเลิกสัญญา'];
        $ok = $result && (int)$result['success'] === 1 && (int)$result['updated'] === 1;
        echo json_encode(['success' => $ok, 'updated' => (int)($result['updated'] ?? 0), 'error_code' => $ok ? null : 'CONTRACT_NOT_UPDATED', 'msg' => $ok ? 'ยกเลิกสัญญาเรียบร้อยแล้ว' : 'ไม่สามารถปรับสถานะสัญญาเป็นไม่ใช้งานได้ กรุณาตรวจสอบเลขสัญญาและโหลดข้อมูลใหม่']);
        exit;

    case "UP_SP_TOR_CONTRACT":
        require_once __DIR__ . '/ContractProductTypeGuard.php';
        $productTypeError = contractProductTypeError($db, intval($_REQUEST['sp_tor_id'] ?? 0));
        if ($productTypeError !== '') {
            echo json_encode(array('success'=>false,'reval'=>1,'msg'=>$productTypeError));
            exit;
        }


        //  print_r($data);
        // exit();

        $root = "data";
        $data = array();
        $msg = "";
        // ============== //
        $addField = null;
        $addValue = null;
        unset($data);
        unset($arrValue);
        // ============== //

        $data["sp_tor_id"] = $_REQUEST["sp_tor_id"];
        // $data["c_doc_ref"] = $_REQUEST["c_contract_no"];
        $data['d_doc_date'] = !empty($_REQUEST['d_contract_date']) ? $date->bc_to_ad($_REQUEST['d_contract_date']) : null;
        $data['d_due_date'] = !empty($_REQUEST['d_due_date']) ? $date->bc_to_ad($_REQUEST['d_due_date']) : null;
        $data["c_name"] = $_REQUEST["c_name"];
        $data["c_code"] = $_REQUEST["c_code"];
        $data["dc_creditor_id"] = $_REQUEST["dc_creditor_id"];
        $data["f_total_amt"] = str_replace(",", "", $_REQUEST["f_total"]);
        $data["i_is_po"] = (@$_REQUEST["i_is_po"] == null) ? 0 : @$_REQUEST["i_is_po"];
        $data["i_is_period"] = (@$_REQUEST["i_is_period"] == null) ? 0 : @$_REQUEST["i_is_period"];
        $data['i_delivery'] = $_REQUEST["i_day"] ?? null;
        $data['i_working_day'] = $_REQUEST["i_working_day"] ?? null;
        $data['i_is_join_venture'] = $_REQUEST["i_is_join_venture"] ?? null;
        // echo $data["i_is_po"] ;exit;
        if (@$_REQUEST["i_is_bank_warranty0"] == 1) {
            $data["i_is_warranty"] = null;
            $data["cashiercheque_on"] = null;
            $data["i_is_warranty_book"] = null;
        } else {
            $data["i_is_warranty"] = @$_REQUEST["i_is_bank_warranty"];
            $data["cashiercheque_on"] = @$_REQUEST["i_is_cashiercheque_warranty"];
            $data["i_is_warranty_book"] = @$_REQUEST["i_is_bank_warranty1"];
        }

        if (@$_REQUEST["i_is_expense_monthly"] == 1) {
            $data["i_is_monthly"] = @$_REQUEST["i_is_expense_monthly"];
        } else {
            $data["i_is_monthly"] = null;
        }

        if (@$_REQUEST["i_is_bank_warranty"] == 1) {
            $data["book_no"] = $_REQUEST["c_books_receipt"] ?? null;
            $data["book_seq"] = $_REQUEST["c_receipt_no"] ?? null;
            $data["d_book_date"] = !empty($_REQUEST['d_doc_date']) ? $date->bc_to_ad($_REQUEST['d_doc_date']) : null;
            $data["f_warranty_amt"] = str_replace(',', '', $_REQUEST["f_warranty_amt"]);
            $data["c_remark"] = $_REQUEST["c_comment"];
        } else {
            $data["book_no"] = null;
            $data["book_seq"] = null;
            $data["d_book_date"] = null;
            $data["i_is_percen"] = null;
            $data["f_warranty_amt"] = null;
            $data["c_remark"] = null;
        }

        if (@$_REQUEST["i_is_cashiercheque_warranty"] == 1) {
            $data["cashiercheque_on"] = $_REQUEST["c_books_cashiercheque"] ?? ($_REQUEST["c_receipt_cashiercheque"] ?? 1);
            $data["cashiercheque_seq"] = $_REQUEST["c_receipt_cashiercheque"] ?? null;
            $data["d_cashiercheque_data"] = !empty($_REQUEST['d_cashiercheque_date']) ? $date->bc_to_ad($_REQUEST['d_cashiercheque_date']) : null;
            $data["f_warranty_cashiercheque"] = str_replace(',', '', $_REQUEST["f_cashiercheque_warranty_amt2"]);
            $data["c_remark_cashiercheque"] = $_REQUEST["c_comment2"];
        } else {
            $data["cashiercheque_on"] = null;
            $data["cashiercheque_seq"] = null;
            $data["d_cashiercheque_data"] = null;
            $data["i_is_percen"] = null;
            $data["f_warranty_cashiercheque"] = null;
            $data["c_remark_cashiercheque"] = null;
        }

        if (@$_REQUEST["i_is_bank_warranty1"] == 1) {
            $data["book_warranty_no"] = $_REQUEST["c_doc_no"];
            $data["d_book_warranty_date"] = !empty($_REQUEST['d_doc_date1']) ? $date->bc_to_ad($_REQUEST['d_doc_date1']) : null;
            $data["dc_bank_id"] = $_REQUEST["dc_bank_id"];
            $data["f_book_warranty_amt"] = str_replace(',', '', $_REQUEST["f_warranty_amt1"]);
            $data["d_book_warranty_end"] = !empty($_REQUEST['d_expire_warranty']) ? $date->bc_to_ad($_REQUEST['d_expire_warranty']) : null;
            $data["c_remark1"] = $_REQUEST["c_comment1"];
        } else {
            $data["book_warranty_no"] = null;
            $data["d_book_warranty_date"] = null;
            $data["dc_bank_id"] = null;
            $data["f_book_warranty_amt"] = null;
            $data["d_book_warranty_end"] = null;
            $data["c_remark1"] = null;
        }

        $data["dc_user_update_id"] = $_SESSION["user_id"];
        $data["dc_user_update_cost_id"] = $_SESSION["dc_cost_id"];
        $data["d_update"] = date("Y-m-d H:i:s");

        // กันสัญญาซ้ำ: กด "เพิ่มใหม่" ซ้ำ ทั้งที่ PR นี้มีสัญญาของผู้ขายรายเดิมที่ยังไม่มีเลขและยังไม่มีงวดค้างอยู่
        // ให้บันทึกทับแถวเดิมแทนการสร้างแถวใหม่ (ไม่ใช้กับกรณีเลือกสัญญาเดิม sp_tor_id2)
        if (($_REQUEST['i_edit_type'] ?? null) == null && empty($_REQUEST['sp_tor_id2'])) {
            $pendingContractId = intval($db->GetDataBySQL(
                "SELECT TOP 1 c.sp_tor_contract_id FROM sp_tor_contract c
                  WHERE c.sp_tor_id = ? AND c.dc_creditor_id = ? AND c.i_enabled = 1
                    AND ISNULL(LTRIM(RTRIM(c.c_code)), '') = ''
                    AND NOT EXISTS (SELECT 1 FROM sp_tor_hdr_period p WHERE p.sp_tor_contract_id = c.sp_tor_contract_id AND p.i_enabled = 1)
                  ORDER BY c.sp_tor_contract_id DESC",
                array(intval($_REQUEST['sp_tor_id'] ?? 0), intval($_REQUEST['dc_creditor_id'] ?? 0))));
            if ($pendingContractId > 0) {
                $_REQUEST['i_edit_type'] = '0'; // ต้องเป็นข้อความ เพราะเลข 0 == null ใน PHP
                $_REQUEST['sp_tor_contract_id'] = $pendingContractId;
            }
        }

        if ($_REQUEST['i_edit_type'] == null) {  // ****** ADD ******
            // ---- ล็อควันที่สัญญา (ชั่วคราว) : 5-15 ต.ค. 2569 สัญญาใหม่บังคับวันที่ 1 ต.ค. 2569 ----
            // i_contract_date_unlock ส่งมาจาก tor/signContract.js : 0 = ล็อค, 1 = ผู้ใช้ปลดล็อค
            // ไม่บังคับ : ฟอร์มอื่นที่ไม่ส่งค่านี้ / เลือกสัญญาเดิม (sp_tor_id2) / เลยวันที่ 15 (ปลดล็อคอัตโนมัติ)
            // ล็อคเฉพาะสัญญาตระกูล จ. (พวช.จ. / จ.) = จัดจ้าง (sp_tor.i_purchase = 2) เท่านั้น
            $lockNow = date('Y-m-d');
            if ($lockNow >= '2026-10-05' && $lockNow <= '2026-10-15'
                    && isset($_REQUEST['i_contract_date_unlock'])
                    && $_REQUEST['i_contract_date_unlock'] != '1'
                    && empty($_REQUEST['sp_tor_id2'])
                    && intval($db->GetDataBySQL('SELECT i_purchase FROM sp_tor WHERE tor_id = ?', array($_REQUEST["sp_tor_id"]))) == 2) {
                $data['d_doc_date'] = '2026-10-01';
            }
            // ---------------------------------------------------------------------------
            $data["i_enabled"] = 1;
            $data["dc_cost_id"] = $db->GetDataBySQL('SELECT dc_cost_id FROM sp_tor WHERE tor_id = ?', array($_REQUEST["sp_tor_id"]));
            $data["sp_emp_id"] = $_SESSION["sp_emp_id"];
            $data["dc_user_create_id"] = $_SESSION["user_id"];
            $data["dc_user_create_cost_id"] = $_SESSION["dc_cost_id"];
            $data["d_create"] = date("Y-m-d H:i:s");

            foreach ($data as $fld => $value) {
                $arrValue[] = ($value != "") ? $value : null;
                $addField .= ", {$fld}";
                $addValue .= ", ?";
            }
            if ($_REQUEST['sp_tor_id2'] != null) {
                $tor_notor3 = " update sp_tor set i_is_notor = 3  where  tor_id  =  " . sqlInt($_REQUEST['sp_tor_id2']);
                $con_notor3 = " update sp_tor_contract set i_notor = 3 where  sp_tor_contract_id  =  " . sqlInt($_REQUEST['sp_tor_contract_id2']);
            } else {
                $tor_notor3 = " ";
                $con_notor3 = " ";
            }
            $sql = "
                SET NOCOUNT ON
                INSERT INTO sp_tor_contract (" . substr($addField, 1) . ") VALUES (" . substr($addValue, 1) . ");
                INSERT INTO sp_po_hdr (
                    sp_tor_contract_id
                    ,sp_tor_id
                    ,dc_creditor_id
                    ,i_is_po
                    ,f_total_amt
                    ,sp_emp_id
                    ,dc_user_update_id
                    ,dc_user_update_cost_id
                    ,d_update
                    ,dc_user_create_id
                    ,dc_user_create_cost_id
                    ,d_create
                ) VALUES (
                    @@IDENTITY
                    ," . sqlInt($data["sp_tor_id"] ?? null) . "
                    ," . sqlInt($_REQUEST["dc_creditor_id"]) . "
                    ,0
                    ,'" . sqlStr($data["f_total_amt"] ?? null) . "'

                    ," . sqlInt($data["sp_emp_id"] ?? null) . "
                    ," . sqlInt($data["dc_user_update_id"] ?? null) . "
                    ," . sqlInt($data["dc_user_update_cost_id"] ?? null) . "
                    ,'" . sqlStr($data["d_update"] ?? null) . "'
                    ," . sqlInt($data["dc_user_create_id"] ?? null) . "
                    ," . sqlInt($data["dc_user_create_cost_id"] ?? null) . "
                    ,'" . sqlStr($data["d_create"] ?? null) . "'
                )
                    {$tor_notor3}
                    {$con_notor3}
                    ;";
            // echo $sql .'/*'; print_r($arrValue); echo '*/'; exit;
            $stmt = $db->QueryParam($sql, $arrValue);
        } else if ($_REQUEST['i_edit_type'] == 0) { // ****** EDIT ******
            foreach ($data as $fldA => $value) {
                $arrValue[] = ($value != "") ? $value : null;
                $addField .= ", {$fldA} = ?";
            }
            $arrValue[] = $_REQUEST["sp_tor_contract_id"];
            $sql = "UPDATE sp_tor_contract SET " . substr($addField, 1) . " WHERE sp_tor_contract_id = ?
                    UPDATE sp_po_hdr SET
                        i_is_po                     = 0
                        ,dc_creditor_id             = " . sqlInt($data["dc_creditor_id"] ?? null) . "
                        ,f_total_amt                = '" . sqlStr($data["f_total_amt"] ?? null) . "'
                        ,dc_user_update_id          = " . sqlInt($data["dc_user_update_id"] ?? null) . "
                        ,dc_user_update_cost_id     = " . sqlInt($data["dc_user_update_cost_id"] ?? null) . "
                        ,d_update                   = '" . sqlStr($data["d_update"] ?? null) . "'
                    WHERE sp_tor_contract_id = " . sqlInt($_REQUEST["sp_tor_contract_id"]) . "";

            $stmt = $db->QueryParam($sql, $arrValue);
        } else if ($_REQUEST['i_edit_type'] == 1) { // ****** ADD 1 ******
            $data["parent_id"] = $_REQUEST["sp_tor_contract_id"];
            $data["i_parent"] = 1;
            $data["i_is_edit"] = $_REQUEST['i_edit_type'];

            $data["dc_user_create_id"] = $_SESSION["user_id"];
            $data["dc_user_create_cost_id"] = $_SESSION["dc_cost_id"];
            $data["d_create"] = date("Y-m-d H:i:s");

            foreach ($data as $fld => $value) {
                $arrValue[] = ($value != "") ? $value : null;
                $addField .= ", {$fld}";
                $addValue .= ", ?";
            }

            $sql = "
                SET NOCOUNT ON
                INSERT INTO sp_tor_contract (" . substr($addField, 1) . ") VALUES (" . substr($addValue, 1) . ");
                INSERT INTO sp_po_hdr (
                    sp_tor_contract_id
                    ,sp_tor_id
                    ,dc_creditor_id
                    ,i_is_po
                    ,f_total_amt

                    ,dc_user_update_id
                    ,dc_user_update_cost_id
                    ,d_update
                    ,dc_user_create_id
                    ,dc_user_create_cost_id
                    ,d_create
                ) VALUES (
                    @@IDENTITY
                    ," . sqlInt($_REQUEST["sp_tor_id"]) . "
                    ," . sqlInt($_REQUEST["dc_creditor_id"]) . "
                    , 0
                    ,'" . sqlStr($data["f_total_amt"] ?? null) . "'

                    ," . sqlInt($data["dc_user_update_id"] ?? null) . "
                    ," . sqlInt($data["dc_user_update_cost_id"] ?? null) . "
                    ,'" . sqlStr($data["d_update"] ?? null) . "'
                    ," . sqlInt($data["dc_user_create_id"] ?? null) . "
                    ," . sqlInt($data["dc_user_create_cost_id"] ?? null) . "
                    ,'" . sqlStr($data["d_create"] ?? null) . "'
                )";
            // echo $sql . '/*';
            // print_r($arrValue);
            // echo '*/';
            // exit;
            $stmt = $db->QueryParam($sql, $arrValue);
        }

        $addField = null;
        $addValue = null;
        unset($data);
        unset($arrValue);

        break;
    case "UP_SP_TOR_HDR_PERIOD":
        $root = "data";
        // [FUND-GUARD] ตรวจแหล่งเงินระดับงวด (ฟอร์ม "ระบุข้อมูลงวด") ก่อนแก้ข้อมูลใดๆ ถ้าไม่ตรงกับ PR/สัญญา/การจองเงินและยังไม่ยืนยัน -> ไม่บันทึก
        if (($_REQUEST["check_fund"] ?? "") == "1" && ($_REQUEST["confirm_fund_mismatch"] ?? "") != "1" && intval($_REQUEST["dc_expense_budget_type_id"] ?? 0) > 0) {
            $fg_tor = intval($db->GetDataBySQL("SELECT TOP 1 sp_tor_id FROM sp_tor_contract WHERE sp_tor_contract_id = ?", array($_REQUEST["sp_tor_contract_id"] ?? 0)));
            $fg_sel = intval($_REQUEST["dc_expense_budget_type_id"]);
            $fg_funds = array();
            if ($fg_tor > 0) {
                $fg_stmt = $db->QueryParam("
                    SELECT dc_expense_budget_type_id AS f FROM sp_tor WHERE tor_id = ? AND dc_expense_budget_type_id IS NOT NULL
                    UNION SELECT dc_expense_budget_type2_id FROM sp_tor WHERE tor_id = ? AND dc_expense_budget_type2_id IS NOT NULL
                UNION SELECT dc_expense_budget_type3_id FROM sp_tor WHERE tor_id = ? AND dc_expense_budget_type3_id IS NOT NULL
                    UNION SELECT dc_expense_budget_type_id FROM sp_tor_contract WHERE sp_tor_id = ? AND dc_expense_budget_type_id IS NOT NULL
                    UNION SELECT dc_expense_budget_type2_id FROM sp_tor_contract WHERE sp_tor_id = ? AND dc_expense_budget_type2_id IS NOT NULL
                    UNION SELECT dc_expense_budget_type3_id FROM sp_tor_contract WHERE sp_tor_id = ? AND dc_expense_budget_type3_id IS NOT NULL
                    UNION SELECT dc_budget_type_id FROM NMU_EIS..bg_reserve_money WHERE pr_id = ? AND i_sys = 1 AND i_enable = 1 AND dc_budget_type_id IS NOT NULL
                    UNION SELECT o.dc_expense_budget_type_id FROM sp_tor_contract c CROSS APPLY (SELECT TOP 1 x.dc_expense_budget_type_id FROM NMU_EIS..bg_overlap_hdr x WHERE x.c_code = LTRIM(RTRIM(c.c_overlap)) AND x.dc_expense_budget_type_id IS NOT NULL ORDER BY CASE WHEN x.i_enable = 1 THEN 0 ELSE 1 END, x.bg_overlap_hdr_id DESC) o WHERE c.sp_tor_id = ? AND NULLIF(LTRIM(RTRIM(c.c_overlap)), '') IS NOT NULL
                    UNION SELECT o.dc_expense_budget_type_id FROM sp_tor_contract c CROSS APPLY (SELECT TOP 1 x.dc_expense_budget_type_id FROM NMU_EIS..bg_overlap_hdr x WHERE x.c_code = LTRIM(RTRIM(c.c_overlap2)) AND x.dc_expense_budget_type_id IS NOT NULL ORDER BY CASE WHEN x.i_enable = 1 THEN 0 ELSE 1 END, x.bg_overlap_hdr_id DESC) o WHERE c.sp_tor_id = ? AND NULLIF(LTRIM(RTRIM(c.c_overlap2)), '') IS NOT NULL",
                    array($fg_tor, $fg_tor, $fg_tor, $fg_tor, $fg_tor, $fg_tor, $fg_tor, $fg_tor, $fg_tor));
                while ($fg_row = $db->Fetch($fg_stmt)) {
                    if (intval($fg_row["f"]) > 0) $fg_funds[] = intval($fg_row["f"]);
                }
            }
            if (count($fg_funds) > 0 && !in_array($fg_sel, $fg_funds, true)) {
                $fg_names = array();
                foreach (array_unique($fg_funds) as $fg_id) {
                    $fg_names[] = $db->GetDataBySQL("SELECT TOP 1 c_name FROM " . DB_CENTER . "dc_expense_budget_type WHERE dc_expense_budget_type_id = ?", array($fg_id));
                }
                $fg_sel_name = $db->GetDataBySQL("SELECT TOP 1 c_name FROM " . DB_CENTER . "dc_expense_budget_type WHERE dc_expense_budget_type_id = ?", array($fg_sel));
                echo json_encode(array(
                    "reval" => 2,
                    "success" => false,
                    "fund_mismatch" => true,
                    "msg" => "แหล่งเงินที่เลือก \"" . $fg_sel_name . "\" ไม่ตรงกับแหล่งเงินของ PR/การจองเงิน (" . implode(", ", $fg_names) . ")",
                ));
                exit;
            }
        }
        $data = array();
        $msg = "";
        // ============== //
        $addField = null;
        $addValue = null;
        unset($data);
        unset($arrValue);
        // ============== //update dbo.sp_tor_hdr_period i_is_last = null where sp_tor_contract_id = {$data['sp_tor_contract_id']}
        $db->GetDataBySQL('update dbo.sp_tor_hdr_period set i_is_last = null where sp_tor_contract_id = ?', array($_REQUEST['sp_tor_contract_id']));
        $d_update = date("Y-m-d H:i:s");
        $data["sp_tor_contract_id"] = $_REQUEST['sp_tor_contract_id'];
        $data["dc_expense_budget_type_id"] = $_REQUEST['dc_expense_budget_type_id'] ?? null;
        $data["i_period"] = $_REQUEST['i_period'];
        $data["i_period_contract"] = $_REQUEST['i_period_contract'] ?? null;
        $data["i_pr_type1"] = $_REQUEST['i_pr_type1'] ?? null;
        $data["i_is_last"] = $_REQUEST['i_is_last'] ?? null;

        $data['d_doc_date'] = !empty($_REQUEST['d_doc_date']) ? $date->bc_to_ad($_REQUEST['d_doc_date']) : null;

        $data["sp_po_id"] = $db->GetDataBySQL('SELECT sp_po_id FROM sp_po_hdr WHERE isnull(i_is_po,0) = 0 and sp_tor_contract_id = ?', array($_REQUEST['sp_tor_contract_id']));
        $data["i_day"] = $_REQUEST['i_day'];
        $data["i_alert"] = $_REQUEST['i_alert'];

        $data['d_period_date'] = !empty($_REQUEST['d_period_date']) ? $date->bc_to_ad($_REQUEST['d_period_date']) : null;
        $data["f_total_amt"] = str_replace(",", "", $_REQUEST["f_total_amt"]);
        // $data["i_is_status"]		    = @$_REQUEST['i_seq_status'];
        $data["c_discription"] = $_REQUEST["c_discription"] ?? null;
        $data['dc_cost_id'] = $_REQUEST['dc_cost2_id'] ?? null;
        // $data["i_is_po"] = @$_REQUEST["i_is_po"];
        $data['dc_user_create_id'] = $_SESSION["user_id"];
        $data['dc_user_create_cost_id'] = $_SESSION["dc_cost_id"];
        $data['dc_user_create_department_id'] = $_SESSION["dc_department_id"];
        $data['d_create'] = date("Y-m-d H:i:s");
        $data['dc_creditor_id'] = $_REQUEST["dc_creditor_id"] ?? null;
        $data['i_joint_venture'] = $_REQUEST["i_is_join_venture_per"] ?? null;
        if ($_REQUEST['sp_tor_hdr_period_id'] > 0) {

            if ($_REQUEST['copy_contract_dtl'] == 'save') {
                foreach ($data as $fldA => $value) {
                    $arrValue[] = ($value != "") ? $value : null;
                    $addField .= ", {$fldA} = ?";
                }
                $sql = "UPDATE sp_tor_hdr_period SET " . substr($addField, 1) . " WHERE sp_tor_hdr_period_id = ?";

                $arrValue[] = $_REQUEST["sp_tor_hdr_period_id"];

                //                  echo $sql;
                //                        print_r($arrValue);
                //                        exit();

                $stmt = $db->QueryParam($sql, $arrValue);

                $re_id = sqlIdSafe($_REQUEST['sp_tor_hdr_period_id']);
                $i_period = $data["i_period"];
                $dc_creditor_name = null;
                $c_doc_ref_contract = null;
                $d_period_date = $data['d_period_date'];
                $f_total_amt = $data['f_total_amt'];
            } else {


                $data["sp_emp_id"] = $_SESSION["sp_emp_id"];
                $tor_id = sqlIdSafe($_REQUEST['tor_id'] ?? null);
                $count = $_REQUEST['i_period'] ?? null;   //$db->GetDataBySQL("select (count(*)+1) as count from dbo.sp_tor_contract where sp_tor_contract_id=?", array($data['sp_tor_contract_id']));
                $data['i_period'] = $count;
                $row = $db->GetDataBySQL("select left(c_code,len(c_code)-5) as front,right(c_code,5) as back from dbo.sp_tor_contract where  i_enabled = 1  and sp_tor_id=?", array($tor_id));
                $c_code = $row['front'] . '/' . $data['i_period'] . $row['back'];
                $data['c_contract_code'] = $c_code;
                foreach ($data as $fld => $value) {
                    $arrValue[] = ($value != "") ? $value : null;
                    $addField .= ", {$fld}";
                    $addValue .= ", ?";
                }
                //                            echo substr($addField, 1) . ") VALUES (" . substr($addValue, 1);
                //                            print_r($arrValue);
                //                            exit();
                $sql = "SET NOCOUNT ON
                        INSERT INTO dbo.sp_tor_hdr_period (" . substr($addField, 1) . " , i_enabled ) VALUES (" . substr($addValue, 1) . ",1);
                        SELECT
                            a.sp_tor_hdr_period_id AS id
                            , a.sp_tor_contract_id
                            , b.c_code as c_doc_ref_contract
                            , b.dc_creditor_id
                            , (SELECT c_name FROM NMU.dbo.dc_creditor WHERE dc_creditor_id = b.dc_creditor_id ) AS dc_creditor_name
                            , a.sp_po_id
                            , a.i_is_status
                            , a.i_period
                            , isnull(a.i_period_contract,0)
                            , a.f_total_amt
                            , a.i_is_last
                            , a.c_discription
                            , convert(varchar, d_period_date, 120) as d_period_date
                        FROM dbo.sp_tor_hdr_period a
                        INNER join sp_tor_contract b on b.sp_tor_contract_id = a.sp_tor_contract_id
                        WHERE sp_tor_hdr_period_id = @@IDENTITY
                        INSERT INTO dbo.sp_tor_item (tor_id
                            , contract_id
                            , sp_tor_hdr_period_id
                            , d_period_status_date
                            , act_user_id
                            , act_cost_id
                            , act_date_dt
                        ) VALUES (
                            (SELECT sp_tor_id FROM sp_tor_contract WHERE sp_tor_contract_id = " . sqlInt($data["sp_tor_contract_id"] ?? null) . ")
                            ," . sqlInt($data['sp_tor_contract_id'] ?? null) . "
                            ,@@IDENTITY
                            ,'" . sqlStr($data['d_period_date'] ?? null) . "'
                            ,{$_SESSION["user_id"]}
                            ,{$_SESSION["dc_cost_id"]}
                            ,'{$d_update}'
                        );
                        ";
                // echo $sql .'/*'; print_r($arrValue); echo '*/'; exit;
                $stmt = $db->QueryParam($sql, $arrValue);
                $ss_id = $db->Fetch($stmt);
                $re_id = $ss_id["id"];
                $dc_creditor_name = $ss_id["dc_creditor_name"];
                $c_doc_ref_contract = $ss_id["c_doc_ref_contract"];
                $i_period = $data["i_period"];
                $i_period_contract = $data["i_period_contract"];
                $d_period_date = $data['d_period_date'];
                $f_total_amt = $data['f_total_amt'];
            } //End coppies
        } else {
            $data["period_status_id"] = 4; //รอส่งมอบงาน
            $data["sp_emp_id"] = $_SESSION["sp_emp_id"];
            $tor_id = sqlIdSafe($_REQUEST['tor_id'] ?? null);
            $row = $db->GetDataBySQL("select left(c_code,len(c_code)-5) as front,right(c_code,5) as back from dbo.sp_tor_contract where sp_tor_id=?", array($tor_id));
            $c_code = $row['front'] . '/' . $data['i_period'] . $row['back'];
            $data['c_contract_code'] = $c_code;
            $data['dc_cost_id'] = $_REQUEST['dc_cost2_id'] ?? null;
            foreach ($data as $fld => $value) {
                $arrValue[] = ($value != "") ? $value : null;
                $addField .= ", {$fld}";
                $addValue .= ", ?";
            }
            //                        echo substr($addField, 1) . ") VALUES (" . substr($addValue, 1);
            //                        print_r($arrValue);
            //                        exit();
            $sql = "SET NOCOUNT ON
                        INSERT INTO dbo.sp_tor_hdr_period (" . substr($addField, 1) . ",i_enabled) VALUES (" . substr($addValue, 1) . ",1);
                        SELECT
                            a.sp_tor_hdr_period_id AS id
                            , a.sp_tor_contract_id
                            , b.c_code as c_doc_ref_contract
                            , b.dc_creditor_id
                            , (SELECT c_name FROM NMU.dbo.dc_creditor WHERE dc_creditor_id = b.dc_creditor_id ) AS dc_creditor_name
                            , a.sp_po_id
                            , a.i_is_status
                            , a.i_period
                            , a.i_period_contract
                            , a.f_total_amt
                            , a.i_is_last
                            , a.c_discription

                            , convert(varchar, d_period_date, 120) as d_period_date
                        FROM dbo.sp_tor_hdr_period a
                        INNER join sp_tor_contract b on b.sp_tor_contract_id = a.sp_tor_contract_id
                        WHERE sp_tor_hdr_period_id = @@IDENTITY
                        INSERT INTO dbo.sp_tor_item (tor_id
                            , contract_id
                            , sp_tor_hdr_period_id
                            , d_period_status_date
                            , act_user_id
                            , act_cost_id
                            , act_date_dt
                        ) VALUES (
                            (SELECT sp_tor_id FROM sp_tor_contract WHERE sp_tor_contract_id = " . sqlInt($data["sp_tor_contract_id"] ?? null) . ")
                            ," . sqlInt($data['sp_tor_contract_id'] ?? null) . "
                            ,@@IDENTITY
                            ,'" . sqlStr($data['d_period_date'] ?? null) . "'
                            ,{$_SESSION["user_id"]}
                            ,{$_SESSION["dc_cost_id"]}
                            ,'{$d_update}'
                        );
                        ";
            // echo $sql .'/*'; print_r($arrValue); echo '*/'; exit;
            $stmt = $db->QueryParam($sql, $arrValue);

            $ss_id = $db->Fetch($stmt);
            $re_id = $ss_id["id"];
            $dc_creditor_name = $ss_id["dc_creditor_name"];
            $c_doc_ref_contract = $ss_id["c_doc_ref_contract"];
            $i_period = $data["i_period"];
            $i_period_contract = $data["i_period_contract"];
            $d_period_date = $data['d_period_date'];
            $dc_cost2_id = $data['dc_cost_id'] ?? null;
            $f_total_amt = $data['f_total_amt'];
        }


        $addField = null;
        $addValue = null;
        unset($data);
        unset($arrValue);

        if ($stmt) {
            $db->CommitTran();
            $re = array(
                "reval" => 0,
                "success" => "Success",
                "msg" => "บันทึกเรียบร้อยแล้ว",
                "id" => $re_id,
                "i_period" => $i_period,
                "i_period_contract" => $i_period_contract,
                "d_period_date" => $d_period_date,
                "c_doc_ref_contract" => $c_doc_ref_contract,
                "dc_creditor_name" => $dc_creditor_name,
                "f_total_amt" => $f_total_amt
            );
        } else {
            $db->RollBackTran();
            $re = array("reval" => 1, "success" => "Error", "msg" => "check statement : {$sql}");
        }
        echo json_encode($re);
        exit;
        break;
    case "UP_SP_TOR_HDR_PERIOD_NEW":
        $root = "data";
        // [FUND-GUARD] ตรวจแหล่งเงินระดับงวด (ฟอร์ม "ระบุข้อมูลงวด") ก่อนแก้ข้อมูลใดๆ ถ้าไม่ตรงกับ PR/สัญญา/การจองเงินและยังไม่ยืนยัน -> ไม่บันทึก
        if (($_REQUEST["check_fund"] ?? "") == "1" && ($_REQUEST["confirm_fund_mismatch"] ?? "") != "1" && intval($_REQUEST["dc_expense_budget_type_id"] ?? 0) > 0) {
            $fg_tor = intval($db->GetDataBySQL("SELECT TOP 1 sp_tor_id FROM sp_tor_contract WHERE sp_tor_contract_id = ?", array($_REQUEST["sp_tor_contract_id"] ?? 0)));
            $fg_sel = intval($_REQUEST["dc_expense_budget_type_id"]);
            $fg_funds = array();
            if ($fg_tor > 0) {
                $fg_stmt = $db->QueryParam("
                    SELECT dc_expense_budget_type_id AS f FROM sp_tor WHERE tor_id = ? AND dc_expense_budget_type_id IS NOT NULL
                    UNION SELECT dc_expense_budget_type2_id FROM sp_tor WHERE tor_id = ? AND dc_expense_budget_type2_id IS NOT NULL
                UNION SELECT dc_expense_budget_type3_id FROM sp_tor WHERE tor_id = ? AND dc_expense_budget_type3_id IS NOT NULL
                    UNION SELECT dc_expense_budget_type_id FROM sp_tor_contract WHERE sp_tor_id = ? AND dc_expense_budget_type_id IS NOT NULL
                    UNION SELECT dc_expense_budget_type2_id FROM sp_tor_contract WHERE sp_tor_id = ? AND dc_expense_budget_type2_id IS NOT NULL
                    UNION SELECT dc_expense_budget_type3_id FROM sp_tor_contract WHERE sp_tor_id = ? AND dc_expense_budget_type3_id IS NOT NULL
                    UNION SELECT dc_budget_type_id FROM NMU_EIS..bg_reserve_money WHERE pr_id = ? AND i_sys = 1 AND i_enable = 1 AND dc_budget_type_id IS NOT NULL
                    UNION SELECT o.dc_expense_budget_type_id FROM sp_tor_contract c CROSS APPLY (SELECT TOP 1 x.dc_expense_budget_type_id FROM NMU_EIS..bg_overlap_hdr x WHERE x.c_code = LTRIM(RTRIM(c.c_overlap)) AND x.dc_expense_budget_type_id IS NOT NULL ORDER BY CASE WHEN x.i_enable = 1 THEN 0 ELSE 1 END, x.bg_overlap_hdr_id DESC) o WHERE c.sp_tor_id = ? AND NULLIF(LTRIM(RTRIM(c.c_overlap)), '') IS NOT NULL
                    UNION SELECT o.dc_expense_budget_type_id FROM sp_tor_contract c CROSS APPLY (SELECT TOP 1 x.dc_expense_budget_type_id FROM NMU_EIS..bg_overlap_hdr x WHERE x.c_code = LTRIM(RTRIM(c.c_overlap2)) AND x.dc_expense_budget_type_id IS NOT NULL ORDER BY CASE WHEN x.i_enable = 1 THEN 0 ELSE 1 END, x.bg_overlap_hdr_id DESC) o WHERE c.sp_tor_id = ? AND NULLIF(LTRIM(RTRIM(c.c_overlap2)), '') IS NOT NULL",
                    array($fg_tor, $fg_tor, $fg_tor, $fg_tor, $fg_tor, $fg_tor, $fg_tor, $fg_tor, $fg_tor));
                while ($fg_row = $db->Fetch($fg_stmt)) {
                    if (intval($fg_row["f"]) > 0) $fg_funds[] = intval($fg_row["f"]);
                }
            }
            if (count($fg_funds) > 0 && !in_array($fg_sel, $fg_funds, true)) {
                $fg_names = array();
                foreach (array_unique($fg_funds) as $fg_id) {
                    $fg_names[] = $db->GetDataBySQL("SELECT TOP 1 c_name FROM " . DB_CENTER . "dc_expense_budget_type WHERE dc_expense_budget_type_id = ?", array($fg_id));
                }
                $fg_sel_name = $db->GetDataBySQL("SELECT TOP 1 c_name FROM " . DB_CENTER . "dc_expense_budget_type WHERE dc_expense_budget_type_id = ?", array($fg_sel));
                echo json_encode(array(
                    "reval" => 2,
                    "success" => false,
                    "fund_mismatch" => true,
                    "msg" => "แหล่งเงินที่เลือก \"" . $fg_sel_name . "\" ไม่ตรงกับแหล่งเงินของ PR/การจองเงิน (" . implode(", ", $fg_names) . ")",
                ));
                exit;
            }
        }
        $data = array();
        $msg = "";
        // ============== //
        $addField = null;
        $addValue = null;
        unset($data);
        unset($arrValue);
        // ============== //update dbo.sp_tor_hdr_period i_is_last = null where sp_tor_contract_id = {$data['sp_tor_contract_id']}
        $db->GetDataBySQL('update dbo.sp_tor_hdr_period set i_is_last = null where sp_tor_contract_id = ?', array($_REQUEST['sp_tor_contract_id']));
        $d_update = date("Y-m-d H:i:s");
        $data["sp_tor_contract_id"] = $_REQUEST['sp_tor_contract_id'];
        $data["dc_expense_budget_type_id"] = $_REQUEST['dc_expense_budget_type_id'] ?? null;
        $data["i_period"] = $_REQUEST['i_period'];
        $data["i_period_contract"] = $_REQUEST['i_period_contract'];
        $data["i_pr_type1"] = $_REQUEST['i_pr_type1'] ?? null;
        $data["i_is_last"] = $_REQUEST['i_is_last'] ?? null;

        $data['d_doc_date'] = !empty($_REQUEST['d_doc_date']) ? $date->bc_to_ad($_REQUEST['d_doc_date']) : null;

        $data["sp_po_id"] = $db->GetDataBySQL('SELECT sp_po_id FROM sp_po_hdr WHERE isnull(i_is_po,0) = 0 and sp_tor_contract_id = ?', array($_REQUEST['sp_tor_contract_id']));
        $data["i_day"] = $_REQUEST['i_day'];
        $data["i_alert"] = $_REQUEST['i_alert'];

        $data['d_period_date'] = !empty($_REQUEST['d_period_date']) ? $date->bc_to_ad($_REQUEST['d_period_date']) : null;
        $data["f_total_amt"] = str_replace(",", "", $_REQUEST["f_total_amt"]);
        // $data["i_is_status"]		    = @$_REQUEST['i_seq_status'];
        $data["c_discription"] = $_REQUEST["c_discription"] ?? null;
        $data['dc_cost_id'] = $_REQUEST['dc_cost2_id'] ?? null;
        // $data["i_is_po"] = @$_REQUEST["i_is_po"];
        $data['dc_user_create_id'] = $_SESSION["user_id"];
        $data['dc_user_create_cost_id'] = $_SESSION["dc_cost_id"];
        $data['dc_user_create_department_id'] = $_SESSION["dc_department_id"];
        $data['d_create'] = date("Y-m-d H:i:s");
        $data['dc_creditor_id'] = $_REQUEST["dc_creditor_id"] ?? null;
        $data['i_joint_venture'] = $_REQUEST["i_is_join_venture_per"] ?? null;
        $data["f_total_amt"] = str_replace(",", "", $_REQUEST["f_net_unit_price"]);

        if ($_REQUEST['sp_tor_hdr_period_id'] > 0) {

            if ($_REQUEST['copy_contract_dtl'] == 'save') {
                foreach ($data as $fldA => $value) {
                    $arrValue[] = ($value != "") ? $value : null;
                    $addField .= ", {$fldA} = ?";
                }
                $sql = "UPDATE sp_tor_hdr_period SET " . substr($addField, 1) . " WHERE sp_tor_hdr_period_id = ?";

                $arrValue[] = $_REQUEST["sp_tor_hdr_period_id"];
                //                    echo $sql;
                //                print_r($arrValue);
                //                exit();


                $stmt = $db->QueryParam($sql, $arrValue);

                $re_id = $data['sp_tor_hdr_period_id'];
                $i_period = $data["i_period"];
                $i_period_contract = $data["i_period_contract"];
                $d_period_date = $data['d_period_date'];
                $f_total_amt = $data["f_total_amt"];

                $arrValue2[] = $data['i_product_type'];
                $arrValue2[] = $data['i_hire_type'];
                $arrValue2[] = $f_total_amt;
                $arrValue2[] = $re_id;
                $sql2 = "UPDATE dbo.sp_tor_dtl_period SET  i_product_type =? , i_hire_type =? , f_net_unit_price =? WHERE sp_tor_hdr_period_id = ?";

                $stmt2 = $db->QueryParam($sql2, $arrValue2);
            } else {
                //            $data["po_expense_id"] = $_REQUEST["sp_expense_id"];
                //        $data["dc_unit_type_id"] = $_REQUEST["sp_unit_type_id"];
                //        print_r($_REQUEST);
                //        exit();
                $data["sp_emp_id"] = $_SESSION["sp_emp_id"];
                $tor_id = sqlIdSafe($_REQUEST['tor_id'] ?? null);
                $count = $_REQUEST['i_period'] ?? null;   //$db->GetDataBySQL("select (count(*)+1) as count from dbo.sp_tor_contract where sp_tor_contract_id=?", array($data['sp_tor_contract_id']));
                $data['i_period'] = $count;
                $row = $db->GetDataBySQL("select left(c_code,len(c_code)-5) as front,right(c_code,5) as back from dbo.sp_tor_contract where  i_enabled = 1  and sp_tor_id=?", array($tor_id));
                $c_code = $row['front'] . '/' . $data['i_period'] . $row['back'];
                $data['c_contract_code'] = $c_code;
                foreach ($data as $fld => $value) {
                    $arrValue[] = ($value != "") ? $value : null;
                    $addField .= ", {$fld}";
                    $addValue .= ", ?";
                }
                //                echo substr($addField, 1) . ") VALUES (" . substr($addValue, 1);
                //                print_r($arrValue);
                //                exit();
                $sql = "SET NOCOUNT ON
                        INSERT INTO dbo.sp_tor_hdr_period (" . substr($addField, 1) . " , i_enabled ) VALUES (" . substr($addValue, 1) . ",1);
                        SELECT
                            a.sp_tor_hdr_period_id AS id
                            , a.sp_tor_contract_id
                            , b.c_code as c_doc_ref_contract
                            , b.dc_creditor_id
                            , (SELECT c_name FROM NMU.dbo.dc_creditor WHERE dc_creditor_id = b.dc_creditor_id ) AS dc_creditor_name
                            , a.sp_po_id
                            , a.i_is_status
                            , a.i_period
                            , a.i_period_contract
                            , a.f_total_amt
                            , a.i_is_last
                            , a.c_discription
                            , convert(varchar, d_period_date, 120) as d_period_date
                        FROM dbo.sp_tor_hdr_period a
                        INNER join sp_tor_contract b on b.sp_tor_contract_id = a.sp_tor_contract_id
                        WHERE sp_tor_hdr_period_id = @@IDENTITY
                        INSERT INTO dbo.sp_tor_item (tor_id
                            , contract_id
                            , sp_tor_hdr_period_id
                            , d_period_status_date
                            , act_user_id
                            , act_cost_id
                            , act_date_dt
                        ) VALUES (
                            (SELECT sp_tor_id FROM sp_tor_contract WHERE sp_tor_contract_id = " . sqlInt($data["sp_tor_contract_id"] ?? null) . ")
                            ," . sqlInt($data['sp_tor_contract_id'] ?? null) . "
                            ,@@IDENTITY
                            ,'" . sqlStr($data['d_period_date'] ?? null) . "'
                            ,{$_SESSION["user_id"]}
                            ,{$_SESSION["dc_cost_id"]}
                            ,'{$d_update}'
                        );
                        ";
                // echo $sql .'/*'; print_r($arrValue); echo '*/'; exit;
                $stmt = $db->QueryParam($sql, $arrValue);
                $ss_id = $db->Fetch($stmt);
                $re_id = $ss_id["id"];
                $dc_creditor_name = $ss_id["dc_creditor_name"];
                $c_doc_ref_contract = $ss_id["c_doc_ref_contract"];
                $i_period = $data["i_period"];
                $i_period_contract = $data["i_period_contract"];
                $d_period_date = $data['d_period_date'];
                $f_total_amt = $data['f_total_amt'];
            } //End coppies
        } else {


            //                print_r($_REQUEST);
            //            exit();

            $data["period_status_id"] = 4; //รอส่งมอบงาน

            $data["sp_emp_id"] = $_SESSION["sp_emp_id"];
            $tor_id = sqlIdSafe($_REQUEST['tor_id'] ?? null);
            $row = $db->GetDataBySQL("select left(c_code,len(c_code)-5) as front,right(c_code,5) as back from dbo.sp_tor_contract where sp_tor_id=?", array($tor_id));
            $data['already_withdrawn'] = $_REQUEST['already_withdrawn'] ?? null;
            $data['i_pr_type1'] = $_REQUEST['i_pr_type1'];
            $c_code = $row['front'] . '/' . $data['i_period'] . $row['back'];
            $data['c_contract_code'] = $c_code;
            $data['dc_cost_id'] = $_REQUEST['dc_cost2_id'] ?? null;
            foreach ($data as $fld => $value) {
                $arrValue[] = ($value != "") ? $value : null;
                $addField .= ", {$fld}";
                $addValue .= ", ?";
            }
            //                echo substr($addField, 1) . ") VALUES (" . substr($addValue, 1);
            //            print_r($arrValue);
            //            exit();
            $sql = "SET NOCOUNT ON
                        INSERT INTO dbo.sp_tor_hdr_period (" . substr($addField, 1) . ",i_enabled) VALUES (" . substr($addValue, 1) . ",1);
                        SELECT
                            a.sp_tor_hdr_period_id AS id
                            , a.sp_tor_contract_id
                            , b.c_code as c_doc_ref_contract
                            , b.dc_creditor_id
                            , (SELECT c_name FROM NMU.dbo.dc_creditor WHERE dc_creditor_id = b.dc_creditor_id ) AS dc_creditor_name
                            , a.sp_po_id
                            , a.i_is_status
                            , a.i_period
                            , a.i_period_contract
                            , a.f_total_amt
                            , a.i_is_last
                            , a.c_discription
                            , convert(varchar, d_period_date, 120) as d_period_date
                        FROM dbo.sp_tor_hdr_period a
                        INNER join sp_tor_contract b on b.sp_tor_contract_id = a.sp_tor_contract_id
                        WHERE sp_tor_hdr_period_id = @@IDENTITY
                        INSERT INTO dbo.sp_tor_item (tor_id
                            , contract_id
                            , sp_tor_hdr_period_id
                            , d_period_status_date
                            , act_user_id
                            , act_cost_id
                            , act_date_dt
                        ) VALUES (
                            (SELECT sp_tor_id FROM sp_tor_contract WHERE sp_tor_contract_id = " . sqlInt($data["sp_tor_contract_id"] ?? null) . ")
                            ," . sqlInt($data['sp_tor_contract_id'] ?? null) . "
                            ,@@IDENTITY
                            ,'" . sqlStr($data['d_period_date'] ?? null) . "'
                            ,{$_SESSION["user_id"]}
                            ,{$_SESSION["dc_cost_id"]}
                            ,'{$d_update}'
                        );
                        ";
            //                 echo $sql . '/*';
            //            print_r($arrValue);
            //            echo '*/';
            //            exit;
            $stmt = $db->QueryParam($sql, $arrValue);
            $ss_id = $db->Fetch($stmt);
            $re_id = $ss_id["id"];
            $dc_creditor_name = $ss_id["dc_creditor_name"];
            $c_doc_ref_contract = $ss_id["c_doc_ref_contract"];
            $i_period = $data["i_period"];
            $i_period_contract = $data["i_period_contract"];
            $d_period_date = $data['d_period_date'];
            $dc_cost2_id = $data['dc_cost_id'] ?? null;
            $f_total_amt = $data['f_total_amt'];
            // ****** dtl_auto
            $root = "data";
            $data = array();
            $msg = "";
            // ============== //
            $addField = null;
            $addValue = null;
            unset($data);
            unset($arrValue);
            // ============== //

            $data["sp_tor_id"] = $_REQUEST["tor_id"];
            $data["sp_tor_hdr_period_id"] = $re_id;
            $data["dc_bg_budget_type_id"] = $_REQUEST["dc_expense_budget_type_id"];
            $data["po_expense_id"] = $_REQUEST["sp_expense_id"];
            $data["i_hire_type"] = $_REQUEST["i_hire_type_l"];
            if ($data["i_hire_type"] == 0) {
                $data["i_product_type"] = null;
                $data["i_is_inv"] = null;
            } else {
                // $data["i_product_type"] = $_REQUEST["i_product_typehdr"];
                // $data["i_is_inv"] = $_REQUEST["i_is_inv"]; // เข้าคลัง หรือไม่เข้าคลัง
            }
            $data["i_product_type"] = $_REQUEST["i_product_type"] ?? null;

            //i_product_type am_mode_id inv_mode_id
            $data["inv_mode_id"] = $_REQUEST["inv_mode_id"] ?? null;
            $data["am_mode_id"] = $_REQUEST["am_mode_id"] ?? null;
            $data["c_name"] = $_REQUEST["c_name"];
            $data["i_qty"] = $_REQUEST["i_qty"];
            $data["f_net_unit_price"] = str_replace(',', '', $_REQUEST["f_total_amt"]);
            $data["f_net_total_price"] = $data["f_total_amt"] * $data["i_qty"];
            $data["dc_unit_type_id"] = $_REQUEST["sp_unit_type_id"];
            $data["dc_creditor_id"] = $db->GetDataBySQL('SELECT dc_creditor_id FROM sp_tor_contract WHERE  sp_tor_contract_id = ?', array($_REQUEST["sp_tor_contract_id"]));

            $data["dc_user_update_id"] = $_SESSION["user_id"];
            $data["dc_user_update_cost_id"] = $_SESSION["dc_cost_id"];
            $data["d_update"] = date("Y-m-d H:i:s");

            //        print_r($data);
            //        exit();
            $data["dc_user_create_id"] = $_SESSION["user_id"];
            $data["dc_user_create_cost_id"] = $_SESSION["dc_cost_id"];
            $data["d_create"] = date("Y-m-d H:i:s");

            foreach ($data as $fld => $value) {
                $arrValue[] = ($value != "") ? $value : null;
                $addField .= ", {$fld}";
                $addValue .= ", ?";
            }

            $sql = "
                                        SET NOCOUNT ON
                                        INSERT INTO sp_tor_dtl_period (" . substr($addField, 1) . ", i_enabled ) VALUES (" . substr($addValue, 1) . ",1);
                                        SELECT @@IDENTITY as id;";
            //                                                    echo $sql;
            //            print_r($arrValue);
            //            exit();
            $stmt = $db->QueryParam($sql, $arrValue);
            // *****
        }

        unset($data);
        unset($arrValue);

        if ($stmt) {
            $db->CommitTran();
            $re = array(
                "reval" => 0,
                "success" => "Success",
                "msg" => "บันทึกเรียบร้อยแล้ว",
                "id" => $re_id,
                "i_period" => $i_period,
                "i_period_contract" => $i_period_contract,
                "d_period_date" => $d_period_date,
                "c_doc_ref_contract" => $c_doc_ref_contract,
                "dc_creditor_name" => $dc_creditor_name,
                "f_total_amt" => $f_total_amt
            );
        } else {
            $db->RollBackTran();
            $re = array("reval" => 1, "success" => "Error", "msg" => "check statement : {$sql}");
        }
        echo json_encode($re);
        exit;
        break;
    case "UP_SP_TOR_HDR_PERIOD_PRO":
        require_once __DIR__ . '/projectPeriodBudget.php';
        $periodBudgetError = projectPeriodBudgetError($db, $_REQUEST);
        if ($periodBudgetError !== null) {
            $db->RollBackTran();
            echo json_encode(array('success'=>false,'msg'=>$periodBudgetError), JSON_UNESCAPED_UNICODE);
            exit;
        }
        $root = "data";
        $data = array();
        $msg = "";
        // ============== //
        $addField = null;
        $addValue = null;
        unset($data);
        unset($arrValue);
        // ============== //update dbo.sp_tor_hdr_period i_is_last = null where sp_tor_contract_id = {$data['sp_tor_contract_id']}
        $db->GetDataBySQL('update dbo.sp_tor_hdr_period set i_is_last = null where sp_tor_contract_id = ?', array($_REQUEST['sp_tor_contract_id']));
        $d_update = date("Y-m-d H:i:s");
        $data["sp_tor_contract_id"] = $_REQUEST['sp_tor_contract_id'];
        $data["dc_expense_budget_type_id"] = $_REQUEST['dc_expense_budget_type_id'] ?? null;
        $data["i_period"] = $_REQUEST['i_period'];
        $data["i_period_contract"] = $_REQUEST['i_period_contract'] ?? null;
        $data["i_pr_type1"] = $_REQUEST['i_pr_type1'] ?? null;
        $data["i_is_last"] = $_REQUEST['i_is_last'] ?? null;
        // $data["i_is_item"] = $_REQUEST['i_is_item'] ?? null;

        $data['d_doc_date'] = !empty($_REQUEST['d_doc_date']) ? $date->bc_to_ad($_REQUEST['d_doc_date']) : null;

        $data["sp_po_id"] = $db->GetDataBySQL('SELECT sp_po_id FROM sp_po_hdr WHERE isnull(i_is_po,0) = 0 and sp_tor_contract_id = ?', array($_REQUEST['sp_tor_contract_id']));
        $data["i_day"] = $_REQUEST['i_day'];
        $data["i_alert"] = $_REQUEST['i_alert'];
        $data['i_enabled'] = 1;
        $data['d_period_date'] = !empty($_REQUEST['d_period_date']) ? $date->bc_to_ad($_REQUEST['d_period_date']) : null;
        $data["f_total_amt"] = str_replace(",", "", $_REQUEST["f_total_amt"]);
        // $data["i_is_status"]		    = @$_REQUEST['i_seq_status'];
        $data["c_discription"] = $_REQUEST["c_discription"] ?? null;
        // $data["i_is_po"] = @$_REQUEST["i_is_po"];
        $data['dc_cost_id'] = $_REQUEST['dc_cost2_id'];
        $data['dc_creditor_id'] = $_REQUEST["dc_creditor_id"] ?? null;
        $data['i_joint_venture'] = $_REQUEST["i_is_join_venture_per"] ?? null;
        $data['i_is_product_last'] = $_REQUEST["i_is_product_last"] ?? null;
        if ($_REQUEST['sp_tor_hdr_period_id'] > 0) {
            if ($_REQUEST['copy_contract_dtl'] == 'save') {
                foreach ($data as $fldA => $value) {
                    $arrValue[] = ($value != "") ? $value : null;
                    $addField .= ", {$fldA} = ?";
                }
                $sql = "UPDATE sp_tor_hdr_period SET " . substr($addField, 1) . " WHERE sp_tor_hdr_period_id = ?";

                $arrValue[] = $_REQUEST["sp_tor_hdr_period_id"];

                //                  echo $sql;
                //                        print_r($arrValue);i_period_contract
                //                        exit();

                $stmt = $db->QueryParam($sql, $arrValue);

                $re_id = sqlIdSafe($_REQUEST['sp_tor_hdr_period_id']);
                $i_period = $data["i_period"];
                $i_period_contract = $data["i_period_contract"];
                $dc_creditor_name = null;
                $c_doc_ref_contract = null;
                $d_period_date = $data['d_period_date'];
                $f_total_amt = $data['f_total_amt'];
            } else {


                $data["sp_emp_id"] = $_SESSION["sp_emp_id"];
                $tor_id = sqlIdSafe($_REQUEST['tor_id'] ?? null);
                $count = $_REQUEST['i_period'] ?? null;   //$db->GetDataBySQL("select (count(*)+1) as count from dbo.sp_tor_contract where sp_tor_contract_id=?", array($data['sp_tor_contract_id']));
                $data['i_period'] = $count;
                //                $data["i_day"] = null;
                //                $data["i_alert"] = null;

                $row = $db->GetDataBySQL("select left(c_code,len(c_code)-5) as front,right(c_code,5) as back from dbo.sp_tor_contract where sp_tor_id=?", array($tor_id));
                $c_code = $row['front'] . '/' . $data['i_period'] . $row['back'];
                $data['c_contract_code'] = $c_code;
                foreach ($data as $fld => $value) {
                    $arrValue[] = ($value != "") ? $value : null;
                    $addField .= ", {$fld}";
                    $addValue .= ", ?";
                }
                //                            echo substr($addField, 1) . ") VALUES (" . substr($addValue, 1);
                //                            print_r($arrValue);
                //                            exit();
                $sql = "SET NOCOUNT ON
                    INSERT INTO dbo.sp_tor_hdr_period (" . substr($addField, 1) . ") VALUES (" . substr($addValue, 1) . ");
                    SELECT
                        a.sp_tor_hdr_period_id AS id
                        , a.sp_tor_contract_id
                        , b.c_code as c_doc_ref_contract
                        , b.dc_creditor_id
                        , (SELECT c_name FROM NMU.dbo.dc_creditor WHERE dc_creditor_id = b.dc_creditor_id ) AS dc_creditor_name
                        , a.sp_po_id
                        , a.i_is_status
                        , a.i_period
                        , a.i_period_contract
                        , a.f_total_amt
                        , a.i_is_last
                        , a.c_discription
                        , convert(varchar, d_period_date, 120) as d_period_date
                    FROM dbo.sp_tor_hdr_period a
                    INNER join sp_tor_contract b on b.sp_tor_contract_id = a.sp_tor_contract_id
                    WHERE sp_tor_hdr_period_id = @@IDENTITY
                    INSERT INTO dbo.sp_tor_item (tor_id
                        , contract_id
                        , sp_tor_hdr_period_id
                        , d_period_status_date
                        , act_user_id
                        , act_cost_id
                        , act_date_dt
                    ) VALUES (
                        (SELECT sp_tor_id FROM sp_tor_contract WHERE sp_tor_contract_id = " . sqlInt($data["sp_tor_contract_id"] ?? null) . ")
                        ," . sqlInt($data['sp_tor_contract_id'] ?? null) . "
                        ,@@IDENTITY
                        ,'" . sqlStr($data['d_period_date'] ?? null) . "'
                        ,{$_SESSION["user_id"]}
                        ,{$_SESSION["dc_cost_id"]}
                        ,'{$d_update}'
                    );
                    ";
                // echo $sql .'/*'; print_r($arrValue); echo '*/'; exit;
                $stmt = $db->QueryParam($sql, $arrValue);
                $ss_id = $db->Fetch($stmt);
                $re_id = $ss_id["id"];
                $dc_creditor_name = $ss_id["dc_creditor_name"];
                $c_doc_ref_contract = $ss_id["c_doc_ref_contract"];
                $i_period = $data["i_period"];
                $i_period_contract = $data["i_period_contract"];
                $d_period_date = $data['d_period_date'];
                $f_total_amt = $data['f_total_amt'];
            } //End coppies
        } else {

            $data["period_status_id"] = 4; //รอส่งมอบงาน
            $data["sp_emp_id"] = $_SESSION["sp_emp_id"];
            $tor_id = sqlIdSafe($_REQUEST['tor_id'] ?? null);
            $row = $db->GetDataBySQL("select left(c_code,len(c_code)-5) as front,right(c_code,5) as back from dbo.sp_tor_contract where sp_tor_id=?", array($tor_id));
            $c_code = $row['front'] . '/' . $data['i_period'] . $row['back'];
            $data['c_contract_code'] = $c_code;
            $data['dc_cost_id'] = $_REQUEST['dc_cost2_id'] ?? null;

            foreach ($data as $fld => $value) {
                $arrValue[] = ($value != "") ? $value : null;
                $addField .= ", {$fld}";
                $addValue .= ", ?";
            }
            //                        echo substr($addField, 1) . ") VALUES (" . substr($addValue, 1);
            //                        print_r($arrValue);
            //                        exit();
            $sql = "SET NOCOUNT ON
                    INSERT INTO dbo.sp_tor_hdr_period (" . substr($addField, 1) . ") VALUES (" . substr($addValue, 1) . ");
                    SELECT
                        a.sp_tor_hdr_period_id AS id
                        , a.sp_tor_contract_id
                        , b.c_code as c_doc_ref_contract
                        , b.dc_creditor_id
                        , (SELECT c_name FROM NMU.dbo.dc_creditor WHERE dc_creditor_id = b.dc_creditor_id ) AS dc_creditor_name
                        , a.sp_po_id
                        , a.i_is_status
                        , a.i_period
                        , a.i_period_contract
                        , a.f_total_amt
                        , a.i_is_last
                        , a.c_discription

                        , convert(varchar, d_period_date, 120) as d_period_date
                    FROM dbo.sp_tor_hdr_period a
                    INNER join sp_tor_contract b on b.sp_tor_contract_id = a.sp_tor_contract_id
                    WHERE sp_tor_hdr_period_id = @@IDENTITY
                    INSERT INTO dbo.sp_tor_item (tor_id
                        , contract_id
                        , sp_tor_hdr_period_id
                        , d_period_status_date
                        , act_user_id
                        , act_cost_id
                        , act_date_dt
                    ) VALUES (
                        (SELECT sp_tor_id FROM sp_tor_contract WHERE sp_tor_contract_id = " . sqlInt($data["sp_tor_contract_id"] ?? null) . ")
                        ," . sqlInt($data['sp_tor_contract_id'] ?? null) . "
                        ,@@IDENTITY
                        ,'" . sqlStr($data['d_period_date'] ?? null) . "'
                        ,{$_SESSION["user_id"]}
                        ,{$_SESSION["dc_cost_id"]}
                        ,'{$d_update}'
                    );
                    ";
            // echo $sql .'/*'; print_r($arrValue); echo '*/'; exit;
            $stmt = $db->QueryParam($sql, $arrValue);

            $ss_id = $db->Fetch($stmt);
            $re_id = $ss_id["id"];
            $dc_creditor_name = $ss_id["dc_creditor_name"];
            $c_doc_ref_contract = $ss_id["c_doc_ref_contract"];
            $i_period = $data["i_period"];
            $i_period_contract = $data["i_period_contract"];
            $d_period_date = $data['d_period_date'];
            $dc_cost2_id = $data['dc_cost_id'];
            $f_total_amt = $data['f_total_amt'];
        }
        $dc_cost2_id = $data['dc_cost_id'];
        $addField = null;
        $addValue = null;
        unset($data);
        unset($arrValue);

        if ($stmt) {
            $db->CommitTran();
            $re = array(
                "reval" => 0,
                "success" => "Success",
                "msg" => "บันทึกเรียบร้อยแล้ว",
                "id" => $re_id,
                "i_period" => $i_period,
                "i_period_contract" => $i_period_contract,
                "d_period_date" => $d_period_date,
                "c_doc_ref_contract" => $c_doc_ref_contract,
                "dc_creditor_name" => $dc_creditor_name,
                "dc_cost2_id" => $dc_cost2_id,
                "f_total_amt" => $f_total_amt
            );
        } else {
            $db->RollBackTran();
            $re = array("reval" => 1, "success" => "Error", "msg" => "check statement : {$sql}");
        }
        echo json_encode($re);
        exit;
        break;
    case "UP_SP_TOR_HDR_PERIOD_PO":
        $root = "data";
        $data = array();
        $msg = "";
        // ============== //
        $addField = null;
        $addValue = null;
        unset($data);
        unset($arrValue);
        // ============== //
        $db->GetDataBySQL('update dbo.sp_tor_hdr_period set i_is_last = null where sp_tor_contract_id = ?', array($_REQUEST['sp_tor_contract_id']));
        $d_update = date("Y-m-d H:i:s");
        $data["sp_tor_contract_id"] = $_REQUEST['sp_tor_contract_id'];
        $data["i_period"] = $_REQUEST['i_period'];
        $data["i_period_contract"] = $_REQUEST['i_period_contract'];
        $data["i_is_last"] = @$_REQUEST['i_is_last'];
        $data['d_doc_date'] = !empty($_REQUEST['d_doc_date']) ? $date->bc_to_ad($_REQUEST['d_doc_date']) : null;

        $data["sp_po_id"] = $_REQUEST['sp_po_id'];
        $data["i_day"] = $_REQUEST['i_day'];
        $data["i_alert"] = $_REQUEST['i_alert'];

        $data['d_period_date'] = !empty($_REQUEST['d_period_date']) ? $date->bc_to_ad($_REQUEST['d_period_date']) : null;
        $data["f_total_amt"] = str_replace(",", "", $_REQUEST["f_total_amt"]);
        // $data["i_is_status"]                 = @$_REQUEST['i_seq_status'];
        $data["c_discription"] = $_REQUEST["c_discription"];
        // $data["i_is_po"]                     = @$_REQUEST["i_is_po"];

        if ($_REQUEST['sp_tor_hdr_period_id'] > 0) {

            foreach ($data as $fldA => $value) {
                $arrValue[] = ($value != "") ? $value : null;
                $addField .= ", {$fldA} = ?";
            }
            $sql = "UPDATE sp_tor_hdr_period SET " . substr($addField, 1) . " WHERE sp_tor_hdr_period_id = ?";
            $arrValue[] = $_REQUEST["sp_tor_hdr_period_id"];
            $stmt = $db->QueryParam($sql, $arrValue);

            $re_id = sqlIdSafe($_REQUEST['sp_tor_hdr_period_id']);
            $i_period = $data["i_period"];
            $i_period_contract = $data["i_period_contract"];
            $dc_creditor_name = null;
            $c_doc_ref_contract = null;
            $d_period_date = $data['d_period_date'];
            $f_total_amt = $data['f_total_amt'];
        } else {

            foreach ($data as $fld => $value) {
                $arrValue[] = ($value != "") ? $value : null;
                $addField .= ", {$fld}";
                $addValue .= ", ?";
            }

            $sql = "
                    SET NOCOUNT ON
                    INSERT INTO dbo.sp_tor_hdr_period (" . substr($addField, 1) . ") VALUES (" . substr($addValue, 1) . ");

                    SELECT
                        a.sp_tor_hdr_period_id AS id
                        , a.sp_tor_contract_id
                        , b.c_code  as c_doc_ref_contract
                        , b.dc_creditor_id
                        , (SELECT c_name FROM NMU.dbo.dc_creditor WHERE dc_creditor_id = b.dc_creditor_id ) AS dc_creditor_name
                        , a.sp_po_id
                        , a.i_is_status
                        , a.i_period
                        , a.i_period_contract
                        , a.f_total_amt
                        , a.i_is_last
                        , a.c_discription
                        , convert(varchar, d_period_date, 120) as d_period_date
                    FROM dbo.sp_tor_hdr_period a
                    INNER join sp_tor_contract b on b.sp_tor_contract_id = a.sp_tor_contract_id
                    WHERE sp_tor_hdr_period_id = @@IDENTITY

                    INSERT INTO dbo.sp_tor_item (
                        tor_id
                        ,contract_id
                        ,sp_tor_hdr_period_id
                        ,d_period_status_date
                        , act_user_id , act_cost_id , act_date_dt
                    ) VALUES (
                        (SELECT sp_tor_id FROM sp_tor_contract WHERE sp_tor_contract_id = " . sqlInt($data["sp_tor_contract_id"] ?? null) . ")
                        ," . sqlInt($data['sp_tor_contract_id'] ?? null) . "
                        ,@@IDENTITY
                        ,'" . sqlStr($data['d_period_date'] ?? null) . "'
                        ,{$_SESSION["user_id"]}
                        ,{$_SESSION["dc_cost_id"]}
                        ,'{$d_update}'
                    );

                    ";
            // echo $sql .'/*'; print_r($arrValue); echo '*/'; exit;
            $stmt = $db->QueryParam($sql, $arrValue);

            $ss_id = $db->Fetch($stmt);
            $re_id = $ss_id["id"];
            $dc_creditor_name = $ss_id["dc_creditor_name"];
            $c_doc_ref_contract = $ss_id["c_doc_ref_contract"];
            $i_period = $data["i_period"];
            $i_period_contract = $data["i_period_contract"];
            $d_period_date = $data['d_period_date'];
            $f_total_amt = $data['f_total_amt'];
        }


        $addField = null;
        $addValue = null;
        unset($data);
        unset($arrValue);

        if ($stmt) {
            $db->CommitTran();
            $re = array(
                "reval" => 0,
                "success" => "Success",
                "msg" => "บันทึกเรียบร้อยแล้ว",
                "id" => $re_id,
                "i_period" => $i_period,
                "i_period_contract" => $i_period_contract,
                "d_period_date" => $d_period_date,
                "c_doc_ref_contract" => $c_doc_ref_contract,
                "dc_creditor_name" => $dc_creditor_name,
                "f_total_amt" => $f_total_amt
            );
        } else {
            $db->RollBackTran();
            $re = array("reval" => 1, "success" => "Error", "msg" => "check statement : {$sql}");
        }
        echo json_encode($re);
        exit;
        break;
    case "DELETE_SP_PROJECT_HDR_PERIOD":

        $sql = "UPDATE dbo.sp_tor_hdr_period set i_enabled  = 2
                WHERE sp_tor_hdr_period_id = ? ;";
        $arrValue[] = $_REQUEST['id'] ?? null;
        //        echo $sql; print_r($arrValue); exit();
        $stmt = $db->QueryParam($sql, $arrValue);
        break;
    case "DELETE_SP_TOR_DTL_PERIOD":
        $sql = " UPDATE sp_tor_dtl_period
        SET i_enabled = 2
        WHERE sp_tor_dtl_period_id = ?";
        /* $sql = "DELETE sp_tor_dtl_period
          //         WHERE sp_tor_dtl_period_id = ? ;"; */ //ตัวเก่าจะลบข้อมูลแล้วหายไปเลย ทำให้ผ่านรายการแล้ว ไปทำต่อ ไอดีอาจจะมีหายได้
        $arrValue[] = $_REQUEST['id'] ?? null;
        $stmt = $db->QueryParam($sql, $arrValue);
        break;
    case "DELETE_SP_TOR_HDR_PERIOD":
        $sql = "UPDATE sp_tor_hdr_period
        SET i_enabled = 2
        WHERE sp_tor_hdr_period_id = ? ;";
        /*  $sql = "DELETE sp_tor_hdr_period
          WHERE sp_tor_hdr_period_id = ? ;

          DELETE sp_tor_dtl_period
          WHERE sp_tor_hdr_period_id = ?"; */  //ตัวเก่าจะลบข้อมูลแล้วหายไปเลย ทำให้ผ่านรายการแล้ว ไปทำต่อ ไอดีอาจจะมีหายได้
        $arrValue[] = $_REQUEST['id'] ?? null;
        $arrValue[] = $_REQUEST['id'] ?? null;
        $stmt = $db->QueryParam($sql, $arrValue);
        break;
    // ✅ เพิ่มตรงนี้
    case "RESTORE_SP_TOR_HDR_PERIOD":
        $sql = "UPDATE sp_tor_dtl_period
            SET i_enabled = 1
            WHERE sp_tor_hdr_period_id = ?;
            UPDATE sp_tor_hdr_period
            SET i_enabled = 1
            WHERE sp_tor_hdr_period_id = ?;";
        $arrValue[] = $_REQUEST['id'] ?? null;
        $arrValue[] = $_REQUEST['id'] ?? null;
        $stmt = $db->QueryParam($sql, $arrValue);
        break;
    case "UP_SP_TOR_DTL_PERIOD":
        $root = "data";
        $data = array();

        $mode = $_REQUEST["mode"];
        $arrParam = array();
        $addField = null;
        $addValue = null;
        $arrValue = array();
        $Arr = json_decode($_REQUEST["data"], true);
        foreach ($Arr as $fldd) {
            $data["sp_tor_id"] = $fldd["sp_tor_id"];
            $data["sp_tor_dtl_id"] = $fldd["sp_tor_dtl_id"];
            $data["sp_tor_hdr_period_id"] = $fldd["sp_tor_hdr_period_id"];
            $data["i_qty"] = $fldd["i_qty"];
            $data["c_name"] = $db->GetDataBySQL('SELECT c_name FROM sp_tor_bidder_dtl a
                                                WHERE (SELECT sp_tor_bidder_dtl_id FROM sp_tor_victory aa WHERE a.sp_tor_bidder_dtl_id = aa.sp_tor_bidder_dtl_id group by sp_tor_bidder_dtl_id) IS NOT NULL
                                                    AND a.sp_tor_id = ?
                                                    AND a.dc_creditor_id = (SELECT dc_creditor_id FROM sp_tor_contract WHERE sp_tor_contract_id = ?)
                                                    AND a.sp_tor_dtl_id  = ?', array($fldd["sp_tor_id"], $fldd["sp_tor_contract_id"], $fldd["sp_tor_dtl_id"]));
            $data["f_net_unit_price"] = $db->GetDataBySQL('SELECT f_unit_price FROM sp_tor_bidder_dtl a
                                                WHERE (SELECT sp_tor_bidder_dtl_id FROM sp_tor_victory aa WHERE a.sp_tor_bidder_dtl_id = aa.sp_tor_bidder_dtl_id group by sp_tor_bidder_dtl_id) IS NOT NULL
                                                    AND a.sp_tor_id = ?
                                                    AND a.dc_creditor_id = (SELECT dc_creditor_id FROM sp_tor_contract WHERE sp_tor_contract_id = ?)
                                                    AND a.sp_tor_dtl_id  = ?', array($fldd["sp_tor_id"], $fldd["sp_tor_contract_id"], $fldd["sp_tor_dtl_id"]));
            $data["f_net_total_price"] = $data["f_net_unit_price"] * $data["i_qty"];
            $data["dc_unit_type_id"] = $db->GetDataBySQL('SELECT dc_unit_type_id FROM sp_tor_bidder_dtl a
                                                WHERE (SELECT sp_tor_bidder_dtl_id FROM sp_tor_victory aa WHERE a.sp_tor_bidder_dtl_id = aa.sp_tor_bidder_dtl_id group by sp_tor_bidder_dtl_id) IS NOT NULL
                                                    AND a.sp_tor_id = ?
                                                    AND a.dc_creditor_id = (SELECT dc_creditor_id FROM sp_tor_contract WHERE sp_tor_contract_id = ?)
                                                    AND a.sp_tor_dtl_id  = ?', array($fldd["sp_tor_id"], $fldd["sp_tor_contract_id"], $fldd["sp_tor_dtl_id"]));

            $data["c_unit"] = $db->GetDataBySQL('SELECT c_unit FROM sp_tor_dtl WHERE  sp_tor_dtl_id = ?', array($fldd["sp_tor_dtl_id"]));
            $data["dc_bg_budget_type_id"] = $db->GetDataBySQL('SELECT dc_bg_budget_type_id FROM sp_tor_dtl WHERE  sp_tor_dtl_id = ?', array($fldd["sp_tor_dtl_id"]));
            $data["po_expense_id"] = $db->GetDataBySQL('SELECT po_expense_id FROM sp_tor_dtl WHERE  sp_tor_dtl_id = ?', array($fldd["sp_tor_dtl_id"]));
            $data["i_hire_type"] = $db->GetDataBySQL('SELECT i_hire_type FROM sp_tor_dtl WHERE  sp_tor_dtl_id = ?', array($fldd["sp_tor_dtl_id"]));
            $data["i_product_type"] = $db->GetDataBySQL('SELECT i_product_type FROM sp_tor_dtl WHERE  sp_tor_dtl_id = ?', array($fldd["sp_tor_dtl_id"]));
            $data["i_is_inv"] = $db->GetDataBySQL('SELECT i_is_inv FROM sp_tor_dtl WHERE  sp_tor_dtl_id = ?', array($fldd["sp_tor_dtl_id"]));
            $data["dc_creditor_id"] = $db->GetDataBySQL('SELECT dc_creditor_id FROM sp_tor_contract WHERE  sp_tor_contract_id = ?', array($fldd["sp_tor_contract_id"]));

            $data["dc_user_update_id"] = $_SESSION["user_id"];
            $data["dc_user_update_cost_id"] = $_SESSION["dc_cost_id"];
            $data["d_update"] = date("Y-m-d H:i:s");

            $data["dc_user_create_id"] = $_SESSION["user_id"];
            $data["dc_user_create_cost_id"] = $_SESSION["dc_cost_id"];
            $data["d_create"] = date("Y-m-d H:i:s");

            foreach ($data as $fld => $value) {
                $arrValue[] = ($value != "") ? $value : null;
                $addField .= ", {$fld}";
                $addValue .= ", ?";
            }

            $sql = "
				SET NOCOUNT ON
				INSERT INTO sp_tor_dtl_period (" . substr($addField, 1) . ") VALUES (" . substr($addValue, 1) . ");
				SELECT @@IDENTITY as id;";

            $stmt = $db->QueryParam($sql, $arrValue);
            $ss_id = $db->Fetch($stmt);
            $re_id = $ss_id["id"];

            $addField = null;
            $addValue = null;
            unset($data);
            unset($arrValue);
        }
        break;
    case "UP_SP_TOR_DTL_PERIOD_NEW":
        $root = "data";
        $data = array();
        $msg = "";
        // ============== //
        $addField = null;
        $addValue = null;
        unset($data);
        unset($arrValue);
        // ============== //

        // [FUND-GUARD] หน้าจอที่ส่ง check_fund=1 จะถูกตรวจว่าแหล่งเงินของงวดตรงกับแหล่งเงินของ PR/รายการ/สัญญา/การจองเงินหรือไม่
        // ถ้าไม่ตรงและยังไม่ได้ยืนยัน (confirm_fund_mismatch=1) จะไม่บันทึก แล้วตอบ fund_mismatch=true ให้หน้าจอถามยืนยัน
        // (เหตุ: งวดที่ตั้งแหล่งเงินผิดจะถูกคัดลอกต่อไปยังใบตรวจรับ/ใบเบิก/PDF จึงเตือนที่ต้นทาง)
        if (($_REQUEST["check_fund"] ?? "") == "1" && ($_REQUEST["confirm_fund_mismatch"] ?? "") != "1" && intval($_REQUEST["dc_bg_budget_type_id"] ?? 0) > 0) {
            $fg_tor = intval($_REQUEST["sp_tor_id"] ?? 0);
            $fg_sel = intval($_REQUEST["dc_bg_budget_type_id"]);
            $fg_funds = array();
            $fg_stmt = $db->QueryParam("
                SELECT dc_expense_budget_type_id AS f FROM sp_tor WHERE tor_id = ? AND dc_expense_budget_type_id IS NOT NULL
                UNION SELECT dc_expense_budget_type2_id FROM sp_tor WHERE tor_id = ? AND dc_expense_budget_type2_id IS NOT NULL
                UNION SELECT dc_expense_budget_type3_id FROM sp_tor WHERE tor_id = ? AND dc_expense_budget_type3_id IS NOT NULL
                UNION SELECT dc_expense_budget_type_id FROM sp_tor_contract WHERE sp_tor_id = ? AND dc_expense_budget_type_id IS NOT NULL
                UNION SELECT dc_expense_budget_type2_id FROM sp_tor_contract WHERE sp_tor_id = ? AND dc_expense_budget_type2_id IS NOT NULL
                UNION SELECT dc_expense_budget_type3_id FROM sp_tor_contract WHERE sp_tor_id = ? AND dc_expense_budget_type3_id IS NOT NULL
                UNION SELECT dc_budget_type_id FROM NMU_EIS..bg_reserve_money WHERE pr_id = ? AND i_sys = 1 AND i_enable = 1 AND dc_budget_type_id IS NOT NULL
                UNION SELECT o.dc_expense_budget_type_id FROM sp_tor_contract c CROSS APPLY (SELECT TOP 1 x.dc_expense_budget_type_id FROM NMU_EIS..bg_overlap_hdr x WHERE x.c_code = LTRIM(RTRIM(c.c_overlap)) AND x.dc_expense_budget_type_id IS NOT NULL ORDER BY CASE WHEN x.i_enable = 1 THEN 0 ELSE 1 END, x.bg_overlap_hdr_id DESC) o WHERE c.sp_tor_id = ? AND NULLIF(LTRIM(RTRIM(c.c_overlap)), '') IS NOT NULL
                UNION SELECT o.dc_expense_budget_type_id FROM sp_tor_contract c CROSS APPLY (SELECT TOP 1 x.dc_expense_budget_type_id FROM NMU_EIS..bg_overlap_hdr x WHERE x.c_code = LTRIM(RTRIM(c.c_overlap2)) AND x.dc_expense_budget_type_id IS NOT NULL ORDER BY CASE WHEN x.i_enable = 1 THEN 0 ELSE 1 END, x.bg_overlap_hdr_id DESC) o WHERE c.sp_tor_id = ? AND NULLIF(LTRIM(RTRIM(c.c_overlap2)), '') IS NOT NULL",
                array($fg_tor, $fg_tor, $fg_tor, $fg_tor, $fg_tor, $fg_tor, $fg_tor, $fg_tor, $fg_tor));
            while ($fg_row = $db->Fetch($fg_stmt)) {
                if (intval($fg_row["f"]) > 0) $fg_funds[] = intval($fg_row["f"]);
            }
            // ไม่มีข้อมูลเทียบ (เช่น ตรวจไม่ได้) = ไม่เตือน ไม่ขวางการทำงาน
            if (count($fg_funds) > 0 && !in_array($fg_sel, $fg_funds, true)) {
                $fg_names = array();
                foreach (array_unique($fg_funds) as $fg_id) {
                    $fg_names[] = $db->GetDataBySQL("SELECT TOP 1 c_name FROM " . DB_CENTER . "dc_expense_budget_type WHERE dc_expense_budget_type_id = ?", array($fg_id));
                }
                $fg_sel_name = $db->GetDataBySQL("SELECT TOP 1 c_name FROM " . DB_CENTER . "dc_expense_budget_type WHERE dc_expense_budget_type_id = ?", array($fg_sel));
                $db->RollBackTran();
                echo json_encode(array(
                    "reval" => 2,
                    "success" => false,
                    "fund_mismatch" => true,
                    "msg" => "แหล่งเงินที่เลือก \"" . $fg_sel_name . "\" ไม่ตรงกับแหล่งเงินของ PR/การจองเงิน (" . implode(", ", $fg_names) . ")",
                ));
                exit;
            }
        }

        $data["sp_tor_id"] = $_REQUEST["sp_tor_id"];
        $data["sp_tor_hdr_period_id"] = $_REQUEST["sp_tor_hdr_period_id"];
        $data["dc_bg_budget_type_id"] = $_REQUEST["dc_bg_budget_type_id"];
        $data["po_expense_id"] = $_REQUEST["po_expense_id"];
        $data["i_hire_type"] = $_REQUEST["i_hire_type"];
        $data["i_is_item"] = $_REQUEST["i_is_item"] ?? null;
        if ($_REQUEST["i_hire_type"] == 0) {
            $data["i_product_type"] = null;
            $data["i_is_inv"] = null;
        } else {
            $data["i_product_type"] = $_REQUEST["i_product_type"];
            $data["i_is_inv"] = $_REQUEST["i_is_inv"];
        }

        //i_product_type am_mode_id inv_mode_id
        $data["inv_mode_id"] = $_REQUEST["inv_mode_id"] ?? null;
        $data["am_mode_id"] = $_REQUEST["am_mode_id"] ?? null;
        $data["c_name"] = $_REQUEST["c_name"];
        $data["i_qty"] = $_REQUEST["i_qty"];
        $data["f_net_unit_price"] = str_replace(',', '', $_REQUEST["f_net_unit_price"]);
        $data["f_net_total_price"] = $data["f_net_unit_price"] * $data["i_qty"];
        $data["dc_unit_type_id"] = $_REQUEST["dc_unit_type_id"];
        $data["dc_creditor_id"] = $db->GetDataBySQL('SELECT dc_creditor_id FROM sp_tor_contract WHERE  sp_tor_contract_id = ?', array($_REQUEST["sp_tor_contract_id"]));

        $data["dc_user_update_id"] = $_SESSION["user_id"];
        $data["dc_user_update_cost_id"] = $_SESSION["dc_cost_id"];
        $data["d_update"] = date("Y-m-d H:i:s");

        //        print_r($data);
        //        exit();
        if ($_REQUEST["sp_tor_dtl_period_id"] == null) {

            $data["dc_user_create_id"] = $_SESSION["user_id"];
            $data["dc_user_create_cost_id"] = $_SESSION["dc_cost_id"];
            $data["d_create"] = date("Y-m-d H:i:s");

            foreach ($data as $fld => $value) {
                $arrValue[] = ($value != "") ? $value : null;
                $addField .= ", {$fld}";
                $addValue .= ", ?";
            }

            $sql = "
                    SET NOCOUNT ON
                    INSERT INTO sp_tor_dtl_period (" . substr($addField, 1) . ", i_enabled ) VALUES (" . substr($addValue, 1) . ",1);
                    SELECT @@IDENTITY as id;";
            $stmt = $db->QueryParam($sql, $arrValue);
        } else {
            foreach ($data as $fldA => $value) {
                $arrValue[] = ($value != "") ? $value : null;
                $addField .= ", {$fldA} = ?";
            }
            $sql = "UPDATE sp_tor_dtl_period SET " . substr($addField, 1) . " WHERE sp_tor_dtl_period_id = ?";
            $arrValue[] = $_REQUEST["sp_tor_dtl_period_id"];
            $stmt = $db->QueryParam($sql, $arrValue);
        }
        // $ss_id    = $db->Fetch($stmt);
        // $re_id        = $ss_id["id"];

        $addField = null;
        $addValue = null;
        unset($data);
        unset($arrValue);
        break;
    case "LISTTORDTL":

        ###########################################
        $root = "data";
        $data = array();
        $sqlMain = "SELECT * FROM(
                        SELECT
                            a.sp_tor_id
                            ,a.sp_tor_dtl_id
                            ,a.i_qty AS i_qty_all
                            ,(SELECT SUM(i_qty) FROM sp_tor_dtl_period aa WHERE aa.sp_tor_dtl_id = a.sp_tor_dtl_id AND aa.sp_tor_id= a.sp_tor_id) AS i_qty_use
                            ,(SELECT c_name FROM dc_unit_type aa WHERE aa.dc_unit_type_id = a.dc_unit_type_id) AS c_unit
                            ,a.c_name
                            ,a.f_unit_price
                        FROM sp_tor_bidder_dtl a
                        WHERE sp_tor_id = ?
                            AND a.dc_creditor_id = ?
                            AND (SELECT sp_tor_bidder_dtl_id FROM sp_tor_victory aa WHERE a.sp_tor_bidder_dtl_id = aa.sp_tor_bidder_dtl_id group by sp_tor_bidder_dtl_id) IS NOT NULL
                        ) a
                    WHERE ISNULL(a.i_qty_use,0) < ISNULL(a.i_qty_all,0) ";

        $arrValue[] = $_REQUEST['sp_tor_id'];
        $arrValue[] = $_REQUEST['dc_creditor_id'];

        //        echo $sqlMain;
        //        print_r($arrValue);
        //        exit();
        $stmt = $db->QueryParam($sqlMain, $arrValue);
        $i = @$start + 1;
        while ($row = $db->Fetch($stmt)) {
            $temp = array(
                "no" => $i++,
                "sp_tor_dtl_id" => $row["sp_tor_dtl_id"],
                "sp_tor_id" => intval($row["sp_tor_id"]),
                "i_qty" => $row["i_qty_all"] - $row["i_qty_use"],
                "i_qty_all" => $row["i_qty_all"],
                "c_unit" => $row["c_unit"],
                "c_name" => $row["c_name"],
                "f_unit_price" => number_format($row["f_unit_price"], 2),
                "f_total_price" => number_format($row["f_unit_price"] * $row["i_qty_all"], 2),
            );
            ${$root}[] = $temp;
        }

        echo json_encode(array("debug" => true, "totalCount" => $i, $root => ${$root}));
        exit();

        break;
    case "UP_SP_TOR_CONTRACT_NEXT":

        // echo print_r($_REQUEST);exit;
        $root = "data";
        $data = array();
        $msg = "";
        // ============== //
        $addField = null;
        $addValue = null;
        unset($data);
        unset($arrValue);
        // ============== //
        // d_start_date
        // f_total_average
        // c_name_egp
        $data["d_start_date"] = !empty($_REQUEST['d_start_date']) ? $date->bc_to_ad($_REQUEST['d_po_date']) : null;

        $data["c_discription"] = $_REQUEST["c_discription"];
        $data["d_po_date"] = !empty($_REQUEST['d_po_date']) ? $date->bc_to_ad($_REQUEST['d_po_date']) : null;
        $data["c_po_no"] = $_REQUEST["c_po_no"];
        $data["i_delivery"] = $_REQUEST["i_delivery"];
        $data["i_type_fine"] = $_REQUEST["i_type_fine"];
        $data["f_fine"] = str_replace(",", "", $_REQUEST["f_fine"]);
        $data["dc_user_update_id"] = $_SESSION["user_id"];
        $data["dc_user_update_cost_id"] = $_SESSION["dc_cost_id"];
        $data["d_update"] = date("Y-m-d H:i:s");
        $data["i_is_join_venture"] = $_REQUEST["i_is_join_venture"] ?? null;
        //>>>>>>>>>>>>>>>>>>>>>>

        if (@$_REQUEST["i_is_bank_warranty0"] == 1) {
            $data["i_is_warranty"] = null;
            $data["cashiercheque_on"] = null;
            $data["i_is_warranty_book"] = null;
        } else {
            $data["i_is_warranty"] = @$_REQUEST["i_is_bank_warranty"];
            $data["cashiercheque_on"] = @$_REQUEST["i_is_cashiercheque_warranty"];
            $data["i_is_warranty_book"] = @$_REQUEST["i_is_bank_warranty1"];
        }

        if (@$_REQUEST["i_is_expense_monthly"] == 1) {
            $data["i_is_monthly"] = @$_REQUEST["i_is_expense_monthly"];
        } else {
            $data["i_is_monthly"] = null;
        }

        if (@$_REQUEST["i_is_bank_warranty"] == 1) {
            $data["book_no"] = $_REQUEST["c_books_receipt"] ?? null;
            $data["book_seq"] = $_REQUEST["c_receipt_no"];
            $data["d_book_date"] = !empty($_REQUEST['d_book_date']) ? $date->bc_to_ad($_REQUEST['d_book_date']) : null;
            $data["f_warranty_amt"] = str_replace(',', '', $_REQUEST["f_warranty_amt"]);
            $data["c_remark"] = $_REQUEST["c_remark"];
        } else {
            $data["book_no"] = null;
            $data["book_seq"] = null;
            $data["d_book_date"] = null;
            $data["i_is_percen"] = null;
            $data["f_warranty_amt"] = null;
            $data["c_remark"] = null;
        }

        if (@$_REQUEST["i_is_cashiercheque_warranty"] == 1) {
            $data["cashiercheque_on"] = $_REQUEST["c_books_cashiercheque"] ?? ($_REQUEST["c_receipt_cashiercheque"] ?? 1);
            $data["cashiercheque_seq"] = $_REQUEST["c_receipt_cashiercheque"] ?? null;
            $data["d_cashiercheque_data"] = !empty($_REQUEST['d_cashiercheque_date']) ? $date->bc_to_ad($_REQUEST['d_cashiercheque_date']) : null;
            $data["f_warranty_cashiercheque"] = str_replace(',', '', $_REQUEST["f_cashiercheque_warranty_amt2"]);
            $data["c_remark_cashiercheque"] = $_REQUEST["c_comment2"];
        } else {
            $data["cashiercheque_on"] = null;
            $data["cashiercheque_seq"] = null;
            $data["d_cashiercheque_data"] = null;
            $data["f_warranty_cashiercheque"] = null;
            $data["c_remark_cashiercheque"] = null;
        }

        if (@$_REQUEST["i_is_bank_warranty1"] == 1) {
            $data["book_warranty_no"] = $_REQUEST["c_doc_no"];
            $data["d_book_warranty_date"] = !empty($_REQUEST['d_doc_date1']) ? $date->bc_to_ad($_REQUEST['d_doc_date1']) : null;
            $data["dc_bank_id"] = $_REQUEST["dc_bank_id"];
            $data["f_book_warranty_amt"] = str_replace(',', '', $_REQUEST["f_warranty_amt1"]);
            $data["d_book_warranty_end"] = !empty($_REQUEST['d_expire_warranty']) ? $date->bc_to_ad($_REQUEST['d_expire_warranty']) : null;
            $data["c_remark1"] = $_REQUEST["c_comment1"];
        } else {
            $data["book_warranty_no"] = null;
            $data["d_book_warranty_date"] = null;
            $data["dc_bank_id"] = null;
            $data["f_book_warranty_amt"] = null;
            $data["d_book_warranty_end"] = null;
            $data["c_remark1"] = null;
        }

        //>>>>>>>>>>>>>>>>>>>>>>
        // if ($_REQUEST["sp_tor_dtl_period_id"] == null) {
        //     $data["dc_user_create_id"]            = $_SESSION["user_id"];
        //     $data["dc_user_create_cost_id"]       = $_SESSION["dc_cost_id"];
        //     $data["d_create"]                     = date("Y-m-d H:i:s");
        //     foreach ($data as $fld => $value) {
        //         $arrValue[] = ($value != "") ? $value : null;
        //         $addField .= ", {$fld}";
        //         $addValue .= ", ?";
        //     }
        //     $sql    = "
        //             SET NOCOUNT ON
        //             INSERT INTO sp_tor_dtl_period (" . substr($addField, 1) . ") VALUES (" . substr($addValue, 1) . ");
        //             SELECT @@IDENTITY as id;";
        //     $stmt = $db->QueryParam($sql, $arrValue);
        // } else {
        foreach ($data as $fldA => $value) {
            $arrValue[] = ($value != "") ? $value : null;
            $addField .= ", {$fldA} = ?";
        }
        $sql = "UPDATE sp_tor_contract SET " . substr($addField, 1) . " WHERE sp_tor_contract_id = ?";
        $arrValue[] = $_REQUEST["sp_tor_contract_id"];
        $stmt = $db->QueryParam($sql, $arrValue);
        // }
        // $ss_id    = $db->Fetch($stmt);
        // $re_id        = $ss_id["id"];

        $addField = null;
        $addValue = null;
        unset($data);
        unset($arrValue);
        break;

    case "LIST_SP_PO_HDR":

        ###########################################
        $root = "data";
        $data = array();

        $sqlMain = "SELECT * FROM(
                        SELECT
                            sp_po_id
                            ,sp_tor_contract_id
                            ,sp_tor_id
                            ,dc_creditor_id
                            ,c_name
                            ,c_code
                            ,c_doc_ref
                            ,c_discription
                            ,i_is_status
                            ,i_is_po
                            ,convert(varchar, d_due_date , 120) as d_due_date
                            ,f_total_amt
                        FROM sp_po_hdr a
                        WHERE i_is_po = 1 and sp_tor_contract_id = ?
                    )a ";

        $stmt = $db->QueryParam($sqlMain, array($_REQUEST['sp_tor_contract_id']));
        $i = @$start + 1;
        while ($row = $db->Fetch($stmt)) {
            $temp = array(
                "no" => $i++,
                "sp_po_id" => $row["sp_po_id"],
                "sp_tor_contract_id" => $row["sp_tor_contract_id"],
                "sp_tor_id" => $row["sp_tor_id"],
                "dc_creditor_id" => $row["dc_creditor_id"],
                "c_name" => $row["c_name"],
                "c_code" => $row["c_code"],
                "c_doc_ref" => $row["c_doc_ref"],
                "c_discription" => $row["c_discription"],
                "i_is_status" => $row["i_is_status"],
                "i_is_po" => $row["i_is_po"],
                "d_due_date" => $date->extDateBuddha($row["d_due_date"]),
                "f_total_amt" => number_format($row["f_total_amt"], 2),
            );
            ${$root}[] = $temp;
        }

        echo json_encode(array("debug" => true, "totalCount" => $i, $root => ${$root}));
        exit();

        break;
    case "UP_SP_PO":
        $root = "data";
        $data = array();
        $msg = "";
        // ============== //
        $addField = null;
        $addValue = null;
        unset($data);
        unset($arrValue);
        // ============== //

        $data["sp_tor_id"] = $_REQUEST["sp_tor_id"];
        $data["sp_tor_contract_id"] = $_REQUEST["sp_tor_contract_id"];
        // $data["c_code"] = $_REQUEST["c_code"];
        // $data["c_doc_ref"] = $_REQUEST["c_doc_ref"];
        $data["c_name"] = $_REQUEST["c_name"];

        $data["d_due_date"] = !empty($_REQUEST["d_due_date"]) ? $date->bc_to_ad($_REQUEST["d_due_date"]) : null;
        $data["f_total_amt"] = str_replace(",", "", $_REQUEST["f_total_amt"]);
        $data["i_is_po"] = 1;

        $data["c_discription"] = $_REQUEST["c_discription"];
        //$data["i_is_status"]				    = $_REQUEST["c_name"];

        $data["dc_creditor_id"] = $db->GetDataBySQL('SELECT dc_creditor_id FROM sp_tor_contract WHERE  sp_tor_contract_id = ?', array($_REQUEST["sp_tor_contract_id"]));
        $data["dc_user_update_id"] = $_SESSION["user_id"];
        $data["dc_user_update_cost_id"] = $_SESSION["dc_cost_id"];
        $data["d_update"] = date("Y-m-d H:i:s");

        if ($_REQUEST['sp_po_id'] == null) {  // ****** ADD ******
            $data["dc_cost_id"] = $db->GetDataBySQL('SELECT dc_cost_id FROM sp_tor WHERE tor_id = ?', array($_REQUEST["sp_tor_id"]));
            $data["sp_emp_id"] = $_SESSION["sp_emp_id"];
            $data["dc_user_create_id"] = $_SESSION["user_id"];
            $data["dc_user_create_cost_id"] = $_SESSION["dc_cost_id"];
            $data["d_create"] = date("Y-m-d H:i:s");

            foreach ($data as $fld => $value) {
                $arrValue[] = ($value != "") ? $value : null;
                $addField .= ", {$fld}";
                $addValue .= ", ?";
            }

            $sql = "
                SET NOCOUNT ON
                INSERT INTO sp_po_hdr (" . substr($addField, 1) . ") VALUES (" . substr($addValue, 1) . ");";
            $stmt = $db->QueryParam($sql, $arrValue);
        } else if ($_REQUEST['sp_po_id'] > 0) { // ****** EDIT ******
            foreach ($data as $fldA => $value) {
                $arrValue[] = ($value != "") ? $value : null;
                $addField .= ", {$fldA} = ?";
            }
            $arrValue[] = $_REQUEST["sp_po_id"];
            $sql = "UPDATE sp_po_hdr SET " . substr($addField, 1) . " WHERE sp_po_id = ?";

            $stmt = $db->QueryParam($sql, $arrValue);
        }

        $addField = null;
        $addValue = null;
        unset($data);
        unset($arrValue);

        break;
    case "UP_SP_MN_CONTRACT_HDR":
        $root = "data";
        $data = array();
        $msg = "";
        // ============== //
        $addField = null;
        $addValue = null;
        unset($data);
        unset($arrValue);
        // ============== //
        //        if ($_REQUEST["i_is_po"] == 1) {
        //            $data["sp_po_id"] = $_REQUEST["sp_contract_po_id"];
        //            $data["i_type_fine"] = $db->GetDataBySQL(
        //                    'SELECT i_type_fine
        //                    FROM sp_po_hdr a
        //                    INNER JOIN sp_tor_contract b on a.sp_tor_contract_id = b.sp_tor_contract_id
        //                    WHERE  a.sp_po_id = ?
        //                    ',
        //                    array($data["sp_po_id"])
        //            );
        //        } else {  }
        $selectRow = null;
        $data["sp_contract_id"] = $_REQUEST["sp_contract_po_id"];
        $rs = $db->GetDataBySQL('SELECT c.i_type_fine, c.sp_tor_id, COALESCE(NULLIF(c.sp_emp_id,0),NULLIF(t.sp_emp_id,0)) AS sp_emp_id FROM dbo.sp_tor_contract c INNER JOIN dbo.sp_tor t ON t.tor_id=c.sp_tor_id WHERE c.sp_tor_contract_id = ?', array($_REQUEST["sp_contract_po_id"]));
        if (!is_array($rs) || empty($rs['sp_emp_id'])) {
            $db->RollBackTran();
            echo json_encode(array('success' => false, 'reval' => 1,
                'msg' => '??????????????????????????????????????????'), JSON_UNESCAPED_UNICODE);
            exit;
        }
        //        $data["sp_tor_id"] = $rc['sp_tor_id'];
        $data["i_type_fine"] = $rs['i_type_fine'];
        $data["c_name"] = $_REQUEST["c_name_in"];
        $data["f_total_amt"] = str_replace(',', '', $_REQUEST["f_total_amt"]);
        $data['d_doc_date'] = !empty($_REQUEST['d_doc_date']) ? $date->bc_to_ad($_REQUEST['d_doc_date']) : null;
        $data['d_start_date'] = !empty($_REQUEST['d_start_date']) ? $date->bc_to_ad($_REQUEST['d_start_date']) : null;
        $data['d_end_date'] = !empty($_REQUEST['d_end_date']) ? $date->bc_to_ad($_REQUEST['d_end_date']) : null;
        $data["dc_user_update_id"] = $_SESSION["user_id"];
        $data["dc_user_update_cost_id"] = $_SESSION["dc_cost_id"];
        $data["d_update"] = date("Y-m-d H:i:s");

        // กันสร้างซ้ำ: ถ้ามีแถวค้าง (ยังไม่ตรวจรับ) ของสัญญาเดียวกันอยู่แล้ว ใช้แถวเดิมแทนการ INSERT ใหม่
        if (empty($_REQUEST['sp_mn_contract_hdr_id'])) {
            $dupKeyCol = !empty($data["sp_contract_id"]) ? "sp_contract_id" : "sp_po_id";
            $dupVal = $data[$dupKeyCol] ?? null;
            if (!empty($dupVal)) {
                $dupId = $db->GetDataBySQL("SELECT TOP 1 sp_mn_contract_hdr_id FROM sp_mn_contract_hdr WHERE {$dupKeyCol} = ? AND i_status_checking IS NULL ORDER BY sp_mn_contract_hdr_id", array($dupVal));
                if (intval($dupId) > 0) {
                    $_REQUEST['sp_mn_contract_hdr_id'] = intval($dupId);
                }
            }
        }
        if (@$_REQUEST['sp_mn_contract_hdr_id'] > 0) { // ****** EDIT ******
            foreach ($data as $fldA => $value) {
                $arrValue[] = ($value != "") ? $value : null;
                $addField .= ",
                {$fldA} = ?";
            }
            $arrValue[] = $_REQUEST["sp_mn_contract_hdr_id"];
            $sql = "UPDATE sp_mn_contract_hdr SET " . substr($addField, 1) . " WHERE sp_mn_contract_hdr_id = ?";
            $re_id = sqlIdSafe($_REQUEST["sp_mn_contract_hdr_id"]);
            $stmt = $db->QueryParam($sql, $arrValue);
        } else {

            $data["sp_emp_id"] = $rs["sp_emp_id"];
            $data["dc_user_create_id"] = $_SESSION["user_id"];
            $data["dc_user_create_cost_id"] = $_SESSION["dc_cost_id"];
            $data["d_create"] = date("Y-m-d H:i:s");

            foreach ($data as $fld => $value) {
                $arrValue[] = ($value != "") ? $value : null;
                $addField .= ", {$fld}";
                $addValue .= ", ?";
            }

            $sql = "
                SET NOCOUNT ON
                INSERT INTO sp_mn_contract_hdr (" . substr($addField, 1) . ") VALUES (" . substr($addValue, 1) . ");
                SELECT CAST(SCOPE_IDENTITY() AS int) as id;";
            $stmt = $db->QueryParam($sql, $arrValue);
            if (@$_REQUEST["show_sql"]) {
                /*                 * ****echo sql***** */
                $sql = (@$sqlMain) ? $sqlMain : $sql;
                $arr = (@$arrParam) ? $arrParam : ((@$arrValue) ? $arrValue : array());

                $sql = str_replace('?', '#-#', $sql);
                foreach ($arr as $fld => $value) {
                    $sql = preg_replace('/#-#/', "'" . $value . "'", $sql, 1);
                }
                echo $sql;
                exit;
                /*                 * ***************** */
            }
            $ss_id = $db->Fetch($stmt);
            $re_id = $ss_id["id"];
        }


        $addField = null;
        $addValue = null;
        unset($data);
        unset($arrValue);
        $db->CommitTran();
        $re = array(
            "reval" => 0,
            "success" => "Success",
            "msg" => "บันทึกเรียบร้อยแล้ว",
            "id" => $re_id,
            "sp_tor_id" => $rs["sp_tor_id"],
            "sp_contract_po_id" => $_REQUEST["sp_contract_po_id"],
            "i_is_po" => 0
        );
        echo json_encode($re);
        exit;
        break;
    case "UP_SP_MN_CONTRACT_HDR_AUTO":
        //
        //        print_r($_REQUEST);
        //        exit();
        // check exist ******************

        $rs1 = $db->GetDataBySQL('SELECT TOP 1 sp_contract_id FROM dbo.sp_mn_contract_hdr WHERE sp_contract_id = ?', array($_REQUEST["sp_contract_po_id"]));
        if ($rs1) {
            $re = array(
                "reval" => 1,
                "success" => "Success",
                "msg" => "มีข้อมูลในระบบแล้ว",
                "id" => $rs1["sp_contract_id"],
                "sp_contract_po_id" => $_REQUEST["sp_contract_po_id"],
                "i_is_po" => 0
            );
            echo json_encode($re);
            exit;
        }
        $root = "data";
        $data = array();
        $msg = "";
        // ============== //
        $addField = null;
        $addValue = null;
        unset($data);
        unset($arrValue);

        $selectRow = null;
        $data["sp_contract_id"] = $_REQUEST["sp_contract_po_id"];
        $rs = $db->GetDataBySQL('SELECT c.i_type_fine, c.sp_tor_id, COALESCE(NULLIF(c.sp_emp_id,0),NULLIF(t.sp_emp_id,0)) AS sp_emp_id FROM dbo.sp_tor_contract c INNER JOIN dbo.sp_tor t ON t.tor_id=c.sp_tor_id WHERE c.sp_tor_contract_id = ?', array($_REQUEST["sp_contract_po_id"]));
        if (!is_array($rs) || empty($rs['sp_emp_id'])) {
            $db->RollBackTran();
            echo json_encode(array('success' => false, 'reval' => 1,
                'msg' => '??????????????????????????????????????????'), JSON_UNESCAPED_UNICODE);
            exit;
        }
        //        $data["sp_tor_id"] = $rc['sp_tor_id'];
        $data["i_type_fine"] = $rs['i_type_fine'];
        $data["c_name"] = $_REQUEST["c_name_in"];
        $data["f_total_amt"] = str_replace(',', '', $_REQUEST["f_total_amt"]);
        $data['d_doc_date'] = !empty($_REQUEST['d_doc_date']) ? $date->bc_to_ad($_REQUEST['d_doc_date']) : null;
        $data['d_start_date'] = !empty($_REQUEST['d_start_date']) ? $date->bc_to_ad($_REQUEST['d_start_date']) : null;
        $data['d_end_date'] = !empty($_REQUEST['d_end_date']) ? $date->bc_to_ad($_REQUEST['d_end_date']) : null;
        $data["dc_user_update_id"] = $_SESSION["user_id"];
        $data["dc_user_update_cost_id"] = $_SESSION["dc_cost_id"];
        $data["d_update"] = date("Y-m-d H:i:s");

        // กันสร้างซ้ำ: ถ้ามีแถวค้าง (ยังไม่ตรวจรับ) ของสัญญาเดียวกันอยู่แล้ว ใช้แถวเดิมแทนการ INSERT ใหม่
        if (empty($_REQUEST['sp_mn_contract_hdr_id'])) {
            $dupKeyCol = !empty($data["sp_contract_id"]) ? "sp_contract_id" : "sp_po_id";
            $dupVal = $data[$dupKeyCol] ?? null;
            if (!empty($dupVal)) {
                $dupId = $db->GetDataBySQL("SELECT TOP 1 sp_mn_contract_hdr_id FROM sp_mn_contract_hdr WHERE {$dupKeyCol} = ? AND i_status_checking IS NULL ORDER BY sp_mn_contract_hdr_id", array($dupVal));
                if (intval($dupId) > 0) {
                    $_REQUEST['sp_mn_contract_hdr_id'] = intval($dupId);
                }
            }
        }
        if (@$_REQUEST['sp_mn_contract_hdr_id'] > 0) { // ****** EDIT ******
            foreach ($data as $fldA => $value) {
                $arrValue[] = ($value != "") ? $value : null;
                $addField .= ",
                {$fldA} = ?";
            }
            $arrValue[] = $_REQUEST["sp_mn_contract_hdr_id"];
            $sql = "UPDATE sp_mn_contract_hdr SET " . substr($addField, 1) . " WHERE sp_mn_contract_hdr_id = ?";
            $re_id = sqlIdSafe($_REQUEST["sp_mn_contract_hdr_id"]);
            $stmt = $db->QueryParam($sql, $arrValue);
        } else {

            $data["sp_emp_id"] = $rs["sp_emp_id"];
            $data["dc_user_create_id"] = $_SESSION["user_id"];
            $data["dc_user_create_cost_id"] = $_SESSION["dc_cost_id"];
            $data["d_create"] = date("Y-m-d H:i:s");

            foreach ($data as $fld => $value) {
                $arrValue[] = ($value != "") ? $value : null;
                $addField .= ", {$fld}";
                $addValue .= ", ?";
            }

            $sql = "
                SET NOCOUNT ON
                INSERT INTO sp_mn_contract_hdr (" . substr($addField, 1) . ") VALUES (" . substr($addValue, 1) . ");
                SELECT CAST(SCOPE_IDENTITY() AS int) as id;";
            $stmt = $db->QueryParam($sql, $arrValue);
            $ss_id = $db->Fetch($stmt);
            $re_id = $ss_id["id"];
        }


        $addField = null;
        $addValue = null;
        unset($data);
        unset($arrValue);
        $db->CommitTran();
        $re = array(
            "reval" => 0,
            "success" => "Success",
            "msg" => "บันทึกเรียบร้อยแล้ว",
            "id" => $re_id,
            "sp_tor_id" => $rs["sp_tor_id"],
            "sp_contract_po_id" => $_REQUEST["sp_contract_po_id"],
            "i_is_po" => 0
        );
        echo json_encode($re);
        exit;
        break;
    case "GET_CONTRACTANDPO":
        $arrParam = array();
        $arrParam[] = $_REQUEST['sp_contract_hdr_id'] ?? null;
        $sqlMain = "SELECT b.sp_tor_id AS sp_tor_id
            , b.sp_tor_contract_id
            , b.sp_tor_contract_id as sp_po_id

                                      ,isnull((SELECT TOP 1 i_type_contract FROM sp_tor WHERE tor_id  = b.sp_tor_id),0) as i_type_contract
                                      , b.dc_creditor_id AS dc_creditor_id
                                      , b.f_total_amt AS f_total_amt
                                      , b.f_type_amt AS f_type_amt
                                      , b.c_doc_ref AS c_doc_ref
                                      , CONVERT(VARCHAR,b.d_due_date , 120) AS d_due_date
                                      , CONVERT(VARCHAR, b.d_doc_date , 120) AS d_doc_date
                                      , b.c_name AS c_name
                                      , b.c_code  AS c_code
                                      , (select c_name from sp_emp where sp_emp_id = b.sp_emp_id ) as sp_emp_name
                                      , (select c_name from sp_department where dc_department_id   =   (select dc_department_id from sp_emp where sp_emp_id = b.sp_emp_id ) )   as dc_department
                                      , a.i_enabled
                            from sp_tor_contract b
                             INNER JOIN sp_tor a ON a.tor_id = b.sp_tor_id
                             where b.sp_tor_contract_id=?";

        //              echo $sqlMain;
        //          print_r($arrParam);
        //          exit();
        $stmt = $db->QueryParam($sqlMain, $arrParam);
        $i = $start + 1;
        $arrCon = array(0 => "ยังไม่ระบุ", 1 => "สัญญา", 2 => "ใบสั่ง", 3 => "จะซื้อจะขาย");
        while ($row = $db->Fetch($stmt)) {
            $temp = array(
                "no" => $i++,
                "id" => $row["id"],
                "sp_contract_po_id" => $row["id"],
                "i_is_po" => $row["i_is_po"],
                "po_expense_id" => $row["po_expense_id"],
                "po_expense_name" => $row["po_expense_name"],
                //"i_type_po" => $row["i_is_po"] == 1 ? '(PO) สัญญาย่อย' : "สัญญาปกติ",
                "i_type_po" => $arrCon[$row['i_type_contract']], //$row["i_type_contract"],
                "sp_tor_contract_id" => $row["sp_tor_contract_id"],
                "sp_po_id" => $row["sp_po_id"],
                "dc_creditor_id" => $row["dc_creditor_id"],
                "f_type_amt" => number_format($row["f_type_amt"], 2),
                "f_total_amt" => number_format($row["f_total_amt"], 2),
                "c_name" => $row["c_name"],
                "c_code" => $row["c_code"],
                "c_doc_ref" => $row["c_doc_ref"],
                "d_doc_date" => $date->extDateBuddha(date("Y-m-d")),
                "d_due_date" => $date->extDateBuddha($row["d_due_date"]),
                "dc_creditor_name" => $row["dc_creditor_name"],
                "dc_cost_name" => $row["dc_cost_name"],
                "sp_emp_name" => $row["sp_emp_name"],
                "dc_department" => $row["dc_department"],
            );
            ${$root}[] = $temp;
        }
        echo json_encode(array("debug" => true, "totalCount" => 1, "data" => ${$root}));
        exit;
        break;
    case "LIST_CONTRACTANDPO":
        $mode = @$_REQUEST["type"] ?? null;
        $filter = @$_REQUEST["filter"] ?? null;
        $value = @$_REQUEST["value"] ?? null;
        $i_read = @$_REQUEST["i_read"] ?? null;
        ###################
        $root = "data";
        $data = array();
        ###################
        $limit = @$_REQUEST["limit"] ?? null;
        $dir = @$_REQUEST["dir"] ?? null;
        $sort = @$_REQUEST["sort"] ?? null;
        $start = @$_REQUEST["start"] ?? null;

        function get($a) {
            return $a ?? 0;
        }

        if (!get($start)) {
            $start = 0;
        }
        if (!get($limit)) {
            $limit = 20;
        } else {
            $limit = ($limit + $start);
        }
        if (!get($dir)) {
            $dir = "DESC";
        }
        if (!get($sort)) {
            $sort = " s.c_code";
        }
        $i_level = $_SESSION['i_level'];
        $dc_department = $_SESSION['dc_department_id'];
        $sp_emp_id = $_SESSION['sp_emp_id'];
        // print_r($_SESSION);
        $where = ' ';
        if ($i_level == 1) {
            $where = ' ';
        } else if ($i_level == 2) {
            $where = ' and bbb.dc_department_id = ' . $dc_department;
        } else if ($i_level == 3) {
            $where = ' and bbb.sp_emp_id = ' . $sp_emp_id;
        }
        $ses = ($_SESSION['user_id'] == 1) ? "" : " and bbb.dc_department_id = " . $_SESSION['dc_department_id'];

        $keyin = "";
        $arrParam = array();
        $arrCountParam = array();
        $sqlTempTable = " SELECT a.*
                            , ROW_NUMBER() OVER (ORDER BY id DESC) AS row
                        FROM (
                            SELECT
                                sp_tor_contract_id AS id
                                , c_doc_ref
                                , aa.c_code
                                , aa.c_name
								, (select c_name from nmu.dbo.bg_expense where bg_expense_id = bb.po_expense_id  ) po_expense_name
                                , bb.po_expense_id
                                , sp_tor_contract_id
                                , null AS sp_po_id
                                , i_is_po
                                , aa.d_due_date
                                , aa.d_doc_date
                                , dc_creditor_id
                                , aa.i_enabled
                            FROM sp_tor_contract  aa
                            inner join  sp_tor bb on aa.sp_tor_id = bb.tor_id
                            INNER JOIN dbo.sp_emp bbb on bbb.sp_emp_id = bb.sp_emp_id {$ses}
                            WHERE i_contract_status = 2   and aa.i_enabled = 1 {$where}
                           ) a
                        INNER JOIN NMU.dbo.dc_creditor b ON a.dc_creditor_id = b.dc_creditor_id
                        LEFT JOIN sp_mn_contract_hdr c ON c.sp_contract_id = a.sp_tor_contract_id

                        WHERE sp_mn_contract_hdr_id IS NULL      ";
        if ($mode == "SEARCH") {
            if ($filter && $filter !== "") {
                if ($filter === "c_code")
                    $sqlTempTable .= " and a.c_code like ?";
                if ($filter === "c_name")
                    $sqlTempTable .= " and a.c_name like ?";
                if ($filter === "dc_creditor_name")
                    $sqlTempTable .= " and b.c_name like ?";

                $arrParam[] = "%{$value}%";
                $arrCountParam[] = "%{$value}%";
            }
        }

        $arrParam[] = $start;
        $arrParam[] = $limit;
        $sqlMain = " SELECT
          a.*
          , (SELECT TOP 1 c_name FROM NMU.dbo.dc_creditor aa WHERE a.dc_creditor_id = aa.dc_creditor_id) AS dc_creditor_name
          , (SELECT TOP 1 c_name FROM dc_cost aa WHERE aa.dc_cost_id = b.dc_cost_id)  AS dc_cost_name
          FROM (
          SELECT row ,a.id
                    ,a.i_is_po
                    ,a.sp_tor_contract_id
                    ,a.sp_po_id
                    ,a.po_expense_id
                    ,a.po_expense_name
                    ,b.sp_tor_id AS sp_tor_id
                    ,isnull((SELECT TOP 1 i_type_contract FROM sp_tor WHERE tor_id  = b.sp_tor_id),0) as i_type_contract
                    , b.dc_creditor_id AS dc_creditor_id
                    , b.f_total_amt AS f_total_amt
                    , b.c_doc_ref AS c_doc_ref
                    , CONVERT(VARCHAR,b.d_due_date , 120) AS d_due_date
                    , CONVERT(VARCHAR, b.d_doc_date , 120) AS d_doc_date
                    , b.c_name AS c_name
                    , b.c_code  AS c_code
                    , (select c_name from sp_emp where sp_emp_id = b.sp_emp_id ) as sp_emp_name
                    , (select c_name from sp_department where dc_department_id   =   (select dc_department_id from sp_emp where sp_emp_id = b.sp_emp_id ) )   as dc_department
                    , a.i_enabled
          FROM ({$sqlTempTable}) a
          LEFT JOIN sp_tor_contract b ON a.sp_tor_contract_id = b.sp_tor_contract_id
          LEFT JOIN sp_po_hdr c ON a.sp_po_id = c.sp_po_id
          ) a
          INNER JOIN sp_tor b ON b.tor_id = a.sp_tor_id
          WHERE a.row > ? AND a.row <= ?  and a.i_enabled = 1   ";

        //              echo $sqlMain;
        //          print_r($sqlMain);
        //          exit();
        $stmt = $db->QueryParam($sqlMain, $arrParam);
        $i = $start + 1;
        $arrCon = array(0 => "ยังไม่ระบุ", 1 => "สัญญา", 2 => "ใบสั่ง", 3 => "จะซื้อจะขาย");
        while ($row = $db->Fetch($stmt)) {
            $temp = array(
                "no" => $i++,
                "id" => $row["id"],
                "sp_contract_po_id" => $row["id"],
                "i_is_po" => $row["i_is_po"],
                "po_expense_id" => $row["po_expense_id"],
                "po_expense_name" => $row["po_expense_name"],
                //"i_type_po" => $row["i_is_po"] == 1 ? '(PO) สัญญาย่อย' : "สัญญาปกติ",
                "i_type_po" => $arrCon[$row['i_type_contract']], //$row["i_type_contract"],
                "sp_tor_contract_id" => $row["sp_tor_contract_id"],
                "sp_po_id" => $row["sp_po_id"],
                "dc_creditor_id" => $row["dc_creditor_id"],
                "f_total_amt" => number_format($row["f_total_amt"], 2),
                "c_name" => $row["c_name"],
                "c_code" => $row["c_code"],
                "c_doc_ref" => $row["c_doc_ref"],
                "d_doc_date" => $date->extDateBuddha(date("Y-m-d")),
                "d_due_date" => $date->extDateBuddha($row["d_due_date"]),
                "dc_creditor_name" => $row["dc_creditor_name"],
                "dc_cost_name" => $row["dc_cost_name"],
                "sp_emp_name" => $row["sp_emp_name"],
                "dc_department" => $row["dc_department"],
            );
            ${$root}[] = $temp;
        }
        $sqlCount = "select count(*) as totalCount from ({$sqlTempTable}) a";
        // echo ($sqlCount);
        $totalCount = $db->GetDataBySQL($sqlCount, $arrCountParam);
        echo json_encode(array("debug" => true, "totalCount" => $totalCount, $root => ${$root}));
        exit;
        break;
    case "LIST_PERIOD_IN_SPMNCONTRACT":
        ###########################################
        $root = "data";
        $data = array();
        $con = '';
        $i_is_po ?? $_REQUEST['i_is_po'] ?? 0;
        if ($i_is_po == 0) {
            $con = " AND a.sp_tor_contract_id= " . sqlInt($_REQUEST['sp_contract_po_id']);
        } else {
            $con = "AND a.sp_po_id= " . sqlInt($_REQUEST['sp_contract_po_id']);
        }
        $sqlMain = "SELECT a.*
                        ,b.sp_mn_contract_dtl_id
                        ,isnull(b.c_arrive_code,'') as c_arrive_code
                        ,b.i_status_checking
                        ,CASE
                            WHEN b.sp_mn_contract_dtl_id IS NULL THEN 1
                            WHEN b.i_status_checking = 1 THEN 3
                            WHEN b.i_status_checking IS NULL THEN 2
                            WHEN b.i_status_checking = 2 THEN 1
                        END AS sort
                        ,CASE
                            WHEN b.sp_mn_contract_dtl_id IS NULL THEN '*(รอส่งมอบ)'
                            WHEN b.i_status_checking = 1 THEN '(ตรวจรับสำเร็จ)'
                            WHEN b.i_status_checking IS NULL THEN '(รอตรวจรับ)'
                            WHEN b.i_status_checking = 2 THEN '*(ตรวจรับไม่สำเร็จ)'
                        END AS i_status_checking_name
                        ,CONVERT(VARCHAR,b.d_arrive_date, 120) AS d_arrive_date
                    FROM (
                        SELECT a.sp_tor_hdr_period_id
                            , a.sp_tor_contract_id
                            , b.sp_tor_id
                            ,CASE
                                WHEN ISNULL(a.sp_po_id,0) = 0 THEN b.c_doc_ref
                                ELSE c.c_doc_ref
                            END AS c_doc_ref_contract
                            ,CASE
                                WHEN ISNULL(a.sp_po_id,0) = 0 THEN b.dc_creditor_id
                                ELSE c.dc_creditor_id
                            END AS dc_creditor_id
                            ,CASE
                                WHEN ISNULL(a.sp_po_id,0) = 0 THEN (SELECT c_name FROM NMU.dbo.dc_creditor WHERE dc_creditor_id = b.dc_creditor_id )
                                ELSE (SELECT c_name FROM NMU.dbo.dc_creditor WHERE dc_creditor_id = c.dc_creditor_id )
                            END AS dc_creditor_name
                            , a.sp_po_id
                            , CONVERT(VARCHAR,a.d_doc_date, 120) AS d_doc_date
                            , a.i_day
                            , a.i_alert
                            , a.i_is_status
                            , a.i_period
                            , a.f_total_amtc
                            , a.i_is_last
                            , a.c_discription
                            -- , (SELECT SUM(f_net_total_price) FROM dbo.sp_tor_dtl_period WHERE sp_tor_hdr_period_id=a.sp_tor_hdr_period_id) AS f_total_amt
                            , CONVERT(VARCHAR, d_period_date, 120) AS d_period_date
                            -- , a.c_name
                        FROM dbo.sp_tor_hdr_period a
                        LEFT JOIN sp_tor_contract b ON b.sp_tor_contract_id = a.sp_tor_contract_id
                        LEFT JOIN sp_po_hdr c ON a.sp_po_id = c.sp_po_id
                        WHERE 1=1  {$con}
                    )a
                    LEFT JOIN sp_mn_contract_dtl b ON a.sp_tor_hdr_period_id  = b.sp_tor_hdr_period_id
                    AND b.sp_mn_contract_dtl_id =
                            CASE
                                WHEN (SELECT COUNT(sp_mn_contract_dtl_id) FROM sp_mn_contract_dtl aa WHERE a.sp_tor_hdr_period_id = aa.sp_tor_hdr_period_id AND aa.i_status_checking = 1) > 0
                                    THEN (SELECT TOP 1 sp_mn_contract_dtl_id FROM sp_mn_contract_dtl aa WHERE a.sp_tor_hdr_period_id = aa.sp_tor_hdr_period_id AND aa.i_status_checking = 1)
                                WHEN (SELECT COUNT(sp_mn_contract_dtl_id) FROM sp_mn_contract_dtl aa WHERE a.sp_tor_hdr_period_id = aa.sp_tor_hdr_period_id AND aa.i_status_checking IS NULL) > 0
                                    THEN (SELECT TOP 1 sp_mn_contract_dtl_id FROM sp_mn_contract_dtl aa WHERE a.sp_tor_hdr_period_id = aa.sp_tor_hdr_period_id AND aa.i_status_checking IS NULL)
                                WHEN (SELECT COUNT(sp_mn_contract_dtl_id) FROM sp_mn_contract_dtl aa WHERE a.sp_tor_hdr_period_id = aa.sp_tor_hdr_period_id AND aa.i_status_checking = 2) > 0
                                    THEN (SELECT TOP 1 sp_mn_contract_dtl_id FROM sp_mn_contract_dtl aa WHERE a.sp_tor_hdr_period_id = aa.sp_tor_hdr_period_id AND aa.i_status_checking = 2 ORDER BY d_arrive_date desc)
                            END
                    ORDER BY sort";
        $stmt = $db->QueryParam($sqlMain, array($_REQUEST['sp_contract_po_id']));
        $i = @$start + 1;
        while ($row = $db->Fetch($stmt)) {
            $temp = array(
                "no" => $i++,
                "id" => intval($row["sp_tor_hdr_period_id"]),
                "sp_tor_id" => intval($row["sp_tor_id"]),
                "i_status_checking" => $row["i_status_checking"],
                "i_status_checking_name" => $row["i_status_checking_name"],
                "sp_mn_contract_dtl_id" => $row["sp_mn_contract_dtl_id"],
                "CheckColumn" => ($row["sort"] == 1) ? false : true,
                "c_arrive_code" => $row["c_arrive_code"],
                "d_arrive_date" => $row["d_arrive_date"] == '' ? '' : $date->extDateBuddha($row["d_arrive_date"]),
                "dc_creditor_name" => $row["dc_creditor_name"],
                "sp_tor_contract_id" => intval($row["sp_tor_contract_id"]),
                "c_doc_ref_contract" => $row["c_doc_ref_contract"],
                "sp_po_id" => intval($row["sp_po_id"]),
                "i_period" => intval($row["i_period"]),
                "f_total_amt" => number_format($row["f_total_amt"], 2),
                "i_is_status" => $row["i_is_status"],
                // "d_period_date"				=> ((empty($row["d_period_date"])) ? "" : $date->extDateBuddha($row["d_period_date"])), //d_tor_date  ,
                "d_period_date" => $date->extDateBuddha($row["d_period_date"]),
                "d_doc_date" => $date->extDateBuddha($row["d_doc_date"]),
                "i_day" => $row["i_day"],
                "i_alert" => $row["i_alert"],
                "i_is_last" => $row["i_is_last"],
                "c_discription" => $row["c_discription"]
            );
            ${$root}[] = $temp;
        }

        echo json_encode(array("debug" => true, "totalCount" => $i, $root => ${$root}));
        exit();

        break;
    case "LIST_SP_MN_CONTRACT_HDR":
        $mode = @$_REQUEST["mode"];
        $filter = @$_REQUEST["filter"];
        $value = @$_REQUEST["value"];
        $i_read = @$_REQUEST["i_read"];
        ###################
        $root = "data";
        $data = array();
        ###################
        $limit = @$_REQUEST["limit"];
        $dir = @$_REQUEST["dir"];
        $sort = @$_REQUEST["sort"];
        $start = @$_REQUEST["start"];

        function get($a) {
            return $a ?? 0;
        }

        if (!get($start)) {
            $start = 0;
        }
        if (!get($limit)) {
            $limit = 20;
        } else {
            $limit = ($limit + $start);
        }
        if (!get($dir)) {
            $dir = "DESC";
        }
        if (!get($sort)) {
            $sort = " s.c_code";
        }

        #################################
        $arrParam = array();
        $arrCountParam = array();
        $con = null;
        $conDtl = null;
        $act = $_REQUEST['act'] ?? null;
        $view = $_REQUEST['view'] ?? null;
        // เจ้าของเรื่อง (ผู้รับผิดชอบ PR / สัญญา / งวด) ต้องเห็นรายการของตัวเองเสมอ
        // แม้สายงานของ PR จะไม่ตรงกับสายงานปัจจุบันของผู้ใช้ (เช่น ย้ายสายงานหลังทำ PR)
        $sesEmpId = intval($_SESSION['sp_emp_id'] ?? 0);
        $sesOwn = ($sesEmpId > 0) ? "(bb.sp_emp_id = {$sesEmpId} or aa.sp_emp_id = {$sesEmpId}"
                . " or exists (select 1 from dbo.sp_tor_hdr_period pp where pp.sp_tor_contract_id = aa.sp_contract_id and pp.sp_emp_id = {$sesEmpId} and pp.i_enabled = 1))" : "1 = 0";
        $sesDepartment = " and (bb.dc_department_id = " . intval($_SESSION['dc_department_id'] ?? 0) . " or {$sesOwn})";
        if ($act == 'SEARCH' && $view == 1) {
            $ses = ($_SESSION['user_id'] == 1) ? "" : " and {$sesOwn}";
            $wh = ($_REQUEST['c_code'] != "") ? " and aaa.c_code LIKE '%" . sqlStr($_REQUEST['c_code']) . "%'" : "";
        } else if ($act == 'SEARCH' && $view == 0) {
            $ses = ($_SESSION['user_id'] == 1) ? "" : $sesDepartment;
            $wh = ($_REQUEST['c_code'] != "") ? " and aaa.c_code LIKE '%" . sqlStr($_REQUEST['c_code']) . "%'" : "";
        } else {
            $ses = ($_SESSION['user_id'] == 1) ? "" : $sesDepartment;
            $wh = "";
        }
        // }
        // $wh = "";
        // $wh .= "";

        $sqlTempTable = "SELECT aa.sp_mn_contract_hdr_id
                            , aa.sp_contract_id
                            , aa.sp_po_id
                            , aa.sp_emp_id
                            , aaa.c_code
                            , bb.dc_department_id
                            , aa.d_arrive_date AS contract_hdr_date
                            , ROW_NUMBER() OVER (ORDER BY aa.d_create DESC) AS row
                        FROM dbo.sp_mn_contract_hdr aa
                        inner join dbo.sp_tor_contract aaa on aaa.sp_tor_contract_id = aa.sp_contract_id
                        inner join dbo.sp_tor bb on aaa.sp_tor_id = bb.tor_id
                        where aa.i_status_checking is null
                        --and aa.i_enabled = 1
                        {$ses} {$wh} "; //
        //        echo  $sqlTempTable; exit;
        $arrParam[] = $start;
        $arrParam[] = $limit;
        $sqlMain = "SELECT a.*,b.sp_tor_id
                        ,CASE
                            WHEN ISNULL(s.sp_po_id,0) = 0 THEN a.sp_contract_id
                            WHEN ISNULL(s.sp_contract_id,0) = 0 THEN a.sp_po_id
                        END AS sp_contract_po_id
                        ,s.c_name
                        ,(select c_name from nmu_eis.dbo.bg_expense where bg_expense_id = c.po_expense_id  ) po_expense_name
                        , c.po_expense_id
                        ,s.i_type_fine
                        ,c.i_type_bg
                        ,s.c_arrive_code
                        ,s.c_checking_code
                     , ISNULL((
                            SELECT SUM(f_total_amt)
                            FROM sp_tor_hdr_period
                            WHERE sp_tor_hdr_period.sp_tor_contract_id = b.sp_tor_contract_id
                              AND sp_tor_hdr_period.i_enabled = 1
                        ), 0) AS f_total_amt
                        ,CONVERT(VARCHAR, s.d_arrive_date, 120) AS d_arrive_date
                        ,CONVERT(VARCHAR, s.d_doc_date, 120) AS d_doc_date
                        ,CONVERT(VARCHAR, s.d_start_date, 120) AS d_start_date_mn
                        ,CONVERT(VARCHAR, b.d_doc_date, 120) AS d_start_date
                        ,CONVERT(VARCHAR, s.d_end_date, 120) AS d_end_date
                        , b.c_code AS c_code
                        , b.c_name  AS sp_contract_po_name
                        ,(SELECT inv_name FROM NMU.dbo.dc_creditor WHERE dc_creditor_id = b.dc_creditor_id ) AS dc_creditor_name
                        ,CASE
                            WHEN ISNULL(s.sp_po_id,0) = 0 THEN 0
                            WHEN ISNULL(s.sp_contract_id,0) = 0 THEN 1
                        END AS i_is_po

                        ,CASE
                            WHEN ISNULL(s.sp_po_id,0) = 0 THEN (SELECT TOP 1 c_name FROM dbo.dc_cost WHERE dc_cost_id = (SELECT dc_cost_id FROM sp_tor_contract WHERE sp_tor_contract_id = s.sp_contract_id))
                            WHEN ISNULL(s.sp_contract_id,0) = 0 THEN (SELECT TOP 1 c_name FROM dbo.dc_cost WHERE dc_cost_id = (SELECT dc_cost_id FROM sp_po_hdr WHERE sp_po_id = s.sp_po_id))
                        END AS dc_cost_name
                        , (SELECT TOP 1 c_full_name FROM dbo.dc_user WHERE dc_user_id=s.dc_user_create_id) AS c_create_name
                        , (SELECT TOP 1 c_name FROM dbo.dc_cost WHERE dc_cost_id=s.dc_user_create_cost_id) AS c_cost_creat_name
                        , CONVERT(VARCHAR, s.d_create, 120) AS d_create
                        , (SELECT TOP 1 c_full_name FROM dbo.dc_user WHERE dc_user_id=s.dc_user_update_id) AS c_update_name
                        , (SELECT TOP 1 c_name FROM dbo.dc_cost WHERE dc_cost_id=s.dc_user_update_cost_id) AS c_cost_update_name
                        , CONVERT(VARCHAR, s.d_update, 120) AS d_update
                        , (SELECT TOP 1 i_purchase FROM dbo.sp_tor WHERE tor_id=b.sp_tor_id) AS i_purchase
                        , (SELECT TOP 1 i_type_contract FROM dbo.sp_tor WHERE tor_id=b.sp_tor_id) AS i_type_contract
                    FROM ({$sqlTempTable}) a
                    INNER JOIN sp_mn_contract_hdr s ON a.sp_mn_contract_hdr_id = s.sp_mn_contract_hdr_id
                    INNER JOIN sp_tor_contract b ON a.sp_contract_id = b.sp_tor_contract_id
                    inner join sp_tor c on b.sp_tor_id = c.tor_id
                    WHERE row > ? AND row <= ? ";
//        echo $db->debugSql($sqlMain, $arrParam);
//        exit();
        $stmt = $db->QueryParam($sqlMain, $arrParam);
        $i = $start + 1;
        while ($row = $db->Fetch($stmt)) {
            $temp = array(
                "no" => $i++,
                "sp_tor_id" => $row["sp_tor_id"],
                "sp_mn_contract_hdr_id" => $row["sp_mn_contract_hdr_id"],
                "sp_contract_po_id" => $row["sp_contract_po_id"],
                "sp_contract_id" => $row["sp_contract_id"] == '' ?? 0,
                "sp_po_id" => $row["sp_po_id"] == '' ?? 0,
                "i_type_bg" => $row["i_type_bg"],
                "i_is_po" => $row["i_is_po"],
                "i_purchase" => $row["i_purchase"],
                "po_expense_name" => $row["po_expense_name"],
                "po_expense_id" => $row["po_expense_id"],
                "i_type_contract" => $row["i_type_contract"],
                "f_total_amt" => number_format($row["f_total_amt"], 2),
                "txtsp_contractID" => $row["c_code"] . ' ' . $row["sp_contract_po_name"],
                "c_name_in" => $row["c_name"],
                "dc_creditor_name" => $row["dc_creditor_name"],
                "c_doc_ref" => $row["c_code"],
                "i_type_fine" => $row["i_type_fine"],
                "c_arrive_code" => $row["c_arrive_code"],
                "c_checking_code" => $row["c_checking_code"],
                "dc_cost_name" => $row["dc_cost_name"],
                "d_arrive_date" => $row["d_arrive_date"] == '' ? '' : $date->extDateBuddha($row["d_arrive_date"]),
                "d_doc_date" => $row["d_doc_date"] == '' ? '' : $date->extDateBuddha($row["d_doc_date"]),
                "d_start_date" => $row["d_start_date"] == '' ? '' : $date->extDateBuddha($row["d_start_date"]),
                "d_start_date_mn" => $row["d_start_date_mn"] == '' ? '' : $date->extDateBuddha($row["d_start_date_mn"]),
                "d_end_date" => $row["d_end_date"] == '' ? '' : $date->extDateBuddha($row["d_end_date"]),
                "dc_user_create_id" => $row["c_create_name"],
                "dc_user_create_cost_id" => $row["c_cost_creat_name"],
                "d_create" => $date->extDateBuddha($row["d_create"]),
                "dc_user_update_id" => $row["c_update_name"],
                "dc_user_update_cost_id" => $row["c_cost_update_name"],
                "d_update" => $date->extDateBuddha($row["d_update"]),
            );

            ${$root}[] = $temp;
        }
        $sqlCount = "SELECT COUNT(*) AS totalCount FROM ({$sqlTempTable}) a";
        $totalCount = $db->GetDataBySQL($sqlCount, $arrCountParam);
        echo json_encode(array("debug" => true, "totalCount" => $totalCount, $root => ${$root}));
        exit;
        break;
    case "UP_STATUS_HDR_PERIOD":
        // echo $_SESSION["sp_emp_id"]; exit;
        $root = "data";
        $data = array();

        $mode = $_REQUEST["mode"];
        $arrParam = array();
        $addField = null;
        $addValue = null;
        $arrValue = array();
        $Arr = json_decode($_REQUEST["data"], true);
        foreach ($Arr as $fldd) {

            $data["sp_mn_contract_hdr_id"] = $fldd["sp_mn_contract_hdr_id"];
            $data["sp_tor_hdr_period_id"] = $fldd["id"];
            $data["c_arrive_code"] = $fldd["c_arrive_code"];
            $data["d_arrive_date"] = $fldd['d_arrive_date'];
            $data["sp_emp_id"] = $_SESSION["sp_emp_id"];

            foreach ($data as $fld => $value) {
                $arrValue[] = ($value != "") ? $value : null;
                $addField .= ", {$fld}";
                $addValue .= ", ?";
            }

            $sql = "
                SET NOCOUNT ON
                INSERT INTO sp_mn_contract_dtl (" . substr($addField, 1) . ") VALUES (" . substr($addValue, 1) . ");
                ";
            $sql .= "UPDATE sp_tor_hdr_period SET i_is_status = 1 WHERE sp_tor_hdr_period_id = " . sqlInt($fldd["id"]) . "";
            echo $sql . ' /*';
            print_r($arrValue);
            echo '*/';
            exit;
            $stmt = $db->QueryParam($sql, $arrValue);

            $addField = null;
            $addValue = null;
            unset($data);
            unset($arrValue);
        }
        break;
    case "LIST_SP_MN_CONTRACT_HDR_NEXT":
        $mode = @$_REQUEST["mode"];
        $filter = @$_REQUEST["filter"];
        $value = @$_REQUEST["value"];
        $i_read = @$_REQUEST["i_read"];
        ###################
        $root = "data";
        $data = array();
        ###################
        $limit = @$_REQUEST["limit"];
        $dir = @$_REQUEST["dir"];
        $sort = @$_REQUEST["sort"];
        $start = @$_REQUEST["start"];

        function get($a) {
            return $a ?? 0;
        }

        if (!get($start)) {
            $start = 0;
        }
        if (!get($limit)) {
            $limit = 20;
        } else {
            $limit = ($limit + $start);
        }
        if (!get($dir)) {
            $dir = "DESC";
        }
        if (!get($sort)) {
            $sort = " s.c_code";
        }

        #################################
        $arrParam = array();
        $arrCountParam = array();
        $con = null;
        $conDtl = null;
        $arrParam = array();
        $arrCountParam = array();
        $sqlTempTable = "SELECT a.sp_mn_contract_hdr_id
                            ,sp_contract_id
                            ,sp_po_id
                            ,a.d_arrive_date AS contract_hdr_date
                            , ROW_NUMBER() OVER (ORDER BY a.d_arrive_date DESC) AS row
                        FROM dbo.sp_mn_contract_hdr a
                        INNER JOIN sp_mn_contract_dtl b ON a.sp_mn_contract_hdr_id = b.sp_mn_contract_hdr_id
                        GROUP BY a.sp_mn_contract_hdr_id,sp_contract_id,sp_po_id,a.d_arrive_date "; //
        //echo  $sqlTempTable; exit;
        $arrParam[] = $start;
        $arrParam[] = $limit;
        $sqlMain = "SELECT a.*
                    ,CASE
                        WHEN ISNULL(s.sp_po_id,0) = 0 THEN a.sp_contract_id
                        WHEN ISNULL(s.sp_contract_id,0) = 0 THEN a.sp_po_id
                    END AS sp_contract_po_id
                        ,s.c_name
                        ,s.i_type_fine
                        ,s.c_arrive_code
                        ,s.c_checking_code
                        ,CONVERT(VARCHAR, s.d_arrive_date, 120) AS d_arrive_date
                        ,CONVERT(VARCHAR, s.d_doc_date, 120) AS d_doc_date
                        ,CONVERT(VARCHAR, s.d_start_date, 120) AS d_start_date
                        ,CONVERT(VARCHAR, s.d_end_date, 120) AS d_end_date
                        ,CASE
                            WHEN ISNULL(s.sp_po_id,0) = 0 THEN b.c_doc_ref
                            WHEN ISNULL(s.sp_contract_id,0) = 0 THEN c.c_doc_ref
                        END AS c_doc_ref
                        ,CASE
                            WHEN ISNULL(s.sp_po_id,0) = 0 THEN b.c_name
                            WHEN ISNULL(s.sp_contract_id,0) = 0 THEN c.c_name
                        END AS sp_contract_po_name
                        ,CASE
                            WHEN ISNULL(s.sp_po_id,0) = 0 THEN (SELECT c_name FROM NMU.dbo.dc_creditor WHERE dc_creditor_id = b.dc_creditor_id )
                            WHEN ISNULL(s.sp_contract_id,0) = 0 THEN (SELECT c_name FROM NMU.dbo.dc_creditor WHERE dc_creditor_id = c.dc_creditor_id )
                        END AS dc_creditor_name
                        ,CASE
                            WHEN ISNULL(s.sp_po_id,0) = 0 THEN 0
                            WHEN ISNULL(s.sp_contract_id,0) = 0 THEN 1
                        END AS i_is_po
                        , (SELECT TOP 1 c_full_name FROM dbo.dc_user WHERE dc_user_id=s.dc_user_create_id) AS c_create_name
                        , (SELECT TOP 1 c_name FROM dbo.dc_cost WHERE dc_cost_id=s.dc_user_create_cost_id) AS c_cost_creat_name
                        , CONVERT(VARCHAR, d_create, 120) AS d_create
                        , (SELECT TOP 1 c_full_name FROM dbo.dc_user WHERE dc_user_id=s.dc_user_update_id) AS c_update_name
                        , (SELECT TOP 1 c_name FROM dbo.dc_cost WHERE dc_cost_id=s.dc_user_update_cost_id) AS c_cost_update_name
                        , CONVERT(VARCHAR, d_update, 120) AS d_update
                    FROM ({$sqlTempTable}) a
                    INNER JOIN sp_mn_contract_hdr s ON a.sp_mn_contract_hdr_id = s.sp_mn_contract_hdr_id
                    LEFT JOIN sp_tor_contract b ON a.sp_contract_id = b.sp_tor_contract_id
                    LEFT JOIN sp_po_hdr c ON a.sp_po_id = c.sp_po_id
                    WHERE row > ? AND row <=?";
        // echo $sqlMain .' /*'; print_r($arrParam); echo '*/'; exit;
        $stmt = $db->QueryParam($sqlMain, $arrParam);
        $i = $start + 1;
        while ($row = $db->Fetch($stmt)) {
            $temp = array(
                "no" => $i++,
                "sp_mn_contract_hdr_id" => $row["sp_mn_contract_hdr_id"],
                "sp_contract_po_id" => $row["sp_contract_po_id"],
                "sp_mn_contract_hdr_id" => $row["sp_mn_contract_hdr_id"],
                "sp_contract_id" => $row["sp_contract_id"] == '' ?? 0,
                "sp_po_id" => $row["sp_po_id"] == '' ?? 0,
                "i_is_po" => $row["i_is_po"],
                "txtsp_contractID" => $row["c_doc_ref"] . ' ' . $row["sp_contract_po_name"],
                "c_name_in" => $row["c_name"],
                "dc_creditor_name" => $row["dc_creditor_name"],
                "c_doc_ref" => $row["c_doc_ref"],
                "i_type_fine" => $row["i_type_fine"],
                "c_arrive_code" => $row["c_arrive_code"],
                "c_checking_code" => $row["c_checking_code"],
                "d_arrive_date" => $row["d_arrive_date"] == '' ? '' : $date->extDateBuddha($row["d_arrive_date"]),
                "d_doc_date" => $row["d_doc_date"] == '' ? '' : $date->extDateBuddha($row["d_doc_date"]),
                "d_start_date" => $row["d_start_date"] == '' ? '' : $date->extDateBuddha($row["d_start_date"]),
                "d_end_date" => $row["d_end_date"] == '' ? '' : $date->extDateBuddha($row["d_end_date"]),
            );

            ${$root}[] = $temp;
        }
        $sqlCount = "select count(*) as totalCount from ({$sqlTempTable}) a";
        $totalCount = $db->GetDataBySQL($sqlCount, $arrCountParam);
        echo json_encode(array("debug" => true, "totalCount" => $totalCount, $root => ${$root}));
        exit;
        break;
    case "LIST_PERIOD_IN_SPMNCONTRACT_NEXT":
        ###########################################
        $root = "data";
        $data = array();
        $con = '';
        if (@$_REQUEST['i_is_po'] == 0) {
            $con = " and a.sp_tor_contract_id = " . sqlInt($_REQUEST['sp_contract_po_id']);
        } else {
            $con = " and a.sp_po_id = " . sqlInt($_REQUEST['sp_contract_po_id']);
        }
        $sqlMain = "SELECT a.*
                        ,b.sp_mn_contract_dtl_id
                        ,b.c_arrive_code
                        ,CONVERT(VARCHAR,b.d_arrive_date, 120) AS d_arrive_date
                    FROM (
                        SELECT a.sp_tor_hdr_period_id
                            , a.sp_tor_contract_id
                            ,CASE
                                WHEN ISNULL(a.sp_po_id,0) = 0 THEN b.c_doc_ref
                                ELSE c.c_doc_ref
                            END AS c_doc_ref_contract
                            ,CASE
                                WHEN ISNULL(a.sp_po_id,0) = 0 THEN b.dc_creditor_id
                                ELSE c.dc_creditor_id
                            END AS dc_creditor_id
                            ,CASE
                                WHEN ISNULL(a.sp_po_id,0) = 0 THEN (SELECT c_name FROM NMU.dbo.dc_creditor WHERE dc_creditor_id = b.dc_creditor_id )
                                ELSE (SELECT c_name FROM NMU.dbo.dc_creditor WHERE dc_creditor_id = c.dc_creditor_id )
                            END AS dc_creditor_name
                            , a.sp_po_id
                            , CONVERT(VARCHAR,a.d_doc_date, 120) AS d_doc_date
                            , a.i_day
                            , a.i_alert
                            , a.i_is_status
                            , a.i_period
                            , a.f_total_amt
                            , a.i_is_last
                            , a.c_discription
                            -- , (SELECT SUM(f_net_total_price) FROM dbo.sp_tor_dtl_period WHERE sp_tor_hdr_period_id=a.sp_tor_hdr_period_id) AS f_total_amt
                            , CONVERT(VARCHAR, d_period_date, 120) AS d_period_date
                            -- , a.c_name
                        FROM dbo.sp_tor_hdr_period a
                        LEFT JOIN sp_tor_contract b ON b.sp_tor_contract_id = a.sp_tor_contract_id
                        LEFT JOIN sp_po_hdr c ON a.sp_po_id = c.sp_po_id
                        WHERE 1=1 AND a.i_is_status > 0 {$con}
                    )a
                    LEFT JOIN sp_mn_contract_dtl b ON a.sp_tor_hdr_period_id  = b.sp_tor_hdr_period_id";
        $stmt = $db->QueryParam($sqlMain, array($_REQUEST['sp_contract_po_id']));
        $i = @$start + 1;
        while ($row = $db->Fetch($stmt)) {
            $temp = array(
                "no" => $i++,
                "id" => intval($row["sp_tor_hdr_period_id"]),
                "sp_mn_contract_dtl_id" => $row["sp_mn_contract_dtl_id"],
                "CheckColumn" => ($row["sp_mn_contract_dtl_id"] == '') ? false : true,
                "c_arrive_code" => $row["c_arrive_code"],
                "d_arrive_date" => $row["d_arrive_date"] == '' ? '' : $date->extDateBuddha($row["d_arrive_date"]),
                "dc_creditor_name" => $row["dc_creditor_name"],
                "sp_tor_contract_id" => intval($row["sp_tor_contract_id"]),
                "c_doc_ref_contract" => $row["c_doc_ref_contract"],
                "sp_po_id" => intval($row["sp_po_id"]),
                "i_period" => intval($row["i_period"]),
                "f_total_amt" => number_format($row["f_total_amt"], 2),
                "i_is_status" => $row["i_is_status"],
                // "d_period_date"				=> ((empty($row["d_period_date"])) ? "" : $date->extDateBuddha($row["d_period_date"])), //d_tor_date  ,
                "d_period_date" => $date->extDateBuddha($row["d_period_date"]),
                "d_doc_date" => $date->extDateBuddha($row["d_doc_date"]),
                "i_day" => $row["i_day"],
                "i_alert" => $row["i_alert"],
                "i_is_last" => $row["i_is_last"],
                "c_discription" => $row["c_discription"]
            );
            ${$root}[] = $temp;
        }

        echo json_encode(array("debug" => true, "totalCount" => $i, $root => ${$root}));
        exit();

        break;
    case "DC_EXPENSE_BUDGET_IN_TOR":
        $root = "data";
        $data = array();
        $temp = array();
        $con = null;
        $sqlMain = "
                DECLARE  @dc_expense_budget_type_id INT
                DECLARE  @sp_tor_contract_id INT
                   SET @dc_expense_budget_type_id = ?
                   SET @sp_tor_contract_id = ?

                   SELECT
                       a.dc_expense_budget_type_id
                       ,(SELECT c_name FROM dc_expense_budget_type aa WHERE aa.dc_expense_budget_type_id = a.dc_expense_budget_type_id) AS c_dc_expense_budget_type
                       ,isnull(f_type_amt,0) - isnull(b.f_month_total_use,0) as f_type_amt
                   FROM (
                       SELECT
                           dc_expense_budget_type_id
                           ,f_type_amt
                       FROM sp_tor
                       WHERE tor_id = @dc_expense_budget_type_id
                       UNION all
                       SELECT
                           dc_expense_budget_type2_id
                           ,f_type2_amt
                       FROM sp_tor
                       WHERE tor_id = @dc_expense_budget_type_id
                       UNION all
                       SELECT
                           dc_expense_budget_type3_id
                           ,f_type3_amt
                       FROM sp_tor
                       WHERE tor_id = @dc_expense_budget_type_id
                       UNION all
                       SELECT
                           dc_expense_budget_type4_id
                           ,f_type4_amt
                       FROM sp_tor
                       WHERE tor_id = @dc_expense_budget_type_id
                       UNION all
                       SELECT
                           dc_expense_budget_type5_id
                           ,f_type5_amt
                       FROM sp_tor
                       WHERE tor_id = @dc_expense_budget_type_id
                   )a
                   left join (
                       select
                           dc_expense_budget_type_id ,
                           sum(f_dr) as f_month_total_use
                       from sp_gl_monthly_hdr bb1
                       inner join sp_gl_monthly_dtl bb2 on bb1.sp_gl_monthly_hdr_id = bb2.sp_gl_monthly_hdr_id
                       where bb1.sp_tor_id = @dc_expense_budget_type_id and bb1.sp_tor_contract_id != @sp_tor_contract_id and bb2.dc_expense_budget_type_id is not null
                       group by dc_expense_budget_type_id
                   ) b on a.dc_expense_budget_type_id =b.dc_expense_budget_type_id
                   where a.dc_expense_budget_type_id IS NOT NULL AND a.dc_expense_budget_type_id > 0";

        $arrParam = array($_REQUEST["sp_tor_id"], $_REQUEST["sp_tor_contract_id"]);

        $stmt = $db->QueryParam($sqlMain, $arrParam);
        if ($stmt) {

            while ($row = $db->Fetch($stmt)) {
                $temp = array(
                    "id" => "{$row["dc_expense_budget_type_id"]}",
                    "c_name" => "{$row["c_dc_expense_budget_type"]}",
                    "f_total" => "{$row["f_type_amt"]}"
                );
                ${$root}[] = $temp;
            }
        }
        echo json_encode(array("debug" => true, $root => ${$root}));
        exit();
        break;
    case "NMU_gl_sp_hdr_tor":
        $root = "data";
        $data = array();
        $temp = array();
        $con = null;
        $sqlMain = "
            select
            a.gl_sp_bg_hdr_id,a.bg_expense_id,a.gl_sp_dc_hdr_id,po_expense_id
            ,a.dc_acc_id
            ,a.* from sp_gl_monthly_dtl  a
            inner join sp_gl_monthly_hdr b on a.sp_gl_monthly_hdr_id  = b.sp_gl_monthly_hdr_id
            inner join sp_tor_contract c on  c.sp_tor_contract_id  =b.sp_tor_contract_id
            where b.sp_tor_id = ?   and  b.sp_tor_contract_id  = ?
            ";

        $arrParam = array($_REQUEST["sp_tor_id"], $_REQUEST["sp_tor_contract_id"]);

        $stmt = $db->QueryParam($sqlMain, $arrParam);
        if ($stmt) {

            while ($row = $db->Fetch($stmt)) {
                $temp = array(
                    "id" => $row["gl_sp_bg_hdr_id"],
                    "c_name" => $row["c_name"],
                    "bg_expense_id" => $row["bg_expense_id"],
                    "gl_sp_dc_hdr_id" => $row["gl_sp_dc_hdr_id"],
                    "po_expense_id" => $row["po_expense_id"],
                );
                ${$root}[] = $temp;
            }
        }
        echo json_encode(array("debug" => true, $root => ${$root}));
        exit();
        break;
    case "DC_EXPENSE_IN_TOR":
        $root = "data";
        $data = array();
        $temp = array();
        $con = null;
        $sqlMain = "
                    DECLARE  @sp_tor_id INT
                    DECLARE  @sp_tor_contract_id INT
                        SET @sp_tor_id = ?
                        SET @sp_tor_contract_id = ?

                        SELECT
                            a.po_expense_id
                            ,(SELECT c_name FROM " . DB_NMU_EIS . "bg_expense aa WHERE aa.bg_expense_id = a.po_expense_id  ) AS c_po_expense_id
                            ,isnull(f_type_amt,0) - isnull(b.f_month_total_use,0) as f_type_amt
                        FROM (
                            SELECT
                                po_expense_id
                                ,f_type_amt
                            FROM sp_tor
                            WHERE tor_id = @sp_tor_id

                        )a
                        left join (
                            select
                                bb2.po_expense_id ,
                                sum(f_dr) as f_month_total_use
                            from sp_gl_monthly_hdr bb1
                            inner join sp_gl_monthly_dtl bb2 on bb1.sp_gl_monthly_hdr_id = bb2.sp_gl_monthly_hdr_id
                            where bb1.sp_tor_id = @sp_tor_id and bb1.sp_tor_contract_id != @sp_tor_contract_id and bb2.po_expense_id is not null
                            group by po_expense_id
                        ) b on a.po_expense_id =b.po_expense_id
                        where a.po_expense_id IS NOT NULL AND a.po_expense_id > 0";

        $arrParam = array($_REQUEST["sp_tor_id"], $_REQUEST["sp_tor_contract_id"]);

        $stmt = $db->QueryParam($sqlMain, $arrParam);
        if ($stmt) {

            while ($row = $db->Fetch($stmt)) {
                $temp = array(
                    "id" => "{$row["po_expense_id"]}",
                    "c_name" => "{$row["c_po_expense_id"]}",
                    "f_total" => "{$row["f_type_amt"]}"
                );
                ${$root}[] = $temp;
            }
        }
        echo json_encode(array("debug" => true, $root => ${$root}));
        exit();
        break;
    case "SP_GL_MONTHLY_HDR":
        $root = "data";
        $data = array();
        $temp = array();
        $con = null;
        $sqlMain = "SELECT
                        sp_gl_monthly_hdr_id
                        ,sp_tor_id
                        ,sp_tor_contract_id
                        ,i_month_total
                        ,f_total
                        ,CONVERT(VARCHAR, d_doc_date, 120) AS d_doc_date
                        ,dc_acc_id
                        ,(SELECT c_code + ' ' + c_name FROM NMU_ERP..dc_acc aa WHERE aa.dc_acc_id = a.dc_acc_id) AS c_dc_acc
                        ,dc_cost_id
                        ,c_comment
                        ,i_enabled
                        ,dc_user_create_id
                        ,dc_user_create_cost_id
                        ,d_create
                        ,dc_user_update_id
                        ,dc_user_update_cost_id
                        ,d_update
                    FROM sp_gl_monthly_hdr a WHERE sp_tor_id = ? AND sp_tor_contract_id = ?";
        $arrParam = array($_REQUEST["sp_tor_id"], $_REQUEST["sp_tor_contract_id"]);
        $stmt = $db->QueryParam($sqlMain, $arrParam);
        if ($stmt) {
            while ($row = $db->Fetch($stmt)) {
                $temp = array(
                    "sp_gl_monthly_hdr_id" => $row["sp_gl_monthly_hdr_id"],
                    "sp_tor_id" => $row["sp_tor_id"],
                    "sp_tor_contract_id" => $row["sp_tor_contract_id"],
                    "i_month_total" => $row["i_month_total"],
                    "f_total" => $row["f_total"],
                    "d_doc_date" => $date->extDateBuddha($row["d_doc_date"]),
                    "dc_acc_id" => $row["dc_acc_id"],
                    "c_dc_acc" => $row["c_dc_acc"],
                    "dc_cost_id" => $row["dc_cost_id"],
                    "c_comment" => $row["c_comment"],
                    "i_enabled" => $row["i_enabled"],
                    "dc_user_create_id" => $row["dc_user_create_id"],
                    "dc_user_create_cost_id" => $row["dc_user_create_cost_id"],
                    "d_create" => $row["d_create"],
                    "dc_user_update_id" => $row["dc_user_update_id"],
                    "dc_user_update_cost_id" => $row["dc_user_update_cost_id"],
                    "d_update" => $row["d_update"],
                );
                ${$root}[] = $temp;
            }
        }
        echo json_encode(array("debug" => true, $root => ${$root}));
        exit();
        break;
    case "LIST_SP_GL_MONTHLY_DTL":
        $root = "data";
        $data = array();
        $temp = array();
        $con = null;
        $sqlMain = "SELECT
                        sp_gl_monthly_dtl_id
                        ,sp_gl_monthly_hdr_id
                        ,i_month
                        ,dc_expense_budget_type_id
                        ,dc_acc_id
                        ,gl_sp_dc_hdr_id
                        ,bg_expense_id
                        ,sp_tor_hdr_period_id
                        ,dc_creditor_id
                        ,f_dr as f_month_total
                        ,c_comment
                        ,i_enabled
                        ,po_expense_id
                        ,CONVERT(VARCHAR, d_date, 120) AS d_date
                        -- ,d_date
                        ,dc_user_create_id
                        ,dc_user_create_cost_id
                        ,d_create
                        ,dc_user_update_id
                        ,dc_user_update_cost_id
                        ,d_update
                    FROM sp_gl_monthly_dtl
                    WHERE sp_gl_monthly_hdr_id = ? AND i_enabled = 1
                    ORDER BY i_month";
        $arrParam = array($_REQUEST["sp_gl_monthly_hdr_id"]);
        $stmt = $db->QueryParam($sqlMain, $arrParam);
        if ($stmt) {
            while ($row = $db->Fetch($stmt)) {
                $temp = array(
                    "sp_gl_monthly_dtl_id" => $row["sp_gl_monthly_dtl_id"],
                    "sp_gl_monthly_hdr_id" => $row["sp_gl_monthly_hdr_id"],
                    "i_month" => $row["i_month"],
                    "dc_expense_budget_type_id" => $row["dc_expense_budget_type_id"],
                    "dc_acc_id" => $row["dc_acc_id"],
                    "sp_tor_hdr_period_id" => $row["sp_tor_hdr_period_id"],
                    "po_expense_id" => $row["po_expense_id"],
                    "gl_sp_dc_hdr_id" => $row["gl_sp_dc_hdr_id"],
                    "bg_expense_id" => $row["bg_expense_id"],
                    "dc_creditor_id" => $row["dc_creditor_id"],
                    "f_month_total" => $row["f_month_total"],
                    "c_comment" => $row["c_comment"],
                    "i_enabled" => $row["i_enabled"],
                    "d_doc_date" => $date->extDateBuddha($row["d_date"]),
                    "dc_user_create_id" => $row["dc_user_create_id"],
                    "dc_user_create_cost_id" => $row["dc_user_create_cost_id"],
                    "d_create" => $row["d_create"],
                    "dc_user_update_id" => $row["dc_user_update_id"],
                    "dc_user_update_cost_id" => $row["dc_user_update_cost_id"],
                    "d_update" => $row["d_update"],
                );
                ${$root}[] = $temp;
            }
        }
        echo json_encode(array("debug" => true, $root => ${$root}));
        exit();
        break;
    case "UP_SP_GL_MONTHLY":
        if ($_REQUEST["sp_gl_monthly_hdr_id"] > 0) {

            $id_dalete = "";
            $count_loop = 0;
            $Arr_delete_id = json_decode($_REQUEST["data"], true);
            foreach ($Arr_delete_id as $fldd_delete) {
                if ($fldd_delete["sp_gl_monthly_dtl_id"] > 0) {
                    $id_dalete .= "," . sqlInt($fldd_delete["sp_gl_monthly_dtl_id"]);
                    $count_loop++;
                }
            }
            $in_not = $count_loop > 0 ? " AND sp_gl_monthly_dtl_id NOT IN (" . substr($id_dalete, 1) . ")" : "";
            $sql = "DELETE sp_gl_monthly_dtl WHERE sp_gl_monthly_hdr_id = " . sqlInt($_REQUEST["sp_gl_monthly_hdr_id"]) . "" . $in_not;
            $stmt = $db->QueryParam($sql, array());
        }

        $root = "data";
        $data = array();
        $temp = array();
        $con = null;

        $addField = null;
        $addValue = null;
        unset($data);
        unset($arrValue);

        $data["sp_tor_id"] = $_REQUEST["sp_tor_id"];
        $data["sp_tor_contract_id"] = $_REQUEST["sp_tor_contract_id"];
        $data["c_ref_doc"] = $_REQUEST["c_doc_ref"];
        $data["i_month_total"] = $_REQUEST["i_month_total"];
        $data['d_doc_date'] = $_REQUEST['d_date_monthly_hdr'];
        $data["dc_acc_id"] = $_REQUEST["dc_acc_idID"] ?? null;

        //      $data["po_expense_id"] = $_REQUEST["po_expense_id"];

        $data["dc_cost_id"] = $_REQUEST["dc_cost_id"];
        $data["f_total"] = str_replace(',', '', $_REQUEST["f_total"]);
        $data["i_enabled"] = 1;

        $data["dc_user_update_id"] = $_SESSION["user_id"];
        $data["dc_user_update_cost_id"] = $_SESSION["dc_cost_id"];
        $data["d_update"] = date("Y-m-d H:i:s");

        if (@$_REQUEST['sp_gl_monthly_hdr_id'] < 1) {  // ****** ADD ******
            $data["dc_user_create_id"] = $_SESSION["user_id"];
            $data["dc_user_create_cost_id"] = $_SESSION["dc_cost_id"];
            $data["d_create"] = date("Y-m-d H:i:s");

            foreach ($data as $fld => $value) {
                $arrValue[] = ($value != "") ? $value : null;
                $addField .= ",
                {$fld}";
                $addValue .= ", ?";
            }

            $sql = "
                SET NOCOUNT ON
                INSERT INTO sp_gl_monthly_hdr (" . substr($addField, 1) . ") VALUES (" . substr($addValue, 1) . ");
                SELECT @@IDENTITY as id;";
            $stmt = $db->QueryParam($sql, $arrValue);
            $ss_id = $db->Fetch($stmt);
            $re_id = $ss_id["id"];
        } else if (@$_REQUEST['sp_gl_monthly_hdr_id'] > 0) { // ****** EDIT ******
            foreach ($data as $fldA => $value) {
                $arrValue[] = ($value != "") ? $value : null;
                $addField .= ",
                {$fldA} = ?";
            }
            $arrValue[] = $_REQUEST["sp_gl_monthly_hdr_id"] ?? null;
            $sql = "UPDATE sp_gl_monthly_hdr SET " . substr($addField, 1) . " WHERE sp_gl_monthly_hdr_id = ?";
            $re_id = sqlIdSafe($_REQUEST["sp_gl_monthly_hdr_id"]);

            $stmt = $db->QueryParam($sql, $arrValue);
        }
        $root = "data";
        $data = array();
        $temp = array();
        $con = null;

        $addField = null;
        $addValue = null;
        unset($data);
        unset($arrValue);
        $Arr = json_decode($_REQUEST["data"], true);
        foreach ($Arr as $fldd) {
            $data["i_month"] = $fldd["i_month"];

            $data["dc_acc_id"] = $fldd["dc_acc_id"] ?? null;
            $data["gl_sp_dc_hdr_id"] = $fldd["gl_sp_dc_hdr_id"] ?? null;

            $data["dc_acc_id"] = $fldd["dc_acc_id"] ?? null;
            $data["gl_sp_bg_hdr_id"] = $fldd["dc_acc_id"] ?? null;
            $data["gl_sp_dc_hdr_id"] = $fldd["gl_sp_dc_hdr_id"] ?? null;
            $data["bg_expense_id"] = $fldd["po_expense_id"] ?? null;

            $data["dc_expense_budget_type_id"] = $fldd["dc_expense_budget_type_id"] ?? null;
            $data["dc_creditor_id"] = $fldd["dc_creditor_id"] ?? null;

            $data["po_expense_id"] = $fldd["po_expense_id"] ?? null;

            $data["f_dr"] = $fldd["f_month_total"];
            $data["d_date"] = $fldd["d_date"];
            $data["c_comment"] = $fldd["c_comment"] ?? null;
            $data["i_enabled"] = 1;
            $data["dc_user_update_id"] = $_SESSION["user_id"];
            $data["dc_user_update_cost_id"] = $_SESSION["dc_cost_id"];
            $data["d_update"] = date("Y-m-d H:i:s");

            if ($fldd["sp_gl_monthly_dtl_id"] > 0) { // EDIT
                foreach ($data as $fldA => $value) {
                    $arrValue[] = ($value != "") ? $value : null;
                    $addField .= ",
                    {$fldA} = ?";
                }

                $sql = "UPDATE sp_gl_monthly_dtl SET " . substr($addField, 1) . " WHERE sp_gl_monthly_dtl_id = ?";
                $arrValue[] = $fldd["sp_gl_monthly_dtl_id"];

                $db->QueryParam($sql, $arrValue);
            } else { // ADD
                $data["sp_gl_monthly_hdr_id"] = $re_id;
                $data["dc_user_create_id"] = $_SESSION["user_id"];
                $data["dc_user_create_cost_id"] = $_SESSION["dc_cost_id"];
                $data["d_create"] = date("Y-m-d H:i:s");

                foreach ($data as $fld => $value) {
                    $arrValue[] = ($value != "") ? $value : null;
                    $addField .= ",
                    {$fld}";
                    $addValue .= ",
                    ?";
                }

                $sql = "
                        SET NOCOUNT ON
                        INSERT INTO sp_gl_monthly_dtl (" . substr($addField, 1) . ") VALUES (" . substr($addValue, 1) . ");
                        SELECT @@IDENTITY as id;";
                $para = $db->QueryParam($sql, $arrValue);
                $ss_id = $db->Fetch($para);
                $id = $ss_id["id"];

                // ============== //
                $addField = null;
                $addValue = null;
                unset($data);
                unset($arrValue);
                // ============== //
            }

            // ============== //
            $addField = null;
            $addValue = null;
            unset($data);
            unset($arrValue);
            // ============== //
        }

        // $re    = array("success" => true, "id" => $_REQUEST["id"]);

        break;

    case "Cancel_Tor":

        $data = array();
        // ============== ////พี่อ้อ
        $addField = null;
        $addValue = null;
        unset($data);
        unset($arrValue);
        // ============== //
        $data["sp_tor_id"] = $_REQUEST['id'] ?? null;
        $data["sp_tor_contract_id"] = $_REQUEST["sp_tor_contract_id"] ?? null;
        $data["sp_emp_id"] = $_REQUEST['sp_emp_id'];
        $data["sp_status_hdr_id"] = $_REQUEST["sp_status_hdr_id"];
        $data["d_delete"] = date("Y-m-d H:i:s");
        $data["dc_user_delete_id"] = $_SESSION['user_id'];
        $data["dc_user_cost_delete_id"] = $_SESSION["dc_cost_id"];
        $data["c_comment"] = $_REQUEST["c_comment_delete"];
        $data["i_type_delete"] = $_REQUEST["i_type_delete"];
        foreach ($data as $fld => $value) {
            $arrValue[] = ($value != "") ? $value : null;
            $addField .= ", {$fld}";
            $addValue .= ", ?";
        }

        $sql = " INSERT INTO sp_tor_delete (" . substr($addField, 1) . ")
            VALUES (" . substr($addValue, 1) . ");";
        $stmt = $db->QueryParam($sql, $arrValue);

        $sql2 = "update sp_tor set i_enabled = 2 where tor_id = " . sqlInt($data["sp_tor_id"] ?? null) . " ; ";
        $stmt2 = $db->QueryParam($sql2, $arrValue);

        $sql3 = "update " . DB_NMU_EIS . "bg_reserve_money set i_enable = 2 where pr_id = " . sqlInt($data["sp_tor_id"] ?? null) . " ; ";
        $stmt3 = $db->QueryParam($sql3, $arrValue);
        // if(($_REQUEST['dc_expense_budget_type_id'] == 4 && $_REQUEST['i_type_bg'] ==  1)   || ($_REQUEST['dc_expense_budget_type_id'] == 5 && $_REQUEST['i_type_bg'] ==  1)) {
        $c_code = $db->GetDataBySQL("SELECT  a.c_code,(select c_name from sp_emp where sp_emp_id=a.sp_emp_id)as sp_emp_name
                                    , a.f_total_amt AS a_total_amt
                                    , a.c_name AS a_name
                                    , (select c_name from dc_expense_budget_type where dc_expense_budget_type_id = a.dc_expense_budget_type_id) as expense_budget_type
                                    FROM dbo.sp_tor a  WHERE a.tor_id=?", array($data["sp_tor_id"]));
//        if (IPBOOK != 'localhost') {
//            $reMsg = lineNotif("ยกเลิกรายการ " . "\n"
//                . "เลขที่ PR : " . $c_code["c_code"] . "\n"
//                . "แหล่งเงิน : " . $c_code["expense_budget_type"]  . "\n"
//                . "เรื่อง : " . $c_code["a_name"]  . "\n"
//                . "ผู้ทำการยกเลิก : " . $_SESSION["user_name"]  . "\n"
//                . "จำนวนเงิน : " . number_format($c_code["a_total_amt"], 2)   . "\n"
//                . "ผู้รับผิดชอบงาน " . $c_code["sp_emp_name"]);
//        }
        break;

    case "Return_The_Story_Owner":

        $data = array();
        // ============== //
        $addField = null;
        $addValue = null;
        unset($data);
        unset($arrValue);
        // ============== //
        $data["sp_tor_id"] = $_REQUEST['id'] ?? null;
        $data["sp_tor_contract_id"] = $_REQUEST["sp_tor_contract_id"] ?? null;
        $data["sp_emp_id"] = $_REQUEST['sp_emp_id'];
        $data["sp_status_hdr_id"] = $_REQUEST["sp_status_hdr_id"];
        $data["d_delete"] = date("Y-m-d H:i:s");
        $data["dc_user_delete_id"] = $_SESSION['user_id'];
        $data["dc_user_cost_delete_id"] = $_SESSION["dc_cost_id"];
        $data["c_comment"] = $_REQUEST["c_comment_delete"];
        $data["i_type_delete"] = 1;
        $data["i_is_register"] = $_REQUEST["i_is_register"];
        $data["mode_reverse"] = $_REQUEST["mode_reverse"];
        foreach ($data as $fld => $value) {
            $arrValue[] = ($value != "") ? $value : null;
            $addField .= ", {$fld}";
            $addValue .= ", ?";
        }

        // $sql = " INSERT INTO sp_tor_delete (" . substr($addField, 1) . ")
        // VALUES (" . substr($addValue, 1) . ");";
        // $stmt =  $db->QueryParam($sql,$arrValue);

        $sql = "update sp_tor
                set i_is_register = " . sqlInt($data["i_is_register"] ?? null) . " ,c_remake ='" . sqlStr($data["c_comment"] ?? null) . "'
                where tor_id = " . sqlInt($data["sp_tor_id"] ?? null) . " ; ";
        $stmt = $db->QueryParam($sql, $arrValue);
        if ($data["mode_reverse"] == 2) {
            $sql2 = "update " . DB_NMU_EIS . "bg_reserve_money set i_enable = 2 where pr_id = " . sqlInt($data["sp_tor_id"] ?? null) . " ; ";
            $stmt2 = $db->QueryParam($sql2, $arrValue);
            // } else if ($_REQUEST['i_type_delete'] == 2){
            // $sql=
        }
        // $sql1
        break;
    case "Recognize_Reason":

        $data = array();
        // ============== //
        $addField = null;
        $addValue = null;
        unset($data);
        unset($arrValue);
        // ============== //
        $data["i_enabled"] = 2;
        // $data["sp_tor_contract_id"] = $_REQUEST["sp_tor_contract_id"]??null;
        $data["sp_emp_id"] = $_SESSION['sp_emp_id'];
        // $data["sp_status_hdr_id"] = $_REQUEST["sp_status_hdr_id"];
        $data["d_update"] = date("Y-m-d H:i:s");
        $data["dc_user_update_id"] = $_SESSION['user_id'];
        $data["dc_user_update_cost_id"] = $_SESSION["dc_cost_id"];
        $data["c_comment"] = $_REQUEST["c_comment_delete"];
        $data["sp_tor_id"] = $_REQUEST['id'] ?? null;
        foreach ($data as $fldA => $value) {
            $arrValue[] = ($value != "") ? $value : null;
            $addField .= ", {$fldA} = ?";
        }
        $sql = "UPDATE sp_tor_delete SET " . substr($addField, 1) . " WHERE sp_tor_id = ?";
        $arrValue[] = $_REQUEST['id'] ?? null;
        $stmt = $db->QueryParam($sql, $arrValue);
        break;
    case "UP_TYPE_PR":
        $data = array();
        // ============== //
        $addField = null;
        $addValue = null;
        unset($data);
        unset($arrValue);
        // if($_REQUEST['buy'] == 1 ){
        $data["po_expense_id"] = $_REQUEST['po_expense_id'];
        $data["i_amount_bg"] = $_REQUEST['i_amount_bg'];
        $data["f_total_amt"] = $_REQUEST['f_total_pr'];
        $data["i_yyyy"] = $_REQUEST['i_yyyy'];
        if ($_REQUEST['type'] == 1) {
            $data["i_pr_type1"] = $_REQUEST['i_type_pr'];
            $data["dc_expense_budget_type_id"] = $_REQUEST['dc_expense_budget_type'];
            $data["f_type_amt"] = $_REQUEST['f_total'];
        } else if ($_REQUEST['type'] == 2) {
            $data["i_pr_type2"] = $_REQUEST['i_type_pr'];
            $data["dc_expense_budget_type2_id"] = $_REQUEST['dc_expense_budget_type'];
            $data["f_type2_amt"] = $_REQUEST['f_total'];
        } else {
            $data["i_pr_type3"] = $_REQUEST['i_type_pr'];
            $data["dc_expense_budget_type3_id"] = $_REQUEST['dc_expense_budget_type'];
            $data["f_type3_amt"] = $_REQUEST['f_total'];
        }
        foreach ($data as $fldA => $value) {
            $arrValue[] = ($value != "") ? $value : null;
            $addField .= ", {$fldA} = ?";
        }
        $arrValue[] = $_REQUEST['id'] ?? null;
        // print_r($arrValue);
        $sql = "UPDATE sp_tor SET " . substr($addField, 1) . " WHERE tor_id = ?";
        // $sql = "UPDATE sp_tor_dtl SET " . substr($addField, 1) . " WHERE tor_id = ?";
        $stmt = $db->QueryParam($sql, $arrValue);
        break;
    case "Edit_Tor":
        $data = array();
        // ============== //
        $addField = null;
        $addValue = null;
        $arrParam = null;
        unset($data);
        unset($arrValue);
        unset($arrParam);
        // tor_type_id

        $arrParam = array();
        $arrParam[] = $_REQUEST["tor_type_edit_id"];
        $arrParam[] = $_REQUEST["tor_status_edit"];
        $arrParam[] = $_REQUEST["datepa"];
        $arrParam[] = $_REQUEST["reason"];
        $arrParam[] = date("Y-m-d H:i:s");
        $arrParam[] = $_SESSION['user_id'];
        $arrParam[] = $_SESSION["dc_cost_id"];
        $arrParam[] = $_REQUEST['id'] ?? null;

        $arrParam[] = $_REQUEST['id'] ?? null;
        $arrParam[] = $_REQUEST["sp_tor_contract_id"] ?? null;
        $arrParam[] = $_SESSION['sp_emp_id'];
        $arrParam[] = $_REQUEST["sp_status_hdr_id"];
        $arrParam[] = date("Y-m-d H:i:s");
        $arrParam[] = $_SESSION['user_id'];
        $arrParam[] = $_SESSION["dc_cost_id"];
        $arrParam[] = $_REQUEST["reason"];
        $arrParam[] = $_REQUEST["i_type_delete"];
        $arrParam[] = 1;
        $arrParam[] = date("Y-m-d H:i:s");
        $arrParam[] = $_SESSION['user_id'];
        $arrParam[] = $_SESSION["dc_cost_id"];
        $arrParam[] = $_REQUEST["tor_type_id"];
        $arrParam[] = $_REQUEST["i_is_edit_tor"];
        $sql = "UPDATE sp_tor set tor_type_id = ?
                , tor_status_id = ?
                , d_edit_pa = ?
                , reason = ?
                , d_update = ?
                , dc_user_update_id  = ?
                , dc_user_update_cost_id = ?
                where tor_id = ?;

                INSERT INTO sp_tor_delete (
                    sp_tor_id
                    , sp_tor_contract_id
                    , sp_emp_id
                    , sp_status_hdr_id
                    , d_delete
                    , dc_user_delete_id
                    , dc_user_cost_delete_id
                    , c_comment
                    , i_type_delete
                    , i_enabled
                    , d_update
                    , dc_user_update_id
                    , dc_user_update_cost_id
                    , tor_type_id
                    , i_is_edit_tor
                ) VALUES( ?
                    ,?
                    ,?
                    ,?
                    ,?
                    ,?
                    ,?
                    ,?
                    ,?
                    ,?
                    ,?
                    ,?
                    ,?
                    ,?
                    ,? );
                ";
        $stmt = $db->QueryParam($sql, $arrParam);

        break;
    case "Edit_contract":

        $data = array();
        // ============== //
        $addField = null;
        $addValue = null;
        $arrParam = null;
        unset($data);
        unset($arrValue);
        unset($arrParam);
        // tor_type_id

        $arrParam = array();
        // echo($_REQUEST["id"]);
        // exit;
        $arrParam[] = date("Y-m-d H:i:s");
        $arrParam[] = $_SESSION['sp_emp_id'];
        $arrParam[] = $_SESSION['dc_cost_id'];
        $arrParam[] = date("Y-m-d H:i:s");
        $arrParam[] = $_SESSION['sp_emp_id'];
        $arrParam[] = $_SESSION['dc_cost_id'];
        $arrParam[] = $_REQUEST["reason"];
        $arrParam[] = $_REQUEST['id'] ?? null;
        $sql = "INSERT INTO sp_tor_contract_edit
                (sp_tor_contract_id	,
                parent_id	,
                sp_tor_id	,
                dc_creditor_id	,
                c_code	,
                c_name	,
                c_doc_ref	,
                c_po_no	,
                d_doc_date	,
                d_po_date	,
                d_due_date	,
                i_notor	,
                i_notification	,
                f_total_amt	,
                i_is_complete	,
                i_status	,
                c_discription	,
                i_contract_status	,
                i_parent	,
                i_is_monthly	,
                i_is_po	,
                i_is_signin	,
                i_is_edit	,
                d_signin_date	,
                i_is_warranty	,
                i_is_close	,
                close_detail	,
                i_is_return	,
                d_return_warranty	,
                c_return_warranty	,
                c_return_comment	,
                i_delivery	,
                i_is_warranty_book	,
                i_type_fine	,
                book_no	,
                book_seq	,
                d_book_date	,
                i_is_percen	,
                f_percen	,
                f_warranty_amt	,
                c_remark	,
                book_warranty_no	,
                d_book_warranty_date	,
                dc_bank_id	,
                f_fine	,
                f_book_warranty_amt	,
                d_book_warranty_end	,
                c_remark1	,
                i_enabled	,
                dc_cost_id	,
                sp_emp_id	,
                d_emp_dt	,
                dc_user_create_id	,
                dc_user_create_cost_id	,
                dc_user_create_department_id	,
                d_create	,
                dc_user_update_id	,
                dc_user_update_cost_id	,
                dc_user_update_department_id	,
                d_update	,
                dc_user_update_cost_id1	,
                dc_user_update_department_id1	,
                d_update1	,
                i_step	,
                i_is_period	,
                d_cashiercheque_data	,
                cashiercheque_on	,
                cashiercheque_seq	,
                f_warranty_cashiercheque	,
                c_remark_cashiercheque	,
                dc_expense_budget_type_id	,
                f_type_amt	,
                i_pr_type1	,
                bg_reserve_money1_id	,
                dc_expense_budget_type2_id	,
                f_type2_amt	,
                i_pr_type2	,
                bg_reserve_money2_id	,
                bg_reserve_i_last1	,
                bg_reserve_i_last2	,
                i_booking_bg	,
                i_yyyy_overlap	,
                c_overlap	,
                i_overlap	,
                bg_reserve_overlap_id	,
                sp_type_id	,
                dc_expense_budget_type3_id	,
                f_type3_amt	,
                i_pr_type3	,
                bg_reserve_money3_id	,
                bg_reserve_i_last3	,
                i_is_join_venture	,
                bg_budget_dtl_overlap_id,

                d_create_edit,
                dc_user_create_id_edit,
                dc_user_create_cost_id_edit,
                d_update_edit,
                dc_user_update_id_edit,
                dc_user_update_cost_id_edit,
                c_comment
                )
                SELECT
                sp_tor_contract_id ,
                parent_id ,
                sp_tor_id ,
                dc_creditor_id ,
                c_code ,
                c_name ,
                c_doc_ref ,
                c_po_no ,
                d_doc_date ,
                d_po_date ,
                d_due_date ,
                i_notor ,
                i_notification ,
                f_total_amt	,
                i_is_complete	,
                i_status	,
                c_discription	,
                i_contract_status	,
                i_parent	,
                i_is_monthly	,
                i_is_po	,
                i_is_signin	,
                i_is_edit	,
                d_signin_date	,
                i_is_warranty	,
                i_is_close	,
                close_detail	,
                i_is_return	,
                d_return_warranty	,
                c_return_warranty	,
                c_return_comment	,
                i_delivery	,
                i_is_warranty_book	,
                i_type_fine	,
                book_no	,
                book_seq	,
                d_book_date	,
                i_is_percen	,
                f_percen	,
                f_warranty_amt	,
                c_remark	,
                book_warranty_no	,
                d_book_warranty_date	,
                dc_bank_id	,
                f_fine	,
                f_book_warranty_amt	,
                d_book_warranty_end	,
                c_remark1 ,
                i_enabled ,
                dc_cost_id ,
                sp_emp_id ,
                d_emp_dt ,
                dc_user_create_id	,
                dc_user_create_cost_id	,
                dc_user_create_department_id	,
                d_create	,
                dc_user_update_id	,
                dc_user_update_cost_id	,
                dc_user_update_department_id	,
                d_update	,
                dc_user_update_cost_id1	,
                dc_user_update_department_id1	,
                d_update1	,
                i_step	,
                i_is_period	,
                d_cashiercheque_data	,
                cashiercheque_on	,
                cashiercheque_seq	,
                f_warranty_cashiercheque	,
                c_remark_cashiercheque	,
                dc_expense_budget_type_id	,
                f_type_amt	,
                i_pr_type1	,
                bg_reserve_money1_id	,
                dc_expense_budget_type2_id	,
                f_type2_amt ,
                i_pr_type2 ,
                bg_reserve_money2_id ,
                bg_reserve_i_last1 ,
                bg_reserve_i_last2 ,
                i_booking_bg ,
                i_yyyy_overlap ,
                c_overlap ,
                i_overlap ,
                bg_reserve_overlap_id ,
                sp_type_id ,
                dc_expense_budget_type3_id ,
                f_type3_amt ,
                i_pr_type3 ,
                bg_reserve_money3_id ,
                bg_reserve_i_last3 ,
                i_is_join_venture ,
                bg_budget_dtl_overlap_id ,
                ? ,
                ? ,
                ? ,
                ? ,
                ? ,
                ? ,
                ?
                FROM sp_tor_contract
                WHERE sp_tor_contract_id = ?
                ";
        $stmt = $db->QueryParam($sql, $arrParam);
        break;
    case "Edit_bg_Tor":
        unset($data);
        for ($x = 1; $x <= $_REQUEST["i_amount_bg"]; $x++) {
            $data["sp_tor_id"] = $_REQUEST['id'] ?? null;
            $data["i_amount_bg"] = $_REQUEST["i_amount_bg"];
            $data["dc_expense_budget_type_id"] = $_REQUEST["dc_expense_budget_type_edit_id" . $x];
            $data["bg_reserve_money_id"] = $_REQUEST["bg_reserve_money_id" . $x];
            $data["f_total_amt"] = str_replace(',', '', $_REQUEST["f_total_amt" . $x]);
            $data["i_pr_type"] = $_REQUEST["i_pr_type" . $x]; //i_pr_type1
            $data["po_expense_id"] = $_REQUEST["po_expense_id"];
            $data["c_comment"] = $_REQUEST["c_comment"];
            $data["i_edit"] = $_REQUEST["i_edit"];
            $data["i_status"] = $_REQUEST["i_status"];
            $data["i_number_bg"] = $x;
            $data["d_create"] = date("Y-m-d H:i:s");
            $data["dc_user_create_id"] = $_SESSION['user_id'];
            $data["dc_user_create_cost_id"] = $_SESSION["dc_cost_id"];
            $data["d_update"] = date("Y-m-d H:i:s");
            $data["dc_user_update_id"] = $_SESSION['user_id'];
            $data["dc_user_update_cost_id"] = $_SESSION["dc_cost_id"];
            foreach ($data as $fld => $value) {
                $arrValue[] = ($value != "") ? $value : null;
                $addField .= ", {$fld}";
                $addValue .= ", ?";
            }
            $sql = " INSERT INTO sp_tor_bg_log (" . substr($addField, 1) . ")
                VALUES (" . substr($addValue, 1) . ");";

            $stmt = $db->QueryParam($sql, $arrValue);
            unset($data);
            unset($arrValue);
            $addField = null;
            $addValue = null;
        }
        $addField = null;
        $addValue = null;
        unset($data);
        unset($arrValue);
        $data["i_edit"] = $_REQUEST['i_edit_tor'];
        $data["i_step_bg"] = $_REQUEST['i_step_bg'];
        $data["d_update"] = date("Y-m-d H:i:s");
        $data["dc_user_update_id"] = $_SESSION['user_id'];
        $data["dc_user_update_cost_id"] = $_SESSION["dc_cost_id"];
        foreach ($data as $fldA => $value) {
            $arrValue[] = ($value != "") ? $value : null;
            $addField .= ", {$fldA} = ?";
        }

        $arrValue[] = $_REQUEST['id'] ?? null;
        $sql = "UPDATE sp_tor SET " . substr($addField, 1) . " WHERE tor_id =  ?";
        $stmt = $db->QueryParam($sql, $arrValue);
        break;
    case "ConFirm_Edit_bg":
        $data = array();
        // ============== //
        $addField = null;
        $addValue = null;
        unset($data);
        unset($arrValue);
        // if($_REQUEST['i_amount_bg'] == 1 ){
        // }
        $data["f_total_amt"] = $_REQUEST['f_total'];
        $data["po_expense_id"] = $_REQUEST['po_expense_id'];
        $data["i_edit"] = $_REQUEST['i_edit_tor'];
        // $data["f_total_amt"] = $_REQUEST['f_total_pr']; i_amount_bg
        $data["i_yyyy"] = $_REQUEST['i_yyyy'];
        $data["d_update"] = date("Y-m-d H:i:s");
        $data["dc_user_update_id"] = $_SESSION['user_id'];
        $data["dc_user_update_cost_id"] = $_SESSION["dc_cost_id"];
        // เขียนเฉพาะที่หน้าส่งมา ไม่งั้นการแก้ไขแหล่งเงินจะทับสถานะโครงการ/รหัสแผนเป็น NULL
        foreach (array("plan_status", "plan_code", "plan_seq") as $planFld) {
            if (isset($_REQUEST[$planFld])) {
                $data[$planFld] = $_REQUEST[$planFld];
            }
        }
        if (isset($_REQUEST['c_remake'])) {
            $data["c_remake"] = $_REQUEST['c_remake'];   // เซฟหมายเหตุตอนจองเงิน
        }
        if ($_REQUEST['type'] == 1) {
            $data["i_pr_type1"] = $_REQUEST['i_pr_type'];
            $data["dc_expense_budget_type_id"] = $_REQUEST['dc_expense_budget_type'];
            $data["f_type_amt"] = $_REQUEST['f_total'];
        } else if ($_REQUEST['type'] == 2) {
            $data["i_pr_type2"] = $_REQUEST['i_pr_type'];
            $data["dc_expense_budget_type2_id"] = $_REQUEST['dc_expense_budget_type'];
            $data["f_type2_amt"] = $_REQUEST['f_total'];
        } else {
            $data["i_pr_type3"] = $_REQUEST['i_pr_type'];
            $data["dc_expense_budget_type3_id"] = $_REQUEST['dc_expense_budget_type'];
            $data["f_type3_amt"] = $_REQUEST['f_total'];
        }
        // i_edit_tor
        foreach ($data as $fldA => $value) {
            $arrValue[] = ($value != "") ? $value : null;
            $addField .= ", {$fldA} = ?";
        }
        $arrValue[] = $_REQUEST['id'] ?? null;
        $sql = "UPDATE sp_tor SET " . substr($addField, 1) . " WHERE tor_id =  ?";
        $stmt = $db->QueryParam($sql, $arrValue);
        if ($_REQUEST['buy'] == 2) {
            $addField2 = null;
            $addValue2 = null;
            unset($data2);
            unset($arrValue2);
            $data2["dc_bg_budget_type_id"] = $_REQUEST['dc_expense_budget_type'];
            $data2["po_expense_id"] = $_REQUEST['po_expense_id'];
            $data2["i_pr_type1"] = $_REQUEST['i_pr_type'];
            $data2["f_unit_price"] = $_REQUEST['f_total'];
            $data2["f_net_total_price"] = $_REQUEST['f_total'];
            $data2["d_update"] = date("Y-m-d H:i:s");
            $data2["dc_user_update_id"] = $_SESSION['user_id'];
            $data2["dc_user_update_cost_id"] = $_SESSION["dc_cost_id"];
            foreach ($data2 as $fldA2 => $value2) {
                $arrValue2[] = ($value2 != "") ? $value2 : null;
                $addField2 .= ", {$fldA2} = ?";
            }
            $arrValue2[] = $_REQUEST['id'] ?? null;
            $sql2 = "UPDATE sp_tor_dtl SET " . substr($addField2, 1) . " WHERE sp_tor_id =  ?";
            $stmt2 = $db->QueryParam($sql2, $arrValue2);
            $addField3 = null;
            $addValue3 = null;
            unset($data3);
            unset($arrValue3);
            $data3["sp_tor_id"] = $_REQUEST['id'] ?? null;
            $data3["i_amount_bg"] = $_REQUEST["i_amount_bg"];
            $data3["dc_expense_budget_type_id"] = $_REQUEST["dc_expense_budget_type_id_edit"];
            $data3["bg_reserve_money_id"] = $_REQUEST["bg_reserve_money_edit"];
            $data3["f_total_amt"] = str_replace(',', '', $_REQUEST["f_type_amt"]);
            $data3["i_pr_type"] = $_REQUEST["i_pr_type_edit"];
            $data3["po_expense_id"] = $_REQUEST["po_expense_id_edit"] ?? 0;

            $data3["i_edit"] = $_REQUEST["i_edit"];
            $data3["i_status"] = $_REQUEST["i_status"];
            $data3["i_number_bg"] = $_REQUEST['type'];
            $data3["d_create"] = date("Y-m-d H:i:s");
            $data3["dc_user_create_id"] = $_SESSION['user_id'];
            $data3["dc_user_create_cost_id"] = $_SESSION["dc_cost_id"];
            $data3["d_update"] = date("Y-m-d H:i:s");
            $data3["dc_user_update_id"] = $_SESSION['user_id'];
            $data3["dc_user_update_cost_id"] = $_SESSION["dc_cost_id"];
            foreach ($data3 as $fld3 => $value3) {
                $arrValue3[] = ($value3 != "") ? $value3 : null;
                $addField3 .= ",\n {$fld3}";
                $addValue3 .= ",\n ? /*{$fld3}*/";
            }
            $arrValue3[] = $_REQUEST['id'] ?? null;
            $sql3 = "INSERT INTO sp_tor_bg_log (" . substr($addField3, 1) . ")
                VALUES (" . substr($addValue3, 1) . ");";
            $stmt3 = $db->QueryParam($sql3, $arrValue3);
        }
        break;
    case "next_bg":
        unset($data);
        $addField = null;
        $addValue = null;
        unset($data);
        unset($arrValue);
        $data["i_step_bg"] = $_REQUEST['i_step_bg'];
        $data["d_update"] = date("Y-m-d H:i:s");
        $data["dc_user_update_id"] = $_SESSION['user_id'];
        $data["dc_user_update_cost_id"] = $_SESSION["dc_cost_id"];
        foreach ($data as $fldA => $value) {
            $arrValue[] = ($value != "") ? $value : null;
            $addField .= ", {$fldA} = ?";
        }

        $arrValue[] = $_REQUEST['id'] ?? null;
        $sql = "UPDATE sp_tor SET " . substr($addField, 1) . " WHERE tor_id =  ?";
        $stmt = $db->QueryParam($sql, $arrValue);
    case "UPDATENEXTSTEP_IA":
        unset($data);
        $addField = null;
        $addValue = null;
        unset($data);
        unset($arrValue);
        $data["i_type_bg"] = $_REQUEST['i_type_bg'];
        $data["d_update"] = date("Y-m-d H:i:s");
        $data["dc_user_update_id"] = $_SESSION['user_id'];
        $data["dc_user_update_cost_id"] = $_SESSION["dc_cost_id"];
        foreach ($data as $fldA => $value) {
            $arrValue[] = ($value != "") ? $value : null;
            $addField .= ", {$fldA} = ?";
        }

        $arrValue[] = $_REQUEST['id'] ?? null;
        $sql = "UPDATE sp_tor SET " . substr($addField, 1) . " WHERE tor_id =  ?";
        $stmt = $db->QueryParam($sql, $arrValue);

        break;
    case "Not_Approved_bg":
        $addField = null;
        $addValue = null;
        unset($data);
        unset($arrValue);
        $data["i_edit"] = $_REQUEST['i_edit'];
        $data["i_status"] = $_REQUEST['i_status'];
        // $data["i_pr_type1"] = $_REQUEST['i_pr_type'];
        // $data["f_unit_price"] = $_REQUEST['f_total'];
        // $data["f_net_total_price"] = $_REQUEST['f_total'];
        $data["d_update"] = date("Y-m-d H:i:s");
        $data["dc_user_update_id"] = $_SESSION['user_id'];
        $data["dc_user_update_cost_id"] = $_SESSION["dc_cost_id"];
        foreach ($data as $fldA => $value) {
            $arrValue[] = ($value != "") ? $value : null;
            $addField .= ", {$fldA} = ?";
        }
        $arrValue[] = $_REQUEST['sp_tor_bg_log_id' . $_REQUEST['type']];
        $sql = "UPDATE sp_tor_bg_log SET " . substr($addField, 1) . " WHERE sp_tor_bg_log_id =  ?";
        // echo($sql2);
        $stmt = $db->QueryParam($sql, $arrValue);
        break;
    case "Reverse_Tor":

        $sp_tor_id = sqlIdSafe($_REQUEST['id'] ?? null);
        $d_date = date("Y-m-d H:i:s");
        $sp_emp_id = $_SESSION['sp_emp_id'];
        $dc_cost_id = $_SESSION['dc_cost_id'];
        $c_remake = $_REQUEST['c_comment_delete'];
        if ($_REQUEST['i_type_delete'] == 1) {
            $sp_status_hdr_id = " in ('" . sqlInt($_REQUEST['sp_status_hdr_id']) . "')";
        } else {
            $sp_status_hdr_id = " not in (25,26,24,13)";
        }
        $sql = "INSERT INTO sp_tor_item_cancel
                (tor_id
                ,sp_tor_hdr_period_id
                ,contract_id
                ,sp_status_hdr_id
                ,i_forword
                ,i_backword
                ,c_comment
                ,i_step
                ,i_wait
                ,d_period_status_date
                ,d_tor_status_date
                ,act_cost_id
                ,act_user_id
                ,act_date_dt
                ,i_is_status
                ,d_interrupteddate
                ,c_interrupted
                ,d_tor_before_status_date
                ,i_contract_status
                ,d_contract_status_date
                ,d_contract_before_status_date
                ,d_sent_date
                ,sp_check_period_hdr_id
                ,sp_withdraw_id
                ,d_tor_item_delete
                ,sp_tor_item_user_delete
                ,sp_tor_item_cost_delete)
            SELECT
                tor_id
                ,sp_tor_hdr_period_id
                ,contract_id
                ,sp_status_hdr_id
                ,i_forword
                ,i_backword
                ,c_comment
                ,i_step
                ,i_wait
                ,d_period_status_date
                ,d_tor_status_date
                ,act_cost_id
                ,act_user_id
                ,act_date_dt
                ,i_is_status
                ,d_interrupteddate
                ,c_interrupted
                ,d_tor_before_status_date
                ,i_contract_status
                ,d_contract_status_date
                ,d_contract_before_status_date
                ,d_sent_date
                ,sp_check_period_hdr_id
                ,sp_withdraw_id
                ,'{$d_date}'
                ,{$sp_emp_id}
                ,{$dc_cost_id}
            FROM sp_tor_item
            WHERE tor_id = {$sp_tor_id}
            AND sp_status_hdr_id  {$sp_status_hdr_id} ;";
        $stmt = $db->QueryParam($sql, array($sp_tor_id, $sp_status_hdr_id));
        $sql1 = "DELETE FROM sp_tor_item
            where  tor_id = {$sp_tor_id}
            and sp_status_hdr_id  {$sp_status_hdr_id}; ";
        $stmt2 = $db->QueryParam($sql1, array($sp_tor_id, $sp_status_hdr_id));

        if ($_REQUEST['i_type_delete'] == 1) {
            // $sp_status_hdr_id  = " in ('".$_REQUEST['sp_status_hdr_id']."')";
            // fetch the latest to go update
            $sql3 = "select top 1 (select sp_status_hdr_id   from sp_status_hdr where sp_status_hdr_id = a.sp_status_hdr_id  )  as sp_status_hdr
                from sp_tor_item  a
                where tor_id = {$sp_tor_id}  and  isnull(a.sp_status_hdr_id,0) != 0
                order by act_date_dt desc ;";
            $stmt4 = $db->QueryParam($sql3, array($sp_tor_id));
            $row = $db->Fetch($stmt4);
            $select_status_id = $row["sp_status_hdr"];
            // print_r($stmt4 );
            // exit ;
        } else if ($_REQUEST['i_type_delete'] == 2 && $_REQUEST['cancel_reservation'] == 1) {
            if ($_REQUEST['i_yyyy'] == date("Y")) {
                $sql3 = "update " . DB_NMU_EIS . "bg_reserve_money set i_enable = 2 ,d_update = '{$d_date}'   where pr_id =  {$sp_tor_id};
                            update sp_tor set bg_reserve_money1_id = null , i_pr_type1 = null where tor_id = {$sp_tor_id};
                            update sp_tor_dtl set bg_reserve_money_id = null , i_pr_type1 = null where sp_tor_id = {$sp_tor_id};
                    ";
                $stmt4 = $db->QueryParam($sql3, array($sp_tor_id));
                $sp_status_hdr_id = " not in (25,26,24,13)";
            }
            $select_status_id = 13;
        } else {
            $select_status_id = 13;
        }
        $sql2 = "UPDATE sp_tor set i_is_register = 0 ,tor_status_id  = {$select_status_id} , i_backword = 1 , c_remake  = '" . sqlStr($c_remake) . "'   where tor_id = {$sp_tor_id} ";
        $stmt3 = $db->QueryParam($sql2, array($sp_tor_id));
        $data = array();
        // ============== //
        $addField = null;
        $addValue = null;
        unset($data);
        unset($arrValue);
        // ============== //
        $data["sp_tor_id"] = $sp_tor_id;
        $data["sp_tor_contract_id"] = $_REQUEST["sp_tor_contract_id"] ?? null;
        $data["sp_emp_id"] = $_REQUEST['sp_emp_id'];
        $data["sp_status_hdr_id"] = $_REQUEST["sp_status_hdr_id"];
        $data["d_delete"] = date("Y-m-d H:i:s");
        $data["dc_user_delete_id"] = $_SESSION['user_id'];
        $data["dc_user_cost_delete_id"] = $_SESSION["dc_cost_id"];
        $data["c_comment"] = $c_remake;
        $data["i_type_delete"] = $_REQUEST["i_type_delete"];
        $data["i_enabled"] = 1;
        $data["d_update"] = date("Y-m-d H:i:s");
        $data["dc_user_update_id"] = $_SESSION['user_id'];
        $data["dc_user_update_cost_id"] = $_SESSION["dc_cost_id"];
        foreach ($data as $fld => $value) {
            $arrValue[] = ($value != "") ? $value : null;
            $addField .= ", {$fld}";
            $addValue .= ", ?";
        }
        $sql5 = " INSERT INTO sp_tor_delete (" . substr($addField, 1) . ")
            VALUES (" . substr($addValue, 1) . ");";
        $stmt5 = $db->QueryParam($sql5, $arrValue);
        break;

    case "BACKUP_BG_RESERVE_MONEY":
        $data = array();
        // ============== //
        $addField = null;
        $addValue = null;
        unset($data);
        unset($arrValue);
        // ============== //
        $arrParam = array();
        $arrParam[] = $_REQUEST['sp_tor_id'];
        $arrParam[] = $_REQUEST['pr_bg_reserve_money1_id'] ?? null;
        $arrParam[] = $_REQUEST['sp_check_period_hdr_id'];
        $arrParam[] = date('Y-m-d H:i:s');
        $arrParam[] = date('Y-m-d H:i:s');
        $arrParam[] = $_SESSION['user_id'];
        $arrParam[] = $_SESSION['dc_cost_id'];
        $arrParam[] = date('Y-m-d H:i:s');
        $arrParam[] = $_SESSION['user_id'];
        $arrParam[] = $_SESSION['dc_cost_id'];
        $sqlHdr = "INSERT INTO dbo.sp_tor_backup (
                                sp_tor_id
                                , bg_reserve_money_id
                                , sp_check_period_hdr_id
                                , d_create_backeup
                                , d_create
                                , dc_user_create_id
                                , dc_user_create_cost_id
                                , d_update
                                , dc_user_update_id
                                , dc_user_update_cost_id)
                            VALUES (?, ? ,
                                ? , ?, ?,
                                ? ,
                                ? , ?, ?, ?)";
        $sqlHdr .= "SELECT @@IDENTITY as sp_tor_backup_id";
        // echo($sqlHdr);
        $stmt = $db->QueryParam($sqlHdr, $arrParam);
        $bg_id = $db->Fetch($stmt);
        $re_id = $bg_id["sp_tor_backup_id"];
        break;
    case "LIST_SP_EDIT_CONTRACT":
        $root = "data";
        $data = array();
        $sqlMain = "SELECT
                                    a.sp_tor_contract_edit
                                    ,a.sp_tor_id
                                    ,a.sp_tor_contract_id
                                    ,a.row_edit
                                    ,a.i_enabled
                                    ,isnull(a.i_type,0)  as i_type
                                    ,CONVERT(VARCHAR, a.d_doc_date, 120) AS d_doc_date
                                    ,CONVERT(VARCHAR, a.d_due_date, 120) AS d_due_date
                                    ,a.dc_bank_id
                                    ,a.i_type_guarantee
                                    ,a.guarantee_on
                                    ,a.guarantee_seq
                                    ,a.c_comment
                                    ,a.f_warranty_guarantee
                                    ,a.d_guarantee_data
                                    ,a.c_remark_guarantee
                                    ,a.f_total_amt
                                    ,CONVERT(VARCHAR, a.d_create, 120) AS d_create
                                    ,a.dc_user_create_id
                                    ,a.dc_user_create_cost_id
                                    ,a.dc_user_update_id
                                    ,a.dc_user_update_cost_id
                                    ,CONVERT(VARCHAR, a.d_update, 120) AS d_update
                                    -- , CONVERT(VARCHAR,a.d_update , 120) AS d_update
                                    -- , (select count(sp_tor_bidder_dtl_id) from sp_tor_bidder_dtl aa where aa.sp_tor_bidder_hdr_id = a.sp_tor_bidder_hdr_id) AS bid_count
                                FROM sp_tor_contract_edit  a
                                WHERE a.sp_tor_id = ? AND a.i_enabled = 1
                                ORDER BY a.d_create ";
        $tor_id = sqlIdSafe($_REQUEST['sp_tor_id'] ?? null);
        $id = sqlIdSafe($_REQUEST['id'] ?? null);
        $sp_tor_id = empty($tor_id) ? $id : $tor_id;
        $stmt = $db->QueryParam($sqlMain, array($sp_tor_id));
        $i = @$start + 1;
        while ($row = $db->Fetch($stmt)) {

            switch (intval($row["i_type"])) {
                case 0:
                    $i_type = "color:#FF0000";
                    $i_typeTxt = "ติดต่อ admin";
                    break;
                case 1:
                    $i_type = "color:#116CEF";
                    $i_typeTxt = "อัพเดทสัญญา";
                    break;
                case 2:
                    $i_type = "color:#b085f5";
                    $i_typeTxt = "แก้ไขสัญญา";
                    break;
            }
            $i_typeTxt = "<b style='{$i_type}'>" . $i_typeTxt . "</b>";

            $temp = array(
                "no" => $i++,
                "sp_tor_contract_edit" => intval($row["sp_tor_contract_edit"]),
                "sp_tor_id" => intval($row["sp_tor_id"]),
                "sp_tor_contract_id" => intval($row["sp_tor_contract_id"]),
                "row_edit" => intval($row["row_edit"]),
                "i_enabled" => intval($row["i_enabled"]),
                "i_type" => intval($row["i_type"]),
                // "d_doc_date"                        => $row["d_doc_date"],
                "i_typeTxt" => $i_typeTxt,
                "d_doc_date" => ((empty($row["d_doc_date"])) ? "" : $date->extDateBuddha($row["d_doc_date"])), //d_tor_date
                "d_due_date" => ((empty($row["d_due_date"])) ? "" : $date->extDateBuddha($row["d_due_date"])), //d_tor_date
                // "d_due_date"                        => $row["d_due_date"],
                "c_comment" => $row["c_comment"],
                "dc_bank_id" => $row["dc_bank_id"],
                "i_type_guarantee" => $row["i_type_guarantee"],
                "guarantee_on" => $row["guarantee_on"],
                "guarantee_seq" => $row["guarantee_seq"],
                "f_warranty_guarantee" => number_format($row["f_warranty_guarantee"], 2),
                "d_guarantee_data" => $row["d_guarantee_data"],
                "c_remark_guarantee" => $row["c_remark_guarantee"],
                "f_total_amt" => number_format($row["f_total_amt"], 2),
                // "d_create"                          => $row["d_create"],
                "d_create" => ((empty($row["d_create"])) ? "" : $date->extDateBuddha($row["d_create"])), //d_tor_date
                "dc_user_create_id" => $row["dc_user_create_id"],
                "dc_user_create_cost_id" => ((empty($row["dc_user_create_cost_id"])) ? "" : ($row["dc_user_create_cost_id"])),
                "dc_user_update_id" => $row["dc_user_update_id"],
                "dc_user_update_cost_id" => $row["dc_user_update_cost_id"],
                "d_update" => ((empty($row["d_update"])) ? "" : $date->extDateBuddha($row["d_update"])), //d_tor_date
                    // "d_update"                          => $row["d_update"],
            );
            ${$root}[] = $temp;
        }
        // print_r(${$root}); exit;
        echo json_encode(array("debug" => true, "totalCount" => $i, $root => ${$root}));
        exit();

        break;
}
if (!in_array(false, $arr_stmt) && count($arr_stmt)) {
    $db->CommitTran();
    $re = array("reval" => 0, "success" => true, "msg" => "บันทีกเรียบร้อยแล้ว");
} else {
    if ($stmt && $stmt2 && $stmt3) {
        $db->CommitTran();
        $re = array("reval" => 0, "success" => "Success", "msg" => "บันทึกเรียบร้อยแล้ว", "id" => $re_id);
    } else {
        $db->RollBackTran();
        $re = array("reval" => 1, "success" => "Error", "msg" => "check statement : {$sql}");
    }
}
echo json_encode($re);
exit;
