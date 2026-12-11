<?php
// Offline. Runs the real GetDataBySQL implementation with an in-memory statement.
define('DB_SERVER', 'offline');
if (!defined('SQLSRV_FETCH_ASSOC')) define('SQLSRV_FETCH_ASSOC', 2);
if (!defined('SQLSRV_FETCH_BOTH')) define('SQLSRV_FETCH_BOTH', 3);
require __DIR__ . '/../public/supplies/lib/database/DatabaseServer.php';
require __DIR__ . '/../public/supplies/sp/tor/api/checkingPeriodGuard.php';
class IssuedPeriodDb extends DatabaseServer {
    public $code;
    public function __construct() {}
    public function __destruct() {}
    public function QueryParam($sql, $params) {
        if ($params !== array(86)) throw new RuntimeException('Inspection ID must remain bound');
        preg_match('/SELECT TOP 1 (.+?) FROM/i', $sql, $projection);
        return array('fields'=>count(explode(',', $projection[1])));
    }
    public function Fetch($stmt, $fetchType = SQLSRV_FETCH_ASSOC) {
        if ($stmt['fields'] === 1) return array(0=>$this->code, 'c_checking_code'=>$this->code);
        return array(0=>86, 'sp_check_period_hdr_id'=>86, 1=>$this->code, 'c_checking_code'=>$this->code);
    }
    public function NumFields($stmt) {return $stmt['fields'];}
    public function FreeSTMT($stmt) {}
}
$source = file_get_contents(__DIR__ . '/../public/supplies/sp/tor/api/mnCheckingController.php');
$flow = substr($source, strpos($source, 'case "GENCHECKINGCODE":'));
preg_match('/"(SELECT TOP 1 [^"]+FROM dbo\.sp_check_period_hdr WHERE sp_check_period_hdr_id = \?)"/', $flow, $query);
if (!$query) throw new RuntimeException('Cannot find persisted issuance lookup');
$db = new IssuedPeriodDb();
foreach (array('03AP69080144/03'=>false, ''=>true) as $code=>$requiresCheck) {
    $db->code = $code;
    $record = $db->GetDataBySQL($query[1], array(86));
    if (!is_array($record)) throw new RuntimeException('Lookup lost the associative record');
    if (checkingNeedsClosedPeriodValidation($record) !== $requiresCheck) throw new RuntimeException('Incorrect closed-period decision');
    if (!$requiresCheck && empty($record['c_checking_code'])) throw new RuntimeException('Issued record must enter edit mode for VAT correction');
}
echo "PASS: real database wrapper retains issued code; VAT edits bypass period check and preserve edit mode; drafts remain guarded\n";
