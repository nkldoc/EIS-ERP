<?php
// Integration test writes only connection-local temporary tables, never ERP rows.
$_SERVER['SERVER_NAME']='localhost';
ob_start(); require 'C:/xampp/htdocs/api-nmu/conf/config.php'; ob_end_clean();
require __DIR__.'/../public/supplies/sp/tor/api/PrNoneFix.php';
$conn=@sqlsrv_connect(DB_SERVER,array('Database'=>'NMU_ERP','UID'=>DB_USER,'PWD'=>DB_PASS,'CharacterSet'=>'UTF-8','LoginTimeout'=>5));
if (!$conn) { fwrite(STDERR,"Test database connection unavailable\n"); exit(1); }
class TemporaryNoneFixDb {
    public $conn;
    function QueryParam($sql,$params) {
        $sql=str_replace(array('dbo.sp_tor_contract','dbo.sp_tor'),array('#nonefix_contract','#nonefix_pr'),$sql);
        $stmt=sqlsrv_query($this->conn,$sql,$params);
        if (!$stmt) throw new RuntimeException('Temporary-table query failed: '.json_encode(sqlsrv_errors()));
        return $stmt;
    }
    function Fetch($stmt) { return sqlsrv_fetch_array($stmt,SQLSRV_FETCH_ASSOC); }
}
$db=new TemporaryNoneFixDb();$db->conn=$conn;
$setup="CREATE TABLE #nonefix_pr(tor_id INT PRIMARY KEY,i_type_bg INT,i_type_contract INT,i_none_fix BIT,i_enabled AS (1));
CREATE TABLE #nonefix_contract(sp_tor_contract_id INT PRIMARY KEY,sp_tor_id INT,parent_id INT,i_enabled INT,i_is_po INT);
INSERT INTO #nonefix_pr VALUES(1,2,1,1),(2,1,1,0),(3,4,1,0),(4,1,1,1),(6,1,3,0);
INSERT INTO #nonefix_contract VALUES(10,1,NULL,1,0),(20,2,10,1,0),(30,3,10,1,0),(40,4,NULL,1,0);";
if (!sqlsrv_query($conn,$setup)) throw new RuntimeException('Temporary-table setup failed');
function assertFlag($conn,$id,$expected) {
    $stmt=sqlsrv_query($conn,'SELECT i_none_fix FROM #nonefix_pr WHERE tor_id=?',array($id));
    $row=sqlsrv_fetch_array($stmt,SQLSRV_FETCH_ASSOC);
    if ((int)$row['i_none_fix']!==$expected) throw new RuntimeException('Unexpected flag for temporary PR '.$id);
}
prSyncNoneFixChildren($db,1); assertFlag($conn,2,1); assertFlag($conn,3,1); assertFlag($conn,4,1);
// New child starts with the parent flag in its INSERT, then joins the contract tree.
$insert="INSERT INTO #nonefix_pr SELECT 5,1,1,ISNULL(i_none_fix,0) FROM #nonefix_pr WHERE tor_id=1;
INSERT INTO #nonefix_contract VALUES(50,5,10,1,0);";
if (!sqlsrv_query($conn,$insert)) throw new RuntimeException('Temporary child insert failed');
assertFlag($conn,5,1);
prSaveNoneFix($db,1,0); foreach(array(1,2,3,5) as $id) assertFlag($conn,$id,0);
assertFlag($conn,4,1);
prSaveNoneFix($db,1,1); foreach(array(1,2,3,5) as $id) assertFlag($conn,$id,1);
// A child edit cannot override the value inherited from its parent.
prSaveNoneFix($db,2,0); assertFlag($conn,2,1);
// PR 6 has no contract: save and reopen by PR id must still work.
prSaveNoneFix($db,6,1);
$loaded=prLoadNoneFix($db,6,0);
if (!$loaded || (int)$loaded['i_none_fix']!==1 || (int)$loaded['tor_id']!==6) throw new RuntimeException('Unsaved contract must load flag from PR');
prSaveNoneFix($db,6,0);$loaded=prLoadNoneFix($db,6,0);
if ((int)$loaded['i_none_fix']!==0) throw new RuntimeException('Unchecked flag must persist without contract');
if (prLoadNoneFix($db,6,10)!==false) throw new RuntimeException('Mismatched PR/contract must not load another PR');
sqlsrv_close($conn);
echo "PASS: existing children sync on/off, new child inherits at insert, child edits preserve inheritance, unrelated PR unchanged\n";
echo "PASS: PR-only save/reopen without contract, unchecked persistence, mismatched contract rejection\n";
