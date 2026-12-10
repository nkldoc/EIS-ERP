<?php
// Read-only SQL regression. php tests/checking-overlap-list-db-test.php
// Requires local SQL Server/config; all queried tables are replaced with VALUES fixtures.
error_reporting(E_ERROR);
$_SERVER['SERVER_NAME']='localhost';
if (!function_exists('sqlsrv_connect') || !is_file('C:/xampp/htdocs/api-nmu/conf/config.php')) { echo "SKIP: local SQL Server configuration unavailable\n"; exit(2); }
require 'C:/xampp/htdocs/api-nmu/conf/config.php';
$conn=@sqlsrv_connect(DB_SERVER,array('Database'=>'NMU_ERP','UID'=>DB_USER,'PWD'=>DB_PASS,'CharacterSet'=>'UTF-8','LoginTimeout'=>5));
if (!$conn) { echo "SKIP: local SQL Server unavailable\n"; exit(2); }
$source=file_get_contents(__DIR__.'/../public/supplies/sp/tor/api/mnCheckingController.php');
$overlap2Column='chk.use_contract_overlap2';
$start=strpos($source,'        $sqlRows =',strpos($source,'case "listOverlapByContract"'));
$end=strpos($source,'        $rows = array();',$start);
eval(substr($source,$start,$end-$start));
$start=strpos($source,'        $sqlDiag =',strpos($source,'case "checkDoubleReserveOverlap"'));
$end=strpos($source,'        $res = sqlsrv_query',$start);
eval(substr($source,$start,$end-$start));
$fixtures="WITH fixture_check AS (
    SELECT x.*,CAST('2026-11-12' AS date) AS d_checking_date,CAST(340000 AS decimal(18,2)) AS f_total,
        7 AS sp_tor_contract_id,1 AS i_enabled,CAST(NULL AS int) AS bg_checking_money_id,0 AS i_overlap,2026 AS i_yyyy
    FROM (VALUES
        (1,1,'IR1','AP1','FIRST',2024,0,11,CAST(NULL AS int)),
        (2,2,'IR2','AP2','FIRST',2024,1,12,NULL),
        (3,3,'IR3','AP3',NULL,2024,1,13,NULL),
        (4,4,'IR4','AP4','SECOND',2025,NULL,14,NULL),
        (5,5,'IR5','AP5',NULL,2025,NULL,15,50)
    ) x(sp_check_period_hdr_id,sp_tor_hdr_period_id,c_arrive_code,c_code,c_overlap,i_yyyy_overlap,use_contract_overlap2,bg_reserve_overlap_id,po_working_hdr_id)
), fixture_contract AS (SELECT 7 AS sp_tor_contract_id,'SECOND' AS c_overlap2,'2568' AS i_yyyy_overlap2),
fixture_period AS (SELECT n AS sp_tor_hdr_period_id,n AS i_period FROM (VALUES(1),(2),(3),(4),(5)) x(n)),
fixture_money AS (SELECT CAST(NULL AS int) AS bg_reserve_money_id,0 AS i_enable,2025 AS i_year,3 AS i_reserve,0 AS i_finish,0 AS f_amt),
fixture_overlap AS (SELECT x.*,7 AS po_id,1 AS i_enable,1 AS i_sys,0 AS i_finish,CAST(340000 AS decimal(18,2)) AS f_amt FROM
    (VALUES(11,'FIRST',1,2024),(12,'SECOND',2,2025),(13,'SECOND',3,2025),(14,'SECOND',4,2025),(15,'SECOND',5,2025)) x(bg_reserve_overlap_id,c_code_overlap,chk_id,i_year)),
fixture_working AS (SELECT 50 AS po_working_hdr_id,1 AS i_enable),
fixture_working_dtl AS (SELECT 50 AS po_working_hdr_id,1 AS po_working_dtl_id,'D50' AS c_code,'SECOND' AS c_booking,2025 AS i_budget_year_overlap,2026 AS i_budget_year)
";
$replace=array('dbo.sp_check_period_hdr'=>'fixture_check','dbo.sp_tor_contract'=>'fixture_contract','dbo.sp_tor_hdr_period'=>'fixture_period',
    'NMU_EIS..bg_reserve_money'=>'fixture_money','NMU_EIS..bg_reserve_overlap'=>'fixture_overlap',
    'NMU_EIS..po_working_hdr'=>'fixture_working','NMU_EIS..po_working_dtl'=>'fixture_working_dtl');
$run=function($sql,$id)use($conn,$fixtures,$replace){
    $stmt=sqlsrv_query($conn,$fixtures.strtr($sql,$replace),array($id));
    if (!$stmt) throw new RuntimeException('Fixture SQL failed: '.json_encode(sqlsrv_errors(SQLSRV_ERR_ERRORS)));
    $rows=array();while($row=sqlsrv_fetch_array($stmt,SQLSRV_FETCH_ASSOC))$rows[$row['sp_check_period_hdr_id']]=$row;
    return $rows;
};
$rows=$run($sqlRows,7);
if(count($rows)!==5||$rows[1]['c_overlap']!=='FIRST')throw new RuntimeException('First inspection changed');
foreach(array(2,3,4,5)as$id)if($rows[$id]['c_overlap']!=='SECOND'||intval($rows[$id]['i_yyyy_overlap'])!==2025||intval($rows[$id]['no_overlap_row'])!==0)throw new RuntimeException('Incorrect second overlap/reservation: '.$id);
if(intval($rows[2]['need_fix_overlap'])!==0||intval($rows[2]['wd_pending'])!==0||intval($rows[5]['wd_pending'])!==1)throw new RuntimeException('Wrong status/year/withdrawal fallback');
$diag=$run($sqlDiag,2);
if($diag[2]['c_overlap']!=='SECOND'||intval($diag[2]['ro_year'])!==2025||intval($diag[2]['need_fix_overlap'])!==0)throw new RuntimeException('Diagnostic does not match displayed selection');
echo "PASS: actual list/diagnostic SQL selects second contract code/year despite stale or empty inspection code, matches reservations, preserves first/legacy/withdrawal cases\n";
