<?php
include("../../conf/config.php");
include("../../lib/database/DatabaseServer.php");
include("../../lib/date/i_date.class.php");

require_once __DIR__ . "/ProcurementYearlyStatusFilter.php";
require_once __DIR__ . '/ProcurementReportStatus.php';
require_once __DIR__ . '/ProcurementWorklineFilter.php';

$db = new DatabaseServer();
$date = new i_date();

$root = "data";
$data = array();
$con = null;

function List_QueryParam()
{
	global $db, $date, $root, $data, $con, $arr_status;
	$totalCount = 0;
	$type = $_REQUEST["type"] ?? 0;
	$start = $_REQUEST["start"] ?? 0;
	$i_tor_type = $_REQUEST["chart"] ?? 0;
	// $year_en = ($_REQUEST["year_en"] > 0) ?   " AND  a.i_pr_year =  {$_REQUEST["year_en"]}" : '';

	$detailMap = [];
	$where = "";
    $scopeParams=array();
	// if ($_REQUEST["col"] == "income_check") {
	// } else if ($_REQUEST["col"] == "bkk_check") {
	// } else if ($_REQUEST["col"] == "gov_check") {
	// } else if ($_REQUEST["col"] == "Savings_check") {

	// 	// } else if ($_REQUEST["col"] == "dc_expense_budget_type_id") {
	// 	// $where    .= " AND a.dc_expense_budget_type_id LIKE '%" . $_REQUEST["dc_expense_budget_type_id"] . "%' ";
	// 	// --and a.dc_expense_budget_type_id = 49
	// } else {
	// }
	// if (@$_REQUEST["dc_expense_budget_type_id"] > 0) {
	// 	if (in_array($_REQUEST["dc_expense_budget_type_id"], [4, 5])) {
	// 		$where    .= " and a.i_pr_type = 2 ";
	// 	} else {
	// 		$where    .= " and a.i_pr_type = 1";
	// 	}
	// 	$where    .= " AND a.dc_expense_budget_type_id LIKE '%" . $_REQUEST["dc_expense_budget_type_id"] . "%' ";
	// }
	// if (@$_REQUEST["bg_expense_id"] > 0) {
	// 	$where    .= " AND a.bg_expense_id LIKE '%" . $_REQUEST["bg_expense_id"] . "%' ";
	// }
	// if (@$_REQUEST["year_en"] > 0) {
	// 	$where    .= " AND a.i_year LIKE '%" . $_REQUEST["year_en"] . "%' ";
	// }
	$typeCondition = " AND a.i_type_bg = 1 AND a.i_enabled=1 ";
	if (@$_REQUEST["Performance_Summary"] == 1) {
        $psYear = (int)($_REQUEST['yearEn'] ?? 0);
        if (!$psYear) { $psYear = (int)($_REQUEST['year'] ?? 0) - 543 + ((int)($_REQUEST['month'] ?? 0)>=10 ? 1 : 0); }
        $psMonth = (int)($_REQUEST['month'] ?? 0);
        $monthExpression = "CASE WHEN b.c_code LIKE 'PR%' AND TRY_CONVERT(INT,SUBSTRING(b.c_code,7,2)) BETWEEN 1 AND 12 THEN TRY_CONVERT(INT,SUBSTRING(b.c_code,7,2)) ELSE MONTH(b.d_tor_date) END";
        $yearExpression = "TRY_CONVERT(INT,SUBSTRING(b.c_code,3,4)) + CASE WHEN TRY_CONVERT(INT,SUBSTRING(b.c_code,7,2))>=10 THEN 1 ELSE 0 END";
        if (($_REQUEST['all_summary_years'] ?? '') === '1') {
            $where .= " AND " . $yearExpression . " >=2566";
        } else {
            $where .= " AND " . $yearExpression . " = " . ($psYear < 2500 ? $psYear + 543 : $psYear);
        }
        if (isset($_REQUEST['fiscal_months'])) {
            $fiscalMonths = array_filter(explode(',', (string)$_REQUEST['fiscal_months']), function($value) {
                return ctype_digit($value) && intval($value)>=1 && intval($value)<=12;
            });
            $docMonths = array_unique(array_map(function($value) { $m=intval($value); return $m<=3 ? $m+9 : $m-3; }, $fiscalMonths));
            $where .= $docMonths ? ' AND ('.$monthExpression.') IN ('.implode(',', $docMonths).')' : ' AND 1=0';
        } elseif (($_REQUEST['all_months'] ?? '') !== '1') {
            $where .= $psMonth === 0 ? " AND (" . $monthExpression . ") IS NULL" : " AND (" . $monthExpression . ") = " . $psMonth;
        }
        require_once __DIR__ . "/ProcurementReportScope.php";
        $where .= " AND " . procurementReportScope("b");
        $where .= procurementYearlyStatusCondition("b");
        try {$where.=procurementWorklineCondition('b',$scopeParams);}catch(InvalidArgumentException $e){http_response_code(400);return json_encode(array('success'=>false,'data'=>array(),'msg'=>'Invalid workline'));}
        $typeCondition = "";
	}
	$sqlMain = "SET NOCOUNT ON 
						select 
						-- *
						 1 as  i_sys
						, a.tor_id as pr_id
						,a.f_total_amt as f_amt 
						,a.po_expense_id as bg_expense_id
						,a.dc_expense_budget_type_id
						,(select c_name from " . DB_NMU_EIS . "bg_expense where bg_expense_id = a.po_expense_id) as bg_expense
						,(select c_name from " . DB_CENTER . "dc_expense_budget_type where dc_expense_budget_type_id = a.dc_expense_budget_type_id) as dc_expense_budget_type
						,a.dc_cost_id
						,(select c_name from " . DB_CENTER . "dc_cost where dc_cost_id =   b.dc_cost_id) as dc_cost
						,(select c_name from " . DB_CENTER . "dc_cost where dc_cost_id =   b.dc_cost2_id) as dc_cost_id2
						,(select c_name from " . DB_NMU_ERP . "sp_emp where sp_emp_id = b.sp_emp_id ) as sp_emp 
    					,(select c_name from " . DB_NMU_ERP . "sp_status_hdr where sp_status_hdr_id = b.tor_status_id ) as sp_status_hdr
    					,(select c_name from " . DB_NMU_ERP . "sp_department where dc_department_id = b.dc_department_id ) as dc_department
                        ,ISNULL(b.dc_department_id,0) AS workline_id
                        ,ISNULL(b.tor_type_id,0) AS method_id
                        ,ISNULL((SELECT TOP 1 ts.c_name FROM NMU_ERP.dbo.sp_type_status ts WHERE ts.sp_type_status_id=b.tor_type_id),N'ไม่ระบุวิธีดำเนินงาน') AS method_name
                        ,(SELECT TOP 1 head.c_name FROM NMU_ERP.dbo.sp_emp head
                          WHERE head.dc_department_id=b.dc_department_id AND head.i_enable=1 AND head.i_level IN(1,2)
                          ORDER BY CASE WHEN head.i_level=2 THEN 0 ELSE 1 END,head.sp_emp_id DESC) AS workline_head

						,b.c_name
						,b.c_code
						,b.i_type_bg
                        ,b.i_enabled
						,con.c_code AS contract_code
						from sp_Tor a
						inner join NMU_ERP..sp_Tor b on a.tor_id = b.tor_id 
                        OUTER APPLY (SELECT TOP 1 c.c_code FROM NMU_ERP.dbo.sp_tor_contract c
                            WHERE c.sp_tor_id=b.tor_id AND c.i_enabled=1
                            ORDER BY c.sp_tor_contract_id DESC) con
						where 1 = 1 

						{$typeCondition}
						{$where}   

";
	$stmt = $db->QueryParam($sqlMain, $scopeParams);
	// /******echo sql******/
	// $sql = (@$sqlMain) ? $sqlMain : $sql;
	// $arr = (@$arrParam) ? $arrParam : ((@$arrValue) ? $arrValue : array());

	// $sql = str_replace('?', '#-#', $sql);
	// foreach ($arr as $fld => $value) {
	//  $sql = preg_replace('/#-#/', "'" . $value . "'", $sql, 1);
	// }
	// echo $sql; exit;
	// /********************/
	if ($stmt) {
		$no = 0;
		$f_total_amt = 0;
		$po_working_hdr_status = 0;
		while ($row = $db->Fetch($stmt)) {
			$sp_tor_id = $row['pr_id'];
			$f_amt = 0;
			$temp = array(
				"i_type"                            => 1,
				"no"                                => ++$no,
				"tor_id"                            => $sp_tor_id,
				"sp_tor_id"                         => $row["pr_id"],
				"c_code"                            => $row["c_code"],
				"c_name"                            => $row["c_name"],
                "i_type_bg"                         => intval($row["i_type_bg"]),
                "i_enabled"                         => intval($row["i_enabled"]),
                "contract_code"                     => $row["contract_code"],
				// "tor_type"                          => $row["tor_type"],
				"sp_emp"                         => $row["sp_emp"],
				"sp_status_hdr"                       => procurementReportStatus($row["sp_status_hdr"]),
				"dc_department"                       => $row["dc_department"],
                "workline_id"                         => intval($row['workline_id']),
                "method_id"                           => intval($row['method_id']),
                "method_name"                         => $row['method_name'],
                "workline_head"                       => $row['workline_head'],
				"dc_cost"                           => $row["dc_cost"],
				"dc_cost_id2"                       => $row["dc_cost_id2"],
				"bg_expense"                        => $row["bg_expense"],
				"bg_expense_id"                     => $row["bg_expense_id"],
				"dc_expense_budget_type_id"         => $row["dc_expense_budget_type_id"],
				"dc_expense_budget_type"            => $row["dc_expense_budget_type"],
				// "i_product_type"                    => $i_product_type,
				// "i_purchase"                        => $i_purchase,
				// "i_type_contract"                   => $i_type_contract,
				// "po_code"                           => $row["po_code"],
				// "c_code"                            => $row["c_code"],
				// "c_name"                            => $row["c_name"],
				"f_amt"                             => (float) $row["f_amt"],
				// "f_amt"                             => $row["f_amt"] ?? 0,
				// "i_pr_year"                         => $row["i_pr_year"],
				// "i_enabled"                         => $row["i_enabled"],
				// "i_type_bg"                         => $row["i_type_bg"],
				// "index_receive"                     => $row["index_receive"],
				// "d_doc_ref"                         => $row["d_doc_ref"],
				// "po_working_hdr_status"             => $po_working_hdr_status,
				// "po_working_hdr_status_int"         => $row["po_working_hdr_status"],
				// "pwi_050d_doc_date"                 => $row["pwi_050d_doc_date"],

				"children"                          => isset(
					$detailMap[$sp_tor_id]

				) ? $detailMap[$sp_tor_id] : [],
			);
			${$root}[]	= $temp;
			$f_amt += $row["f_amt"];
		}
	}

    if (($_REQUEST['Performance_Summary'] ?? '') == 1) {
        require_once __DIR__ . '/ProcurementDocuments.php';
        require_once __DIR__ . '/ProcurementYearlyItems.php';
        ${$root} = procurementYearlyItemsEnrich(${$root}, function ($sql, $params) use ($db) {
            $stmt = $db->QueryParam($sql, $params);
            $result = array();
            while ($row = $db->Fetch($stmt)) $result[] = $row;
            return $result;
        });
        ${$root} = procurementDocumentsEnrich(${$root}, function ($sql, $params) use ($db) {
            $stmt = $db->QueryParam($sql, $params);
            $result = array();
            while ($row = $db->Fetch($stmt)) $result[] = $row;
            return $result;
        });
    }
    $totalCount=count(${$root});
	return json_encode(array("debug" => true, "totalCount" => $totalCount, $root => ${$root}));
}
