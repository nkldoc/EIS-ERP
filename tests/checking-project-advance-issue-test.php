<?php
// Run with php -n. Executes the procure AP controller without database connections.
require __DIR__.'/../app/SqlSafe.php';
require __DIR__.'/../public/procure/sp/tor/api/checkingProjectAdvance.php';
define('DELETE_FALSE',2);define('DB_NMU','NMU_EIS..');
$scenario=$argv[1] ?? 'valid';
class AdvanceRows {public $rows;function __construct($rows=array()){$this->rows=$rows;}}
class i_date {}
class apiUtil {function mnUser($data){return $data;}}
class DatabaseServer {
    public static $generated=false,$committed=false,$rolledBack=false,$statusUpdated=false;
    function BeginTran(){}
    function CommitTran(){self::$committed=true;return true;}
    function RollBackTran(){self::$rolledBack=true;}
    function Fetch($stmt){return array_shift($stmt->rows);}
    function GetDataBySQL($sql,$params){
        global $scenario;
        if(strpos($sql,'COL_LENGTH')!==false)return 1;
        if(strpos($sql,'SELECT h.sp_check_period_hdr_id')===0)return array(
            'i_project_advance_pay'=>$scenario==='ordinary'?0:1,'i_status_checking'=>$scenario==='unpassed'?0:1,
            'c_code'=>$scenario==='issued'?'03AP69120001/03':'','ap_code'=>'','c_checking_code'=>'',
            'i_is_warranty'=>0,'d_checking_date'=>'2026-12-25','sp_tor_contract_id'=>3,
            'dc_cost_id'=>3,'dc_cost_origin_id'=>3,'contract_cost_id'=>3,'dc_user_create_cost_id'=>3,'sp_emp_id'=>5,'i_product_type'=>0);
        if(strpos($sql,'SELECT c_sub')===0)return '03';
        if(strpos($sql,'select b.i_is_last')===0)return null;
        return array('sp_tor_hdr_period_id'=>2,'sp_tor_contract_id'=>3);
    }
    function QueryParam($sql,$params){
        global $scenario;
        if(stripos($sql,'bg_reserve_')!==false)throw new Exception('Advance issuance must not book funds');
        if(strpos($sql,'gl_dc_period')!==false)return new AdvanceRows($scenario==='closed'?array(array('c_mm'=>12,'c_yyyy'=>2026)):array());
        if(strpos($sql,'SP_TOR_CODE_DEBT_GEN')!==false){
            self::$generated=true;
            if($params!==array(3,70,'12',2,12))throw new Exception('Untrusted AP metadata');
            return new AdvanceRows(array(array('c_code'=>'03AP69120001','sp_check_period_hdr_id'=>12)));
        }
        if(strpos($sql,'period_status_id')!==false)self::$statusUpdated=true;
        return new AdvanceRows();
    }
}
session_id('procure-advance-issue-test');
$_SESSION=array('user_id'=>2,'dc_cost_id'=>$scenario==='permission'?99:3,'sp_emp_id'=>$scenario==='permission'?99:5);
$_SERVER['REQUEST_METHOD']='POST';
$_REQUEST=array('mode'=>'ISSUE_PROJECT_ADVANCE','sp_check_period_hdr_id'=>12,
    'dc_cost_id'=>999,'dc_cost_origin_id'=>999,'d_checking_date'=>'1990-01-01');
$_REQUEST['advance_issue_token']=$scenario==='token'?'forged':checkingProjectAdvanceToken($_SESSION,12);
register_shutdown_function(function()use($scenario){
    $success=in_array($scenario,array('valid','issued'),true);
    if(DatabaseServer::$committed!==$success || DatabaseServer::$rolledBack===$success
        || DatabaseServer::$generated!==($scenario==='valid') || DatabaseServer::$statusUpdated!==($scenario==='valid')){
        fwrite(STDERR,"FAIL: advance AP transaction/authorization [$scenario]\n");exit(1);
    }
    echo "\nPASS: authoritative advance AP issuance [$scenario]\n";
});
$path=realpath(__DIR__.'/../public/procure/sp/tor/api/mnCheckCode.php');
$source=file_get_contents($path);
$source=preg_replace('/^include\(.*\);\s*$/m','',$source);
$source=str_replace('__DIR__',var_export(dirname($path),true),$source);
eval(substr($source,5));
