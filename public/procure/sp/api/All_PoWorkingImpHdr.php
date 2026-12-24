<?php
require_once dirname(__DIR__, 4) . '/app/SqlSafe.php'; // C6 sqlInt/sqlStr/sqlNum/sqlIdent

include_once("../../conf/config.php");
if (($_REQUEST["type"] ?? "") === "project_expense_year" && session_status() === PHP_SESSION_ACTIVE) session_write_close();
include_once("../../lib/database/DatabaseServer.php");
include_once("../../lib/database/apiUtil.php");
include_once("../../lib/date/i_date.class.php");
$db = new DatabaseServer();
$util = new apiUtil();
// header("Access-Control-Allow-Origin: *");
// header("Access-Control-Allow-Methods: GET, POST, OPTIONS");
// header("Access-Control-Allow-Headers: Content-Type, Authorization, X-Requested-With");

$root = "data";
$data = array();
$con = null;

if ($_REQUEST["type"] == "dc_cost_all") {
    $sqlMain = "
		SELECT * FROM " . DB_CENTER . "dc_cost
		WHERE i_last = 1 AND i_enable = 1 AND i_delete = 2
		ORDER BY c_code";
    $arrParam = array(STATUS_ENABLE, 1);
    $stmt = $db->QueryParam($sqlMain, $arrParam);
    if ($stmt) {

        if (@$_REQUEST["all"] == "all") {
            ${$root}[] = array(
                "id" => "0",
                "c_code" => "",
                "c_name" => "- เลือกทั้งหมด -"
            );
        }

        while ($row = $db->Fetch($stmt)) {
            $temp = array(
                "id" => "{$row["dc_cost_id"]}",
                "c_name" => $row["c_code"] . " : " . $row["c_name"]
            );
            ${$root}[] = $temp;
        }
    }
} else if ($_REQUEST["type"] == "dc_cost") {

    $costCondition = "(dc_cost_acc_id = 77 OR dc_cost_id = ?)";
    $levelCondition = "i_last = 1 AND i_enable = 1 AND i_delete = 2";
    // หน่วยงานเพิ่มเติมที่บัญชีนี้เลือกเป็นหน่วยงานเจ้าของเรื่องได้ นอกเหนือจากกลุ่มเดียวกัน
    $extraOwnerByUser = array(
        61629 => 80, // Procure user for center user 61587; former unit of dc_cost_id 135
        60687 => 119, // suphatsorn.sam (dc_user_id ใน EIS_PROCURE) => กองทุนวิจัย
        60681 => 115, // paradee.che => มหาวิทยาลัยนวมินทราธิราช (ส่วนกลาง) รหัส 01020000
    );
    $extraOwnerId = $extraOwnerByUser[(int) ($_SESSION["user_id"] ?? 0)] ?? null;
    if (($_REQUEST['scope'] ?? '') === 'owner') {
        $sameGroup = "c_sub = (SELECT NULLIF(c_sub, '') FROM " . DB_CENTER . "dc_cost WHERE dc_cost_id = ?)";
        if ($extraOwnerId !== null) {
            // หน่วยงานเพิ่มเติมไม่ถูกกรองด้วยระดับล่างสุด (i_last) เพื่อให้เลือกหน่วยงานระดับบนได้
            $costCondition = "((i_last = 1 AND i_enable = 1 AND i_delete = 2 AND {$sameGroup}) OR (i_enable = 1 AND i_delete = 2 AND dc_cost_id = ?))";
            $levelCondition = "1 = 1";
        } else {
            $costCondition = $sameGroup;
        }
    }
    $sqlMain = "
		SELECT * FROM " . DB_CENTER . "dc_cost
		WHERE {$levelCondition} AND {$costCondition}
		ORDER BY c_code";
    $arrParam = array((int) ($_SESSION["dc_cost_id"] ?? 0));
    if (($_REQUEST['scope'] ?? '') === 'owner' && $extraOwnerId !== null) {
        $arrParam[] = (int) $extraOwnerId;
    }
    $stmt = $db->QueryParam($sqlMain, $arrParam);
    if ($stmt) {

        if (@$_REQUEST["all"] == "all") {
            ${$root}[] = array(
                "id" => "0",
                "c_code" => "",
                "c_name" => "- เลือกทั้งหมด -"
            );
        }

        while ($row = $db->Fetch($stmt)) {
            $temp = array(
                "id" => "{$row["dc_cost_id"]}",
                "c_name" => $row["c_code"] . " : " . $row["c_name"]
            );
            ${$root}[] = $temp;
        }
    }
} else if ($_REQUEST["type"] == "dc_cost_sys_main") {

    if (@$_REQUEST["all"] == "all") {
        ${$root}[] = array(
            "id" => "0",
            "dc_cost_main_id" => "0",
            "c_name" => "- เลือกทั้งหมด -",
            "i_main" => "0",
        );
    }
    if (@$_REQUEST["i_read"] == 1) {
        // $con = " AND a.dc_cost_id = " . $_SESSION["dc_cost_id"];
        $_REQUEST["i_read"] = 3;
    }

    $sql = "
		SET NOCOUNT ON
		DECLARE @TEMP_SP_USER_COST_SYS TABLE (dc_cost_id BIGINT);
		INSERT INTO @TEMP_SP_USER_COST_SYS EXEC " . DB_CENTER . "SP_USER_COST_SYS "
            . (@$_SESSION["user_id"] ?? "null") . ","
            . (@$_SESSION['i_type_user'] ?? "null") . ","
            . sqlInt($_REQUEST["i_read"] ?? 0) . ","
            . (@$_REQUEST["c_code_sys"] ? "'" . sqlStr($_REQUEST["c_code_sys"] ?? null) . "'" : "null") . ";

		select
			dc_cost_id as dc_cost_main_id
			,b.dc_cost_acc_id
			,c_name
			,b.i_main
		from " . DB_CENTER . "dc_cost a
		inner join (
		select
			left(c_code,2) + '000000'  as c_code
			,max(b.dc_cost_acc_id) as dc_cost_acc_id
			,case when isnull(max(dc_user_id),0) > 0 then 1 else 0 end as i_main
			-- ,b.dc_cost_acc_id
			-- ,c.dc_user_id
		from @TEMP_SP_USER_COST_SYS a
		inner join " . DB_CENTER . "dc_cost b on a.dc_cost_id = b.dc_cost_id
		left join " . DB_CENTER . "dc_user c on a.dc_cost_id = c.dc_cost_id and dc_user_id = " . (@$_SESSION["user_id"] ?? "null") . "
		where 1=1 {$con}
		group by left(c_code,2) + '000000'
		) b on a.c_code  = b.c_code
    ";

    $arrParam = array();
    $stmt = $db->QueryParam($sql, $arrParam);
    while ($row = $db->Fetch($stmt)) {
        $temp = array(
            "id" => $row["dc_cost_acc_id"],
            "dc_cost_main_id" => $row["dc_cost_main_id"],
            "c_name" => $row["c_name"],
            "i_main" => $row["i_main"],
        );
        ${$root}[] = $temp;
    }
} else if ($_REQUEST["type"] == "po_expense_catalog") {
    $sqlMain = "SELECT a.*
                    FROM NMU_EIS.dbo.bg_expense a
                    WHERE a.i_last = 1
                        AND a.i_delete = 2
                        AND a.i_enable = 1
                        and (a.c_code like '07%'
                            OR a.bg_expense_id in (
                                SELECT b.bg_expense_id FROM NMU_EIS.dbo.bg_project_hdr a
                                INNER JOIN NMU_EIS..bg_dc_sub_expense b ON b.bg_dc_sub_expense_id = b.bg_dc_sub_expense_id
                                WHERE a.i_enable = 1 and a.i_many_cost = 1
                            )
                        )  ORDER BY a.c_code";
    /* c_name bg_expense_id */
    $arrParam = array(STATUS_ENABLE, 1);
    $stmt = $db->QueryParam($sqlMain, $arrParam);
    if ($stmt) {

        if (@$_REQUEST["all"] == "all") {
            ${$root}[] = array(
                "id" => "0",
                "c_code" => "",
                "c_name" => "- เลือกทั้งหมด -"
            );
        }

        while ($row = $db->Fetch($stmt)) {
            $temp = array(
                "id" => "{$row["bg_expense_id"]}",
                "c_name" => $row["c_code"] . " : " . $row["c_name"]
            );
            ${$root}[] = $temp;
        }
    }
} else if ($_REQUEST["type"] == "dc_acc") {
    $con = "";
    $join = "";
    $con_bg_expense_id = "";
    if (@$_REQUEST['i_filter_acc'] != "") {
        $con .= " AND c_code LIKE '" . sqlStr($_REQUEST['i_filter_acc'] ?? null) . "%'";
    }

    if (@$_REQUEST["bg_expense_id"] > 0) {
        $join = "
			INNER JOIN " . DB_CENTER . " dc_bg_acc_dtl b ON a.dc_acc_id = b.dc_acc_id
			INNER JOIN " . DB_CENTER . " dc_bg_acc_hdr c ON c.dc_bg_acc_hdr_id = b.dc_bg_acc_hdr_id AND c.i_enable = 1 AND c.i_delete = 2
		";
        $con_bg_expense_id = " AND c.bg_expense_id = " . sqlInt($_REQUEST["bg_expense_id"] ?? null);
    }
    if (@$_REQUEST['i_product_type'] == 1) {
        $i_group = ' AND c.i_group in (5) ';
    } else {
        $i_group = ' AND c.i_group in (1,5) ';
    }
    $sqlMain = "SELECT DISTINCT c.dc_acc_id, c.c_code, c.c_name
                    FROM " . DB_CENTER . "dc_map_cost_acc_hdr a
                    INNER JOIN " . DB_CENTER . "dc_map_cost_acc_dtl b ON a.dc_map_cost_acc_hdr_id = b.dc_map_cost_acc_hdr_id
                    INNER JOIN " . DB_CENTER . "dc_acc c ON b.dc_acc_id = c.dc_acc_id
                    WHERE a.dc_cost_id = 77 and a.i_enable = 1 and  c.i_last = 1 AND c.i_level = 6 AND c.i_enable = 1 AND c.i_delete = 2 {$i_group}
                    ORDER BY c.c_code";
    $arrParam = array(STATUS_ENABLE);
    $stmt = $db->QueryParam($sqlMain, $arrParam);
    if ($stmt) {
        $all = false;
        if ($all == "all") {
            ${$root}[] = array(
                "id" => 0,
                "c_name" => "- กรุณาเลือก -"
            );
        }

        while ($row = $db->Fetch($stmt)) {
            $temp = array(
                "id" => "{$row["dc_acc_id"]}",
                "c_name" => $row["c_code"] . ' : ' . $row["c_name"]
            );
            ${$root}[] = $temp;
        }
    }
} else if ($_REQUEST["type"] == "dc_bank") {

    $sqlMain = "	SELECT * FROM dc_bank WHERE i_enable=? AND i_delete=? ORDER BY c_name;";
    $arrParam = array(STATUS_ENABLE, DELETE_FALSE);
    $stmt = $db->QueryParam($sqlMain, $arrParam);
    if ($stmt) {

        while ($row = $db->Fetch($stmt)) {
            $temp = array(
                "id" => "{$row["dc_bank_id"]}",
                "c_name" => "{$row["c_name"]}"
            );
            ${$root}[] = $temp;
        }
    }
} else if ($_REQUEST["type"] == "dc_bank_acc_creditor") {

    $sqlMain = "
            SELECT
                a.dc_bank_acc_creditor_id
                , a.c_code + ' | ' + a.c_name  + ' | ' + b.c_name AS c_name_full
                , a.c_code
                , a.c_name AS c_name_bank_acc
                , b.c_name AS c_name_bank
            FROM " . DB_NMU . "dc_bank_acc_creditor a
            INNER JOIN " . DB_NMU . "dc_bank b ON a.dc_bank_id = b.dc_bank_id
            WHERE
                a.i_enable = 1
                AND a.i_delete = 2
                AND a.dc_creditor_id = ?
            ORDER BY a.i_main DESC";

    $arrParam = array();
    $arrParam[] = @$_REQUEST['dc_creditor_id'] ? $_REQUEST['dc_creditor_id'] : 0;
    $stmt = $db->QueryParam($sqlMain, $arrParam);
    if ($stmt) {
        $temp = array(
            "id" => 0,
            "c_name_full" => "- ไม่ระบุ -",
            "c_code" => "-",
            "c_name_bank_acc" => "-",
            "c_name_bank" => "-",
        );
        ${$root}[] = $temp;
        while ($row = $db->Fetch($stmt)) {
            $temp = array(
                "id" => $row["dc_bank_acc_creditor_id"],
                "c_name_full" => $row["c_name_full"],
                "c_code" => $row["c_code"],
                "c_name_bank_acc" => $row["c_name_bank_acc"],
                "c_name_bank" => $row["c_name_bank"],
            );
            ${$root}[] = $temp;
        }
    }
} else if ($_REQUEST["type"] == "booking_store") {
    $contractBookingCode = isset($_REQUEST["c_booking"]) ? trim($_REQUEST["c_booking"]) : "";
    if ($contractBookingCode !== "") {
        // เลือกใบกันใบที่ 2 จากสัญญา: ค้นด้วยเลขใบกันโดยตรง ไม่บังคับประเภทงบเดิม
        $con_cost = " AND dc_cost_id = ? AND a.i_year = ? AND a.c_code_ref = ? ";
    } else {
        // WF ปกติคงเงื่อนไขเดิม
        $con_cost = " AND dc_cost_id = ? AND a.i_year = ? AND a.dc_expense_budget_type_id = ? ";
    }

    $sqlMain = " SET NOCOUNT ON
                -- ✅ ตรวจสอบและลบตารางชั่วคราวหากมีอยู่
                IF OBJECT_ID('tempdb..#tmp_working') IS NOT NULL
                    DROP TABLE #tmp_working;

                -- ✅ สร้าง Temporary Table เพื่อเก็บข้อมูล
                SELECT
                    b.c_booking,
                    SUM(ISNULL(b.f_total, 0) - ISNULL(ret.f_return, 0)) AS f_total
                INTO #tmp_working
                FROM " . DB_NMU_EIS . "po_working_hdr a
                INNER JOIN " . DB_NMU_EIS . "po_working_dtl b ON a.po_working_hdr_id = b.po_working_hdr_id
                LEFT JOIN (
                    SELECT po_working_hdr_id, SUM(ISNULL(f_return, 0)) AS f_return
                    FROM " . DB_NMU_EIS . "po_return
                    WHERE i_enable = 1
                    GROUP BY po_working_hdr_id
                ) ret ON a.po_working_hdr_id = ret.po_working_hdr_id
                WHERE a.i_enable = 1
                AND b.c_booking IS NOT NULL
                GROUP BY b.c_booking;

                -- ✅ ดึงข้อมูลพร้อม JOIN Temporary Table
                SELECT
                    bg_budget_dtl_overlap_id,
                    i_year,
                    c_code_ref,
                    dc_expense_budget_type_id,
                    dc_cost_id,
                    f_overlap,
                    f_overlap_reserve,
                    f_overlap_reserve_income,
                    f_working,
                    f_overlap - f_overlap_reserve - f_overlap_reserve_income - f_working AS f_total,
                    dc_costTxt,
                    bg_expense_id,
                    (SELECT c_name FROM NMU_EIS.dbo.bg_expense WHERE bg_expense_id = a.bg_expense_id) AS bg_expense_name,
                    d_end_date
                FROM (
                    SELECT
                        ROW_NUMBER() OVER (ORDER BY i_year DESC, bg_budget_dtl_overlap_id DESC) AS row,
                        *
                    FROM (
                        SELECT
                            a.bg_budget_dtl_overlap_id,
                            a.c_code_ref,
                            a.bg_expense_id,
                            a.dc_expense_budget_type_id,
                            a.dc_cost_id,
                            (SELECT TOP 1 c_name FROM NMU_DATACENTER.dbo.dc_cost aa WHERE aa.dc_cost_id = a.dc_cost_id) AS dc_costTxt,
                            b.c_code,
                            b.c_name,
                            a.f_total AS f_overlap,
                            i_year,
                            -- ✅ ปรับปรุงการคำนวณค่ารวมจาก vw_bg_reserve_overlap
                            (SELECT ISNULL(SUM(ISNULL(f_amt, 0.00)), 0.00)
                            FROM " . DB_NMU_EIS . "vw_bg_reserve_overlap aa
                            WHERE aa.i_reserve = 2
                            AND a.c_code_ref = aa.c_code_overlap) AS f_overlap_reserve,

                            (SELECT ISNULL(SUM(ISNULL(f_amt, 0.00)), 0.00)
                            FROM " . DB_NMU_EIS . "vw_bg_reserve_overlap aa
                            WHERE aa.i_reserve = 3
                            AND ISNULL(aa.i_finish, 0) = 0
                            AND a.c_code_ref = aa.c_code_overlap) AS f_overlap_reserve_income,

                            (SELECT ISNULL(SUM(ISNULL(f_amt, 0.00)), 0.00)
                            FROM " . DB_NMU_EIS . "vw_bg_reserve_overlap aa
                            WHERE aa.i_reserve = 3
                            AND ISNULL(aa.i_finish, 0) = 1
                            AND a.c_code_ref = aa.c_code_overlap) AS f_overlap_reserve_finish,

                            -- ✅ ดึงค่าจาก Temporary Table
                            ISNULL((SELECT f_total FROM #tmp_working WHERE c_booking = a.c_code_ref), 0) AS f_working,
                            a.d_end_date
                        FROM " . DB_NMU_EIS . "vw_bg_budget_overlap a
                        LEFT JOIN " . DB_NMU_EIS . "bg_expense b ON a.bg_expense_id = b.bg_expense_id
                        WHERE 1 = 1
                            AND d_end_date >= ?
                            {$con_cost}
                    ) a
                   -- WHERE f_overlap - f_overlap_reserve_income - f_overlap_reserve - f_working > 0
                    WHERE f_overlap - f_overlap_reserve_income  - f_working > 0
                ) a;
                -- ✅ ลบ Temporary Table หลังใช้งานเสร็จ
                DROP TABLE #tmp_working;";
    $arrParam = ($contractBookingCode !== "") ? array(date("Y-m-d"), $_REQUEST["dc_cost_id"], $_REQUEST['i_yyyy_overlap'], $contractBookingCode) : array(date("Y-m-d"), $_REQUEST["dc_cost_id"], $_REQUEST['i_yyyy_overlap'], $_REQUEST['dc_expense_budget_type_id']);
    $stmt = $db->QueryParam($sqlMain, $arrParam);
    if ($stmt) {

        while ($row = $db->Fetch($stmt)) {
            $temp = array(
                "id" => $row["bg_budget_dtl_overlap_id"],
                "c_booking" => $row["c_code_ref"],
                "i_year" => intval($row["i_year"]),
                "dc_cost_id" => $row["dc_cost_id"],
                "bg_expense_id" => $row["bg_expense_id"],
                "dc_expense_budget_type_id" => $row["dc_expense_budget_type_id"],
                // ยอดคงเหลือของใบกัน (ใช้แสดงในรายการเลือกเลขที่ใบกันของหน้ายืนยันกันเหลื่อมก่อหนี้)
                "f_total" => floatval($row["f_total"]),
                "d_end_date" => $row["d_end_date"] instanceof DateTime ? $row["d_end_date"]->format("Y-m-d") : $row["d_end_date"],
            );
            ${$root}[] = $temp;
        }
    }
} else if ($_REQUEST["type"] == "overlap_by_contract") {
    // ใบกันที่ขอกันเหลื่อมมาจากสัญญานี้ (bg_overlap_hdr.po_id = sp_tor_contract_id) - ใช้เลือกให้อัตโนมัติในหน้ายืนยันกันเหลื่อมก่อหนี้
    $sqlMain = "SELECT DISTINCT d.c_code_ref, bh.i_year
                FROM " . DB_NMU_EIS . "bg_overlap_hdr h
                INNER JOIN " . DB_NMU_EIS . "bg_budget_dtl_overlap d ON d.bg_overlap_hdr_id = h.bg_overlap_hdr_id
                INNER JOIN " . DB_NMU_EIS . "bg_budget_hdr_overlap bh ON bh.bg_budget_hdr_overlap_id = d.bg_budget_hdr_overlap_id AND bh.i_enable = 1
                WHERE h.po_id = ? AND h.i_sys = 3
                  AND (? = 0 OR bh.dc_expense_budget_type_id = ?)
                ORDER BY bh.i_year DESC";
    // กรองตามแหล่งเงินที่หน่วยงานเลือก (dc_expense_budget_type_id) - ไม่กรองแล้วจะขึ้นใบกันของแหล่งอื่นให้เลือกผิด
    $fundId = intval($_REQUEST["dc_expense_budget_type_id"] ?? 0);
    $stmt = $db->QueryParam($sqlMain, array(intval($_REQUEST["po_id"] ?? 0), $fundId, $fundId));
    while ($stmt && ($row = $db->Fetch($stmt))) {
        ${$root}[] = array("c_booking" => $row["c_code_ref"], "i_year" => intval($row["i_year"]));
    }
} else if ($_REQUEST["type"] == "overlap_remain") {
    // เลขใบกัน + เงินคงเหลือ ใช้แสดงใน alert เมื่อ API จองเงินตอบ Not enough money (ค้นด้วยเลขใบกัน c_booking)
    $sqlMain = "SET NOCOUNT ON
                SELECT TOP 1
                    a.c_code_ref,
                    a.f_total AS f_overlap,
                    (SELECT ISNULL(SUM(ISNULL(f_amt, 0.00)), 0.00) FROM " . DB_NMU_EIS . "vw_bg_reserve_overlap aa
                     WHERE aa.i_reserve = 3 AND ISNULL(aa.i_finish, 0) = 0 AND aa.c_code_overlap = a.c_code_ref) AS f_reserve_income,
                    ISNULL((SELECT SUM(ISNULL(b.f_total, 0) - ISNULL(ret.f_return, 0))
                            FROM " . DB_NMU_EIS . "po_working_hdr h
                            INNER JOIN " . DB_NMU_EIS . "po_working_dtl b ON h.po_working_hdr_id = b.po_working_hdr_id
                            LEFT JOIN (SELECT po_working_hdr_id, SUM(ISNULL(f_return, 0)) AS f_return
                                       FROM " . DB_NMU_EIS . "po_return WHERE i_enable = 1
                                       GROUP BY po_working_hdr_id) ret ON h.po_working_hdr_id = ret.po_working_hdr_id
                            WHERE h.i_enable = 1 AND b.c_booking = a.c_code_ref), 0) AS f_working
                FROM " . DB_NMU_EIS . "vw_bg_budget_overlap a
                WHERE a.c_code_ref = ?";
    $stmt = $db->QueryParam($sqlMain, array(trim($_REQUEST["c_booking"])));
    if ($stmt) {
        while ($row = $db->Fetch($stmt)) {
            ${$root}[] = array(
                "c_booking" => $row["c_code_ref"],
                "f_overlap" => floatval($row["f_overlap"]),
                "f_used" => floatval($row["f_reserve_income"]) + floatval($row["f_working"]),
                "f_remain" => floatval($row["f_overlap"]) - floatval($row["f_reserve_income"]) - floatval($row["f_working"]),
            );
        }
    }
} else if ($_REQUEST["type"] == "dc_cost2") {
    $sqlMain = "
		SELECT * FROM " . DB_CENTER . "dc_cost
		WHERE i_last = 1 AND i_enable = 1 AND i_delete = 2
		ORDER BY c_code";
    $arrParam = array(STATUS_ENABLE, 1);
    $stmt = $db->QueryParam($sqlMain, $arrParam);
    if ($stmt) {

        if (@$_REQUEST["all"] == "all") {
            ${$root}[] = array(
                "id" => "0",
                "c_code" => "",
                "c_name" => "- เลือกทั้งหมด -"
            );
        }

        while ($row = $db->Fetch($stmt)) {
            $temp = array(
                "id" => "{$row["dc_cost_id"]}",
                "c_name" => $row["c_code"] . " : " . $row["c_name"]
            );
            ${$root}[] = $temp;
        }
    }
} else if ($_REQUEST["type"] == "dc_sub_cost") {
    $dc_cost_id = null;
    if (@$_REQUEST['dc_cost_id']) {
        $dc_cost_id = " AND dc_cost_id = " . sqlInt($_REQUEST['dc_cost_id'] ?? null);
    }

    $sqlMain = "
		SELECT * FROM " . DB_CENTER . "dc_sub_cost
		WHERE i_enable = 1  {$dc_cost_id}
        ORDER BY dc_sub_cost_id";
    $arrParam = array(STATUS_ENABLE, 1);
    $stmt = $db->QueryParam($sqlMain, $arrParam);
    if ($stmt) {

        if (@$_REQUEST["all"] == "all") {
            ${$root}[] = array(
                "id" => "0",
                "c_code" => "",
                "c_name" => "- เลือกทั้งหมด -"
            );
        }
        $temp = array(
            "id" => 0,
            "c_name" => "- ไม่ระบุ -",
        );
        ${$root}[] = $temp;
        while ($row = $db->Fetch($stmt)) {
            $temp = array(
                "id" => "{$row["dc_sub_cost_id"]}",
                "c_name" => $row["c_name_th"]
            );
            ${$root}[] = $temp;
        }
    }
} else if ($_REQUEST["type"] == "i_sys") {
    // $dc_cost_id = null;
    // if (@$_REQUEST['dc_cost_id']) {
    //     $dc_cost_id = " AND dc_cost_id = " . $_REQUEST['dc_cost_id'];
    // }

    $sqlMain = "SELECT * FROM " . DB_CENTER . "sys_system WHERE i_enable = 1 ORDER BY group_code, sys_system_id";
    $arrParam = array();
    $stmt = $db->QueryParam($sqlMain, $arrParam);

    if ($stmt) {
        while ($row = $db->Fetch($stmt)) {
            $temp = array(
                "id" => $row["sys_system_id"],
                "system_code" => $row["system_code"],
                "c_name" => $row["c_name"],
                "group_code" => $row["group_code"] // Important for filtering in JS
            );
            ${$root}[] = $temp;
        }
    }
} else if ($_REQUEST["type"] == "bg_budget_year") {
    $sqlMain = "
			SET NOCOUNT ON

        SELECT
            ROW_NUMBER() OVER (ORDER BY a.i_year_ad DESC) AS numrow
            ,a.bg_budget_year_id
        INTO #TemData
        FROM " . DB_NMU_EIS . "bg_budget_year a
        WHERE a.i_enable = 1
            {$con};

        SELECT
            a.numrow
			,b.bg_budget_year_id
			,b.i_year_ad
			,b.i_year_be
			,b.i_status
			,b.i_enable
			,b.c_log_status
        FROM #TemData a
		INNER JOIN " . DB_NMU_EIS . "bg_budget_year b ON a.bg_budget_year_id = b.bg_budget_year_id
        WHERE b.i_status = ? ;
        SELECT COUNT(*) AS rowCounts FROM #TemData;";

    // /******echo sql******/
    // $sql = (@$sqlMain) ? $sqlMain : $sql;
    // $arr = (@$arrParam) ? $arrParam : ((@$arrValue) ? $arrValue : array());
    // $sql = str_replace('?', '#-#', $sql);
    // foreach ($arr as $fld => $value) {
    //  $sql = preg_replace('/#-#/', "'" . $value . "'", $sql, 1);
    // }
    // echo $sql; exit;
    // /********************/
    $arrParam = array(STATUS_ENABLE);
//    echo $db->debugSql($sqlMain, $arrParam);
//    exit();
    $stmt = $db->QueryParam($sqlMain, $arrParam);
    if (sqlsrv_has_rows($stmt)) {
        while ($row = $db->Fetch($stmt)) {
            $temp = array(
                "no" => $row["numrow"],
                "id" => $row["bg_budget_year_id"],
                "i_year_ad" => $row["i_year_ad"],
                "i_year_be" => $row["i_year_be"],
                "i_status" => $row["i_status"],
                "i_enable" => $row["i_enable"],
                "c_log_status" => $row["c_log_status"],
            );

            ${$root}[] = $temp;
        }
    }

    $db->NextResult($stmt);
    $rowCounts = $db->Fetch($stmt);
} else if ($_REQUEST["type"] == "dc_unit_type") {
    $sqlMain = "select dc_unit_type_id,c_code,c_name,f_value,c_comment from " . DB_CENTER . "dc_unit_type WHERE 1=?";
    $arrParam = array(STATUS_ENABLE);
    $stmt = $db->QueryParam($sqlMain, $arrParam);
    if ($stmt) {
        $all = true;
        // if ($all == "all") {
        // 	${$root}[] = array(
        // 		"id"		=> 0,
        // 		"c_name"	=> "- เลือกโครงการ-"
        // 	);
        // }

        while ($row = $db->Fetch($stmt)) {
            $temp = array(
                "id" => $row["dc_unit_type_id"],
                "c_name" => $row["c_name"],
                "f_value" => $row["f_value"]
            );
            ${$root}[] = $temp;
        }
    }
} else if ($_REQUEST["type"] == "bg_project") {
    $sqlMain = "select bg_budget_item_project_id  as id
	,c_name
	,f_project
	FROM dbo.bg_budget_item_project WHERE 1=?";
    $arrParam = array(STATUS_ENABLE);
    $stmt = $db->QueryParam($sqlMain, $arrParam);
    if ($stmt) {
        $all = true;
        // if ($all == "all") {
        // 	${$root}[] = array(
        // 		"id"		=> 0,
        // 		"c_name"	=> "- เลือกโครงการ-"
        // 	);
        // }

        while ($row = $db->Fetch($stmt)) {
            $temp = array(
                "id" => $row["id"],
                "c_name" => $row["c_name"] . " วงเงิน(" . number_format($row["f_project"], 2) . ") บาท ",
                "f_project" => $row["f_project"]
            );
            ${$root}[] = $temp;
        }
    }
} else if ($_REQUEST["type"] == "po_user") {
    $sqlMain = "select a.dc_user_id,a.c_full_name from dbo.dc_user a
	inner join dbo.dc_user_menu b on b.dc_user_id=a.dc_user_id
	where b.dc_menu_id =(SELECT dc_menu_id FROM dc_menu where c_filelocation='po-RegPo')
	AND a.i_enable = ?
	group by a.dc_user_id,a.c_full_name
	ORDER BY a.c_full_name";
    $arrParam = array(STATUS_ENABLE);
    $stmt = $db->QueryParam($sqlMain, $arrParam);
    if ($stmt) {
        $all = true;
        if ($all == "all") {
            ${$root}[] = array(
                "id" => 0,
                "c_name" => "- เลือกผู้ทำรายการ-"
            );
        }

        while ($row = $db->Fetch($stmt)) {
            $temp = array(
                "id" => "{$row["dc_user_id"]}",
                "c_name" => "{$row["c_full_name"]}"
            );
            ${$root}[] = $temp;
        }
    }
} else if ($_REQUEST["type"] == "po_creditor_transfer") {
    $sqlMain = "SELECT * FROM dbo.po_creditor WHERE i_enable = ? ORDER BY c_name";
    $arrParam = array(STATUS_ENABLE);
    $stmt = $db->QueryParam($sqlMain, $arrParam);
    if ($stmt) {
        $all = false;
        if ($all == "all") {
            ${$root}[] = array(
                "id" => 0,
                "c_name" => "- กรุณาเลือก -"
            );
        }

        while ($row = $db->Fetch($stmt)) {
            $temp = array(
                "id" => "{$row["po_creditor_id"]}",
                "c_name" => "{$row["c_name"]}"
            );
            ${$root}[] = $temp;
        }
    }
} else if ($_REQUEST["type"] == "dc_creditor") {
    $sqlMain = "SELECT * FROM NMU.dbo.dc_creditor a WHERE a.i_enable = ? AND a.i_delete = 2 AND a.i_key = 1 ORDER BY c_name";
    $arrParam = array(STATUS_ENABLE);
    $stmt = $db->QueryParam($sqlMain, $arrParam);
    if ($stmt) {
        $all = false;
        if ($all == "all") {
            ${$root}[] = array(
                "id" => 0,
                "c_name" => "- กรุณาเลือก -"
            );
        }
        if (@$_REQUEST["all"] == "all_dc") {
            ${$root}[] = array(
                "id" => "0",
                // "i_bg_type" => "0",
                "c_name" => "- เลือกทั้งหมด -"
            );
        }
        // po_creditor_id
        while ($row = $db->Fetch($stmt)) {
            $temp = array(
                "id" => "{$row["dc_creditor_id"]}",
                "c_name" => "{$row["c_name"]}"
            );
            ${$root}[] = $temp;
        }
    }
} else if ($_REQUEST["type"] == "po_creditor") {
    $sqlMain = "SELECT * FROM dbo.po_creditor WHERE i_enable = ? ORDER BY c_name";
    $arrParam = array(STATUS_ENABLE);
    $stmt = $db->QueryParam($sqlMain, $arrParam);
    if ($stmt) {
        $all = false;
        if ($all == "all") {
            ${$root}[] = array(
                "id" => 0,
                "c_name" => "- กรุณาเลือก -"
            );
        }

        while ($row = $db->Fetch($stmt)) {
            $temp = array(
                "id" => "{$row["po_creditor_id"]}",
                "c_name" => "{$row["c_name"]}"
            );
            ${$root}[] = $temp;
        }
    }
} else if ($_REQUEST["type"] == "dc_expense_budget_type") {
    $budget_type = "";
    if (@$_REQUEST["c_dc_expense_budget_type_id"] > 0) {
        $budget_type = " and a.dc_expense_budget_type_id = " . sqlInt($_REQUEST["c_dc_expense_budget_type_id"] ?? null);
    }
    if (@$_REQUEST["c_dc_expense_budget_type2_id"] > 0) {
        $budget_type = " and a.dc_expense_budget_type_id in (" . sqlInt($_REQUEST["c_dc_expense_budget_type_id"] ?? null) . "," . sqlInt($_REQUEST["c_dc_expense_budget_type2_id"] ?? null) . ")";
    }
    if (@$_REQUEST["c_dc_expense_budget_type3_id"] > 0) {
        $budget_type = " and a.dc_expense_budget_type_id in (" . sqlInt($_REQUEST["c_dc_expense_budget_type_id"] ?? null) . "," . sqlInt($_REQUEST["c_dc_expense_budget_type2_id"] ?? null) . "," . sqlInt($_REQUEST["c_dc_expense_budget_type3_id"] ?? null) . ")";
    }

    $sqlMain = "SELECT a.dc_expense_budget_type_id,a.c_name ,isnull(a.i_bg_type,0) as i_bg_type "
            . "FROM " . DB_CENTER . "dc_expense_budget_type a "
            . "WHERE a.i_enable = ? AND a.i_delete = 2  and dc_expense_budget_type_id != 34"
            . $budget_type
            . "ORDER BY a.c_name";
    $arrParam = array(STATUS_ENABLE);
    $bgType = array(0 => "เงินรายทั่วไป", 1 => "เงินงวด");
    $stmt = $db->QueryParam($sqlMain, $arrParam);
    if ($stmt) {

        if (@$_REQUEST["all"] == "all") {
            ${$root}[] = array(
                "id" => "0",
                "i_bg_type" => "0",
                "c_name" => "- เลือกทั้งหมด -"
            );
        }

        while ($row = $db->Fetch($stmt)) {
            $temp = array(
                "id" => "{$row["dc_expense_budget_type_id"]}",
                "i_bg_type" => $row["i_bg_type"],
                "c_bg_type" => $bgType[$row["i_bg_type"]], //"{$row["i_bg_type"]}",
                "c_name" => "{$row["c_name"]}"
            );
            ${$root}[] = $temp;
        }
    }
} else if ($_REQUEST["type"] == "dc_expense_budget_type_cost") {
    if (@$_REQUEST['dc_cost_acc_id']) {
        $sql = "
		SET NOCOUNT ON
		DECLARE  @TEMP_SP_COST_TO_BG_TYPE TABLE (dc_expense_budget_type_id BIGINT);
		INSERT INTO @TEMP_SP_COST_TO_BG_TYPE EXEC " . DB_CENTER . "SP_COST_TO_BG_TYPE ?;
		SELECT ISNULL(STRING_AGG(CAST(dc_expense_budget_type_id AS VARCHAR), ','),0) FROM @TEMP_SP_COST_TO_BG_TYPE;
		";
        $comma = $db->GetDataBySQL($sql, array($_REQUEST['dc_cost_acc_id']));
        $con .= " AND a.dc_expense_budget_type_id in (" . $comma . ")";
    } else {
        if (@$_REQUEST["i_read"] < 4) {
            $sql = "
				SET NOCOUNT ON
				DECLARE @dc_cost_id_s VARCHAR(max) = '';
				DECLARE @TEMP_SP_USER_COST_SYS TABLE (dc_cost_id BIGINT);
				INSERT INTO @TEMP_SP_USER_COST_SYS EXEC " . DB_CENTER . "SP_USER_COST_SYS "
                    . (@$_SESSION["dc_center_user"] ?? "null") . ","
                    . (@$_SESSION['i_type_user'] ?? "null") . ","
                    . sqlInt($_REQUEST["i_read"] ?? 0) . ","
                    . (@$_REQUEST["c_code_sys"] ? "'" . sqlStr($_REQUEST["c_code_sys"] ?? null) . "'" : "null") . ";

				DECLARE  @TEMP_SP_COST_TO_BG_TYPE TABLE (dc_expense_budget_type_id BIGINT);
				SELECT @dc_cost_id_s = STRING_AGG(CAST(dc_cost_id AS VARCHAR), ',') FROM @TEMP_SP_USER_COST_SYS;
				INSERT INTO @TEMP_SP_COST_TO_BG_TYPE EXEC " . DB_CENTER . "SP_COST_TO_BG_TYPE @dc_cost_id_s;
				SELECT ISNULL(STRING_AGG(CAST(dc_expense_budget_type_id AS VARCHAR), ','),0) FROM @TEMP_SP_COST_TO_BG_TYPE;
			";
            $comma = $db->GetDataBySQL($sql, array($_SESSION["dc_cost_id"]));
            $con .= " AND a.dc_expense_budget_type_id in (" . $comma . ")";
        }
    }

    $sqlMain = "
		SET NOCOUNT ON
		SELECT a.*
		FROM  " . DB_CENTER . "dc_expense_budget_type a
		WHERE i_enable = ?
			{$con}
		ORDER BY c_name
	";
    $arrParam = array(STATUS_ENABLE);
    $bgType = array(0 => "เงินรายทั่วไป", 1 => "เงินงวด");
    $stmt = $db->QueryParam($sqlMain, $arrParam);
    if ($stmt) {

        if (@$_REQUEST["all"] == "all") {
            ${$root}[] = array(
                "id" => "0",
                "c_name" => "- เลือกทั้งหมด -"
            );
        }

        while ($row = $db->Fetch($stmt)) {
            $i_bg_type = (int) ($row["i_bg_type"] ?? 0);
            $temp = array(
                "id" => "{$row["dc_expense_budget_type_id"]}",
                "i_bg_type" => $i_bg_type,
                "c_bg_type" => $bgType[$i_bg_type] ?? "",
                "c_name" => "{$row["c_name"]}"
            );
            ${$root}[] = $temp;
        }
    }
} else if ($_REQUEST["type"] == "dc_expense_budget_type2") {

    $sqlMain = "SELECT * FROM " . DB_CENTER . "dc_expense_budget_type "
            . "WHERE i_enable = ? AND i_delete = 2 ORDER BY c_name";
    $arrParam = array(STATUS_ENABLE);
    $stmt = $db->QueryParam($sqlMain, $arrParam);
    if ($stmt) {


        ${$root}[] = array(
            "id" => "0",
            "c_name" => "- ไม่เลือก -"
        );

        while ($row = $db->Fetch($stmt)) {
            $temp = array(
                "id" => "{$row["dc_expense_budget_type_id"]}",
                "i_bg_type" => $row["i_bg_type"],
                "c_name" => "{$row["c_name"]}"
            );
            ${$root}[] = $temp;
        }
    }
} else if ($_REQUEST["type"] == "po_expense") {
    $po_expense = "";
    if (@$_REQUEST["po_expense_id"] > 0) {
        $po_expense = " and bg_expense_id = " . sqlInt($_REQUEST["po_expense_id"] ?? null);
    }
    $sqlMain = "SELECT * FROM " . DB_NMU_EIS . "bg_expense WHERE i_enable = ? AND i_level = 4  {$po_expense} ORDER BY c_code";
    $arrParam = array(STATUS_ENABLE);
    $stmt = $db->QueryParam($sqlMain, $arrParam);
    if ($stmt) {

        if (@$_REQUEST["all"] == "all") {
            ${$root}[] = array(
                "id" => "0",
                "c_name" => "- เลือกทั้งหมด -"
            );
        }

        while ($row = $db->Fetch($stmt)) {
            $temp = array(
                "id" => "{$row["bg_expense_id"]}",
                "c_name" => $row["c_code"] . " : " . $row["c_name"],
                "c_name_excel" => $row["c_name"]
            );
            ${$root}[] = $temp;
        }
    }
} else if ($_REQUEST["type"] == "project_expense_year") {
    $year = filter_var($_REQUEST['i_year'] ?? null, FILTER_VALIDATE_INT);
    if (!$year || $year < 1900 || $year > 2200) {
        http_response_code(400);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(array('success' => false, 'data' => array(), 'msg' => 'กรุณาระบุปีงบประมาณเป็น ค.ศ.'));
        exit;
    }
    $selectedExpenseId = intval($_REQUEST['selected_id'] ?? 0);
    $selectedOnly = ($_REQUEST['selected_only'] ?? '') === '1';
    $activeExpenseWhere = $selectedOnly ? 'bg_expense_id=? AND i_enable=1 AND i_last=1' : 'i_enable=1 AND i_last=1';
    $sqlMain = "SELECT a.bg_expense_id, a.c_code, ISNULL(b.c_name, a.c_name) AS c_name
        FROM (
            SELECT bg_expense_id,c_code,c_name FROM NMU_EIS.dbo.bg_expense
            WHERE {$activeExpenseWhere}
            UNION ALL
            SELECT bg_expense_id,c_code,c_name FROM NMU_EIS.dbo.bg_expense
            WHERE bg_expense_id=? AND (i_enable<>1 OR i_enable IS NULL OR i_last<>1 OR i_last IS NULL)
        ) a
        LEFT JOIN NMU_EIS.dbo.bg_down_temp_dc_expense b ON a.bg_expense_id = b.bg_expense_id
            AND b.i_step = 4 AND b.i_year = ?
        ORDER BY a.c_code";
    $expenseParams = $selectedOnly ? array($selectedExpenseId, $selectedExpenseId, $year) : array($selectedExpenseId, $year);
    $stmt = $db->QueryParam($sqlMain, $expenseParams);
    if ($stmt) {
        while ($row = $db->Fetch($stmt)) {
            $data[] = array('id' => (string)$row['bg_expense_id'], 'c_code' => $row['c_code'],
                'c_name' => $row['c_code'] . ' : ' . $row['c_name'], 'c_name_excel' => $row['c_name']);
        }
    }
} else if ($_REQUEST["type"] == "po_expense_expire") {
    $po_expense = "";
    if (@$_REQUEST["po_expense_id"] > 0) {
        $po_expense = " and bg_expense_id = " . sqlInt($_REQUEST["po_expense_id"] ?? null);
    }
    $sqlMain = "SELECT * FROM " . DB_NMU_EIS . "bg_expense WHERE i_enable = ? and isnull(i_expire,0) != 1 AND i_level = 4  {$po_expense} ORDER BY c_code";
    $arrParam = array(STATUS_ENABLE);
    $stmt = $db->QueryParam($sqlMain, $arrParam);
    if ($stmt) {

        if (@$_REQUEST["all"] == "all") {
            ${$root}[] = array(
                "id" => "0",
                "c_name" => "- เลือกทั้งหมด -"
            );
        }

        while ($row = $db->Fetch($stmt)) {
            $temp = array(
                "id" => "{$row["bg_expense_id"]}",
                "c_name" => $row["c_code"] . " : " . $row["c_name"],
                "c_name_excel" => $row["c_name"]
            );
            ${$root}[] = $temp;
        }
    }
} else if ($_REQUEST["type"] == "sp_event_type") {

    $sqlMain = "SELECT * FROM " . DB_NMU_ERP . "sp_type_event WHERE i_enable = ?  ORDER BY c_code";
    $arrParam = array(STATUS_ENABLE);
    $stmt = $db->QueryParam($sqlMain, $arrParam);
    if ($stmt) {

        if (@$_REQUEST["all"] == "all") {
            ${$root}[] = array(
                "id" => "0",
                "c_name" => "- เลือกทั้งหมด -"
            );
        }

        while ($row = $db->Fetch($stmt)) {
            $temp = array(
                "id" => "{$row["sp_type_event_id"]}",
                "c_name" => $row["c_name"],
                "c_name_excel" => $row["c_name"]
            );
            ${$root}[] = $temp;
        }
    }
} else if ($_REQUEST["type"] == "po_emp") {

    $sqlMain = "SELECT * FROM dbo.po_emp WHERE i_enable = ? AND i_delete = 2 ORDER BY c_name";
    $arrParam = array(STATUS_ENABLE);
    $stmt = $db->QueryParam($sqlMain, $arrParam);
    if ($stmt) {

        if (@$_REQUEST["all"] == "all") {
            ${$root}[] = array(
                "id" => "0",
                "c_name" => "- เลือกทั้งหมด -"
            );
        }

        while ($row = $db->Fetch($stmt)) {
            $temp = array(
                "id" => "{$row["po_emp_id"]}",
                "c_name" => $row["c_name"],
            );
            ${$root}[] = $temp;
        }
    }
} else if ($_REQUEST["type"] == "sp_emp") {

    $sqlMain = "SELECT * FROM dbo.sp_emp WHERE i_enable = ? and  dc_department_id > 0   ORDER BY c_name";
    $arrParam = array(STATUS_ENABLE);
    $stmt = $db->QueryParam($sqlMain, $arrParam);
    if ($stmt) {

        if (@$_REQUEST["all"] == "all") {
            ${$root}[] = array(
                "id" => "0",
                "c_name" => "- เลือกทั้งหมด -"
            );
        }

        while ($row = $db->Fetch($stmt)) {
            $temp = array(
                "id" => "{$row["sp_emp_id"]}",
                "c_name" => $row["c_name"],
            );
            ${$root}[] = $temp;
        }
    }
} else if ($_REQUEST["type"] == "tor_status_id") {

    $sqlMain = "SELECT * FROM dbo.sp_status_hdr WHERE i_enabled = ?   ORDER BY c_name";
    $arrParam = array(STATUS_ENABLE);
    $stmt = $db->QueryParam($sqlMain, $arrParam);
    if ($stmt) {

        if (@$_REQUEST["all"] == "all") {
            ${$root}[] = array(
                "id" => "0",
                "c_name" => "- เลือกทั้งหมด -"
            );
        }

        while ($row = $db->Fetch($stmt)) {
            $temp = array(
                "id" => "{$row["sp_status_hdr_id"]}",
                "c_code_name" => $row["c_code"] . " : " . $row["c_name"],
                "c_name" => $row["c_name"],
            );
            ${$root}[] = $temp;
        }
    }
} else if ($_REQUEST["type"] == "dc_department") {

    $sqlMain = "SELECT * FROM dbo.sp_department WHERE i_seq = ?  ORDER BY c_name";
    $arrParam = array(STATUS_ENABLE);
    $stmt = $db->QueryParam($sqlMain, $arrParam);
    if ($stmt) {

        if (@$_REQUEST["all"] == "all") {
            ${$root}[] = array(
                "id" => "0",
                "c_name" => "- เลือกทั้งหมด -"
            );
        }

        while ($row = $db->Fetch($stmt)) {
            $temp = array(
                "id" => "{$row["dc_department_id"]}",
                "c_name" => $row["c_name"],
            );
            ${$root}[] = $temp;
        }
    }
} else if ($_REQUEST["type"] == "sp_tor_victory") {

    $sqlMain = "SELECT * FROM dbo.sp_tor_victory WHERE sp_tor_id = ? and i_enabled = ? ORDER BY c_name";
    $arrParam = array($_REQUEST["id"], STATUS_ENABLE);
    $stmt = $db->QueryParam($sqlMain, $arrParam);
    if ($stmt) {
        if (@$_REQUEST["all"] == "all") {
            ${$root}[] = array(
                "id" => "0",
                "c_name" => "- เลือกทั้งหมด -"
            );
        }
        while ($row = $db->Fetch($stmt)) {
            $temp = array(
                "id" => "{$row["dc_creditor_id"]}",
                "dc_creditor_id" => "{$row["dc_creditor_id"]}",
                "sp_tor_id" => "{$row["sp_tor_id"]}",
                "c_name" => $row["c_name"],
            );
            ${$root}[] = $temp;
        }
    }
} else if ($_REQUEST["type"] == "po_user_permission") {

    $sqlMain = "
		SELECT * FROM dbo.dc_user a
			INNER JOIN dbo.po_user_permission b ON a.dc_user_id = b.dc_user_id AND b.i_approve = 1
		WHERE a.i_enable = ? AND a.i_delete = 2 ORDER BY a.c_full_name";
    $arrParam = array(STATUS_ENABLE);
    $stmt = $db->QueryParam($sqlMain, $arrParam);
    if ($stmt) {

        if (@$_REQUEST["all"] == "all") {
            ${$root}[] = array(
                "id" => "0",
                "c_name" => "- เลือกทั้งหมด -"
            );
        }

        while ($row = $db->Fetch($stmt)) {
            $temp = array(
                "id" => "{$row["dc_user_id"]}",
                "c_name" => $row["c_full_name"],
            );
            ${$root}[] = $temp;
        }
    }
} else if ($_REQUEST["type"] == "dc_creditor_st0007") {
    if ($_REQUEST["mode"] == "EDIT") {
        $con = 'OR a.dc_creditor_id =' . $_REQUEST["dc_creditor_id"];
    }

    $sqlMain = "
	 SET NOCOUNT ON
	 select a.dc_creditor_id, a.c_name
	 FROM NMU.dbo.dc_creditor a
	 full join sp_tor_victory b on a.dc_creditor_id = b.dc_creditor_id and b.sp_tor_id = ?
	 where (a.i_enable = 1 and i_enable =1 and b.dc_creditor_id is null) {$con}
	 order by a.c_name";
    $arrParam = array($_REQUEST["tor_id"]);
    // echo $sqlMain .'/*'; print_r($arrParam); echo '*/'; exit;
    $stmt = $db->QueryParam($sqlMain, $arrParam);
    if ($stmt) {

        while ($row = $db->Fetch($stmt)) {
            $temp = array(
                "id" => "{$row["dc_creditor_id"]}",
                "c_name" => $row["c_name"],
            );
            ${$root}[] = $temp;
        }
    }
}

echo json_encode(array("debug" => true, $root => ${$root}));
exit;
