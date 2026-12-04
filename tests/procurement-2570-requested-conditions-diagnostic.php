<?php
// Read-only: compare the requested conditions with the dashboard's year rules.
$_SERVER['SERVER_NAME']='localhost';
ob_start(); require 'C:/xampp/htdocs/api-nmu/conf/config.php'; ob_end_clean();
$conn=@sqlsrv_connect(DB_SERVER,array('Database'=>'NMU_ERP','UID'=>DB_USER,'PWD'=>DB_PASS,'CharacterSet'=>'UTF-8','LoginTimeout'=>5));
if (!$conn) throw new RuntimeException('Database unavailable');
require __DIR__.'/../public/supplies/bi/api/ProcurementReportScope.php';
function requestedQuery($sql) {
    global $conn;
    $stmt=sqlsrv_query($conn,$sql,array(),array('QueryTimeout'=>30));
    if (!$stmt) throw new RuntimeException(json_encode(sqlsrv_errors()));
    $rows=array(); while($r=sqlsrv_fetch_array($stmt,SQLSRV_FETCH_ASSOC)) $rows[]=$r;
    return $rows;
}
$scope=procurementReportScope('s');
$continuing="ISNULL(s.i_type_bg,0) IN(2,3,8)
 OR EXISTS(SELECT 1 FROM dbo.sp_tor root WHERE root.tor_id=TRY_CONVERT(INT,s.i_parent) AND root.i_type_bg IN(2,3,8))
 OR EXISTS(SELECT 1 FROM dbo.sp_tor root WHERE root.tor_id=s.parent_id AND root.i_type_bg IN(2,3,8))";
$base="WITH base AS (SELECT s.*,
 CASE WHEN ($continuing) THEN 1 ELSE 0 END AS continuing,
 CASE WHEN ISNULL(s.i_is_notor,0)<>0 OR s.i_type_bg=10 THEN 1 ELSE 0 END AS no_tor,
 CASE WHEN $scope THEN 1 ELSE 0 END AS dashboard_scope
 FROM dbo.sp_tor s WHERE s.i_enabled=1 AND s.i_yyyy=2027) ";
$summary=requestedQuery($base."SELECT COUNT(*) AS stored_year_active,
 SUM(continuing) AS continuing_main_and_children,
 SUM(CASE WHEN continuing=0 AND no_tor=0 THEN 1 ELSE 0 END) AS requested_flags_only,
 SUM(CASE WHEN continuing=0 AND no_tor=0 AND ISNULL(i_type_bg,0)<>12 THEN 1 ELSE 0 END) AS also_exclude_prior_year_type,
 SUM(dashboard_scope) AS current_dashboard_scope,
 SUM(CASE WHEN continuing=0 AND dashboard_scope=1 THEN 1 ELSE 0 END) AS requested_current_year_pr FROM base");
$excluded=requestedQuery($base."SELECT tor_id,c_code,i_type_bg,i_parent,c_name FROM base WHERE dashboard_scope=1 AND continuing=1");
$eligible=$base." , eligible AS (SELECT * FROM base WHERE dashboard_scope=1 AND continuing=0) ";
$periodKey=procurementReportPeriodKey('p');
$counts=requestedQuery($eligible."SELECT (SELECT COUNT(*) FROM eligible) AS pr_total,
 (SELECT COUNT(*) FROM eligible s JOIN dbo.sp_tor_contract c ON c.sp_tor_id=s.tor_id WHERE c.i_enabled=1 AND ISNULL(c.i_notor,0)=0) AS contracts_with_tor,
 COUNT(*) AS active_period_rows,COUNT(DISTINCT CONCAT(c.sp_tor_contract_id,':',{$periodKey})) AS logical_periods,
 COUNT(DISTINCT c.sp_tor_contract_id) AS contracts_with_periods,COUNT(DISTINCT s.tor_id) AS prs_with_periods
 FROM eligible s JOIN dbo.sp_tor_contract c ON c.sp_tor_id=s.tor_id AND c.i_enabled=1 AND ISNULL(c.i_notor,0)=0
 JOIN dbo.sp_tor_hdr_period p ON p.sp_tor_contract_id=c.sp_tor_contract_id AND p.i_enabled=1");
$breakdown=requestedQuery($eligible."SELECT i_type_bg,COUNT(*) AS pr_total FROM eligible GROUP BY i_type_bg ORDER BY i_type_bg");
echo json_encode(array('summary'=>$summary,'continuing_still_in_dashboard'=>$excluded,'requested_result'=>$counts,'types'=>$breakdown),JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE),"\n";
