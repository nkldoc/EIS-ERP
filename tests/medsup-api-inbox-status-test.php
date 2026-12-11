<?php
// Offline transactional regression; no configured connections or live tables.
require __DIR__.'/../public/supplies/sp/tor/api/medsupApiInbox.php';
function verify($ok, $msg) {if (!$ok) throw new RuntimeException($msg);}
class StatusDb {
    public $active = false, $reason = '', $audit = array(), $owned = true, $failAudit = false, $transaction = false, $snapshot;
    function beginTransaction() {$this->snapshot=array($this->active,$this->reason,$this->audit); $this->transaction=true;}
    function inTransaction() {return $this->transaction;}
    function commit() {$this->transaction=false;}
    function rollBack() {list($this->active,$this->reason,$this->audit)=$this->snapshot; $this->transaction=false;}
    function prepare($sql) {return new StatusStmt($this,$sql);}
}
class StatusStmt {
    public $db,$sql;
    function __construct($db,$sql) {$this->db=$db; $this->sql=$sql;}
    function execute($params) {
        verify($params[0]===str_repeat('a',32) && $params[1]==='owner@nmu.ac.th', 'Request and owner remain bound');
        if (strpos($this->sql,'SELECT q.id')===0) {
            verify(strpos($this->sql,'FOR UPDATE')!==false && strpos($this->sql,'$.responsible_email')!==false, 'Owned queue locked');
        } elseif (strpos($this->sql,'INSERT INTO sp_erp_api_import_status_audit')===0) {
            if ($this->db->failAudit) throw new RuntimeException('Audit failed');
            $this->db->audit[]=$params;
        } elseif (strpos($this->sql,'INSERT INTO sp_erp_api_import_status')===0) {
            $this->db->active=$params[2]; $this->db->reason=$params[3];
            verify($params[4]===7 && $params[5]==='Owner', 'Actor taken from session identity');
        }
    }
    function fetchAll($style) {return $this->db->owned ? array(array('id'=>1)) : array();}
    function fetchColumn() {return $this->db->active;}
}
$owner=array('email'=>'owner@nmu.ac.th','name'=>'Owner');
$input=array('request_id'=>str_repeat('a',32),'is_active'=>'0','expected_is_active'=>'1','reason'=>'Duplicate receipt');
$db=new StatusDb();
verify(medsupApiInboxChangeStatus($db,$owner,$input,7)['success'], 'Disable succeeds');
verify($db->active===0 && count($db->audit)===1 && $db->reason==='Duplicate receipt', 'Disabled state and reason audited');
verify($db->audit[0][2]===1 && $db->audit[0][3]===0, 'Audit retains before/after');
$enable=array_merge($input,array('is_active'=>'1','expected_is_active'=>'0','reason'=>'Corrected receipt'));
verify(medsupApiInboxChangeStatus($db,$owner,$enable,7)['success'], 'Re-enable succeeds');
verify($db->active===1 && count($db->audit)===2, 'Re-enable retains history');
foreach (array(array('reason'=>'  '),array('reason'=>str_repeat('x',1001)),array('is_active'=>'3'),array('expected_is_active'=>'0')) as $change) {
    try {medsupApiInboxChangeStatus($db,$owner,array_merge($input,$change),7); throw new LogicException('Expected rejection');}
    catch (InvalidArgumentException $e) {}
    verify(!$db->transaction && $db->active===1 && count($db->audit)===2, 'Rejected changes leave state untouched');
}
$db->owned=false;
try {medsupApiInboxChangeStatus($db,$owner,$input,7); throw new LogicException('Expected ownership rejection');}
catch (InvalidArgumentException $e) {}
verify($db->active===1 && !$db->transaction, 'Cannot change another owner');
$db->owned=true; $db->failAudit=true;
try {medsupApiInboxChangeStatus($db,$owner,$input,7); throw new LogicException('Expected audit failure');}
catch (RuntimeException $e) {verify(!($e instanceof LogicException), 'Audit failure occurred');}
verify($db->active===1 && count($db->audit)===2 && !$db->transaction, 'Audit failure rolls back status');
echo "PASS: disable/enable, required reason, owner lock, stale status, audit history and rollback\n";
