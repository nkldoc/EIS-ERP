<?php
include("../../conf/config.php");
include("../../lib/database/DatabaseServer.php");
include("../../lib/date/i_date.class.php");

require_once __DIR__ . "/ProcurementYearlyStatusFilter.php";

require_once __DIR__ . '/ProcurementReportScope.php';
require_once __DIR__ . '/ProcurementWorklineFilter.php';
if (session_status() === PHP_SESSION_ACTIVE) session_write_close();
$db = new DatabaseServer();
$date = new i_date();

$root = "data";
$data = array();
$con = null;

function List_QueryParam()
{
	global $db, $date, $root, $data, $con, $arr_status;
	$statusCondition = procurementYearlyStatusCondition("s");
    $population = procurementReportScope("s");
    $worklineParams=array();
    try {$worklineCondition=procurementWorklineCondition('s',$worklineParams);}catch(InvalidArgumentException $e){http_response_code(400);echo json_encode(array('success'=>false,'message'=>'Invalid workline'));return;}
	// Same active-document population and stored fiscal year as the overview.
	$sqlMain = "SET NOCOUNT ON;
        ;WITH pr AS (
            SELECT TRY_CONVERT(INT,SUBSTRING(s.c_code,3,4)) + CASE WHEN TRY_CONVERT(INT,SUBSTRING(s.c_code,7,2))>=10 THEN 1 ELSE 0 END AS year_th,
                CASE WHEN c_code LIKE 'PR%' AND TRY_CONVERT(INT,SUBSTRING(c_code,7,2)) BETWEEN 1 AND 12
                    THEN TRY_CONVERT(INT,SUBSTRING(c_code,7,2)) ELSE MONTH(d_tor_date) END AS doc_month
            FROM NMU_ERP.dbo.sp_Tor s WHERE {$population} {$statusCondition} {$worklineCondition}
        ), monthly AS (
            SELECT year_th, CASE WHEN doc_month>=10 THEN doc_month-9 WHEN doc_month>=1 THEN doc_month+3 ELSE 0 END AS month_no,
                COUNT(*) AS total_pr
            FROM pr WHERE year_th>=2566
            GROUP BY year_th, CASE WHEN doc_month>=10 THEN doc_month-9 WHEN doc_month>=1 THEN doc_month+3 ELSE 0 END
        )
        SELECT year_th,month_no,total_pr,
            SUM(total_pr) OVER(PARTITION BY year_th ORDER BY CASE WHEN month_no=0 THEN 13 ELSE month_no END ROWS UNBOUNDED PRECEDING) AS cumulative_total
        FROM monthly ORDER BY year_th,CASE WHEN month_no=0 THEN 13 ELSE month_no END";
	$i = 0;
	$stmt = $db->QueryParam($sqlMain, $worklineParams);

	if ($stmt) {
		$i = 0;
		while ($row = $db->Fetch($stmt)) {
			$rowsBudget = array(
				"no"                => ++$i,
				"year_th"           => $row["year_th"],
				"year_en"    		=> intVal($row["year_th"]) - 543,
				"month_no"          => $row["month_no"],
				"total_pr"    		=> intVal($row["total_pr"]),
				"cumulative_total"  => intVal($row["cumulative_total"])
			);
			${$root}[] = $rowsBudget;
		}
	}
	// Funding amounts use exactly the same active documents and fiscal/month rules.
	$fundSql = "WITH pr AS (
        SELECT TRY_CONVERT(INT,SUBSTRING(s.c_code,3,4)) + CASE WHEN TRY_CONVERT(INT,SUBSTRING(s.c_code,7,2))>=10 THEN 1 ELSE 0 END AS year_th,
            CASE WHEN s.c_code LIKE 'PR%' AND TRY_CONVERT(INT,SUBSTRING(s.c_code,7,2)) BETWEEN 1 AND 12 THEN TRY_CONVERT(INT,SUBSTRING(s.c_code,7,2)) ELSE MONTH(s.d_tor_date) END AS doc_month,
            ISNULL(s.f_total_amt,0) AS amount,
            ISNULL((SELECT TOP 1 bt.c_name FROM NMU_DATACENTER.dbo.dc_expense_budget_type bt WHERE bt.dc_expense_budget_type_id=s.dc_expense_budget_type_id),N'ไม่ระบุแหล่งเงิน') AS fund_source
        FROM NMU_ERP.dbo.sp_Tor s WHERE {$population} {$statusCondition} {$worklineCondition}
    ) SELECT year_th, CASE WHEN doc_month>=10 THEN doc_month-9 WHEN doc_month>=1 THEN doc_month+3 ELSE 0 END AS month_no,
        fund_source,SUM(amount) AS amount
    FROM pr WHERE year_th>=2566
    GROUP BY year_th,CASE WHEN doc_month>=10 THEN doc_month-9 WHEN doc_month>=1 THEN doc_month+3 ELSE 0 END,fund_source";
	$fundStmt = $db->QueryParam($fundSql, $worklineParams);
	$funds = array();
	if (!$fundStmt) {
		http_response_code(500);
		echo json_encode(array('success'=>false,'message'=>'Cannot load funding amounts'));
		return;
	}
	while ($fundRow = $db->Fetch($fundStmt)) {
		$fundRow['amount'] = floatval($fundRow['amount']);
		$funds[] = $fundRow;
	}
	$statusTotals = array();
	$statusExpression = procurementYearlyStatusExpression('s');
	$totalsSql = "WITH pr AS (SELECT {$statusExpression} AS assignment_status,
        TRY_CONVERT(INT,SUBSTRING(s.c_code,3,4)) + CASE WHEN TRY_CONVERT(INT,SUBSTRING(s.c_code,7,2))>=10 THEN 1 ELSE 0 END AS year_th,
        CASE WHEN c_code LIKE 'PR%' AND TRY_CONVERT(INT,SUBSTRING(c_code,7,2)) BETWEEN 1 AND 12 THEN TRY_CONVERT(INT,SUBSTRING(c_code,7,2)) ELSE MONTH(d_tor_date) END AS doc_month
        FROM NMU_ERP.dbo.sp_Tor s WHERE {$population} {$worklineCondition}
        ) SELECT assignment_status,year_th,CASE WHEN doc_month>=10 THEN doc_month-9 WHEN doc_month>=1 THEN doc_month+3 ELSE 0 END AS month_no,COUNT(*) AS total_pr
        FROM pr WHERE year_th>=2566 GROUP BY assignment_status,year_th,doc_month";
	$totalsStmt = $db->QueryParam($totalsSql, $worklineParams);
	if (!$totalsStmt) {
		http_response_code(500);
		echo json_encode(array('success'=>false,'message'=>'Cannot load status totals'));
		return;
	}
	while ($row = $db->Fetch($totalsStmt)) $statusTotals[] = $row;
    $worklines=array();
    $lineStmt=$db->QueryParam("SELECT dc_department_id AS id,c_name AS label FROM NMU_ERP.dbo.sp_department ORDER BY dc_department_id",array());
    while($row=$db->Fetch($lineStmt))$worklines[]=$row;
	echo json_encode(array(
		"debug"                 => true,
		$root					=> ${$root},

		"totalCount"            => $i,
		"funds"                 => $funds,
		"status_totals"         => $statusTotals,
        "worklines"             => $worklines,
	));
}
$fn = $_GET['fn'] ?? '';
if ($fn === 'List_QueryParam') {
	List_QueryParam(); // run แล้ว exit ข้างใน
} else {
	echo json_encode(['success' => false, 'message' => 'invalid fn']);
}
