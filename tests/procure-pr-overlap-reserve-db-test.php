<?php
// SQL Server integration using connection-local temporary fixtures only; no live records changed.
error_reporting(E_ERROR);
$_SERVER['SERVER_NAME']='localhost';
if (!function_exists('sqlsrv_connect') || !is_file('C:/xampp/htdocs/api-nmu/conf/config.php')) {echo "SKIP: local configuration unavailable\n";exit(2);}
ob_start();require 'C:/xampp/htdocs/api-nmu/conf/config.php';ob_end_clean();
if (!defined('DB_NMU_EIS')) define('DB_NMU_EIS','NMU_EIS.dbo.');
if (!defined('I_SYS')) define('I_SYS',3);
require __DIR__.'/../public/procure/sp/tor/api/prOverlapDatabase.php';
require __DIR__.'/../public/procure/sp/tor/api/prOverlapReservation.php';
class FixturePrOverlapDb extends PrOverlapDatabase {
    function __construct($connection){$this->conn=$connection;}
    function QueryParam($sql,$params){
        if(strpos($sql,'vw_bg_budget_overlap')!==false) return parent::QueryParam("SELECT 10 AS id,'DOC' AS c_code_ref,2026 AS i_year,97 AS dc_cost_id,23000 AS f_remain",array());
        return parent::QueryParam(str_replace(array('dbo.sp_tor',DB_NMU_EIS.'bg_reserve_overlap'),array('#pr','#reservation'),$sql),$params);
    }
}
$conn=@sqlsrv_connect(DB_SERVER,array('Database'=>'NMU_ERP','UID'=>DB_USER,'PWD'=>DB_PASS,'CharacterSet'=>'UTF-8','LoginTimeout'=>5));
if(!$conn){echo "SKIP: database unavailable\n";exit(2);}
// Compile both real PR reads against the deployed schema without touching a real PR.
$schemaDb=new class($conn) extends PrOverlapDatabase {
    function __construct($connection){$this->conn=$connection;}
    function __destruct(){}
};
foreach(array('reserve','selection') as $action) {
    try {
        if($action==='reserve') prOverlapReserve($schemaDb,array('user_id'=>1,'dc_cost_id'=>97),-1);
        else prOverlapSaveSelection($schemaDb,array('user_id'=>1,'dc_cost_id'=>97),-1,10);
        throw new RuntimeException('Expected missing PR');
    } catch(DomainException $e) {}
}
echo "PASS: real PR selection/reservation SQL compiles against deployed schema (read-only)\n";
$setup="CREATE TABLE #pr(tor_id int,i_type_bg int,i_overlap int,c_overlap varchar(100),i_yyyy_overlap int,dc_cost2_id int,
 f_total_amt decimal(18,2),i_pr_type1 int,dc_expense_budget_type_id int,po_expense_id int,
 i_enabled int,dc_user_update_id int,dc_user_update_cost_id int,d_update datetime);
 INSERT #pr VALUES(6,4,1,'DOC',2026,97,100,1,4,127,1,NULL,NULL,NULL);
 SELECT TOP 0 * INTO #reservation FROM NMU_EIS.dbo.bg_reserve_overlap;";
$st=sqlsrv_query($conn,$setup);if(!$st)throw new RuntimeException('Fixture setup failed');
while(sqlsrv_next_result($st)){}sqlsrv_free_stmt($st);
$db=new FixturePrOverlapDb($conn);
try {
 $doc=prOverlapSaveSelectionTransaction($db,array('user_id'=>1,'dc_cost_id'=>97),6,10);
 $selection=$db->GetDataBySQL('SELECT c_overlap,i_overlap FROM #pr WHERE tor_id=6',array());
 if($selection['c_overlap']!=='DOC' || (int)$selection['i_overlap']!==1)throw new RuntimeException('Selection save failed');
 $count=$db->GetDataBySQL('SELECT COUNT(*) FROM #reservation',array());
 if((int)$count!==0)throw new RuntimeException('Selection save must not reserve funds');
 $id=prOverlapReserveTransaction($db,array('user_id'=>1,'dc_cost_id'=>97),6);
 $result=$db->GetDataBySQL('SELECT p.i_overlap,r.bg_reserve_overlap_id FROM #pr p JOIN #reservation r ON r.pr_id=p.tor_id WHERE p.tor_id=6',array());
 if((int)$result['i_overlap']!==2 || (int)$result['bg_reserve_overlap_id']!==(int)$id)throw new RuntimeException('Fixture reservation was not linked');
 try {$db->QueryParam('SELECT non_existing_column FROM #pr',array());throw new LogicException('Expected SQL rejection');}
 catch(RuntimeException $e) {if($e->getMessage()!=='Overlap database query failed')throw $e;}
 echo "PASS: real SQL Server fixtures without PR reservation column; selection, reservation link and caught SQL error\n";
} catch(Exception $e){echo 'FAIL: '.$e->getMessage()."\n";foreach(sqlsrv_errors(SQLSRV_ERR_ERRORS) ?: array() as $err)echo $err['code'].': '.$err['message']."\n";exit(1);}
