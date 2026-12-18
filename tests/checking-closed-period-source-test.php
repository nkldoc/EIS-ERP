<?php
// Offline: php -n tests/checking-closed-period-source-test.php supplies|procure
$workspace = $argv[1] ?? 'supplies';
define('DB_NMU_EIS','NMU_EIS.dbo.');
define('DB_NMU','NMU.dbo.');
require __DIR__.'/../public/'.$workspace.'/sp/tor/api/checkingPeriodGuard.php';
class ClosedPeriodSourceDb {
    public $sql;
    public $params;
    public $rows = array(array('c_yyyy'=>2569,'c_mm'=>9));
    public function QueryParam($sql,$params) {$this->sql=$sql;$this->params=$params;return true;}
    public function Fetch($stmt) {return array_shift($this->rows);}
}
$db = new ClosedPeriodSourceDb();
$boundary = checkingClosedPeriod($db);
$table = ($workspace==='supplies' ? DB_NMU_EIS : DB_NMU).'gl_dc_period';
if (strpos($db->sql, 'FROM '.$table)===false) throw new RuntimeException('Wrong period database');
if (strpos($db->sql, '<= ?')===false || count($db->params)!==1 ||
    $db->params[0]!==intval((new DateTimeImmutable('now',new DateTimeZone('Asia/Bangkok')))->format('Ym'))) {
    throw new RuntimeException('Must exclude future placeholders with bound current month');
}
if (strpos($db->sql,'MIN(')!==false) throw new RuntimeException('Reopened month must not hide newer closure');
if ($boundary['closed_date']!=='2026-09-30' || $boundary['min_date']!=='2026-10-01') throw new RuntimeException('Wrong boundary');
if (checkingPeriodDateError('2026-09-30',$boundary)==='' ||
    checkingPeriodDateError('2026-10-01',$boundary)!=='') throw new RuntimeException('Cutoff must be strict');
echo "PASS: ".$workspace." uses ".$table."; future placeholders excluded; cutoff strict\n";
