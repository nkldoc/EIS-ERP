<?php
require __DIR__ . '/../public/supplies/sp/tor/api/PrNoneFix.php';
foreach (array(2, 3, '2', '3') as $type) {
    foreach (array(1, '1', true, 'true', 'on') as $value) {
        if (prNoneFixValue($type, $value) !== 1) throw new RuntimeException('Continuing PR should accept checked value');
    }
    foreach (array(0, '0', false, 'false', null, '', 'off') as $value) {
        if (prNoneFixValue($type, $value) !== 0) throw new RuntimeException('Unchecked values must be false');
    }
}
foreach (array(null, 0, 1, 4, 5, 8, 11, 12, 13) as $type) {
    if (prNoneFixValue($type, '1') !== 0) throw new RuntimeException('Other PR types must clear checked value');
}
echo "PASS: server normalizes actual-amount flag for continuing PR types only\n";
if (prNoneFixValue(1,'1',3)!==1 || prNoneFixValue(4,true,'3')!==1 || prNoneFixValue(1,'0',3)!==0) throw new RuntimeException('Buy/sell contracts must allow checked and unchecked flags');
if (strpos(prNoneFixEligibilitySql('t'),'eligible.i_is_po=1')===false) throw new RuntimeException('Existing buy/sell contracts must qualify');
echo "PASS: buy/sell contract type and stored sale-contract flag are eligible\n";
class NoneFixSyncDb {
    public $sql;
    public $params;
    public $result=true;
    function QueryParam($sql,$params) { $this->sql=$sql;$this->params=$params;return $this->result; }
}
$db=new NoneFixSyncDb();
if (!prSyncNoneFixChildren($db,123)) throw new RuntimeException('Sync failed');
if ($db->params!==array(123,123) || strpos($db->sql,'child.parent_id=parent.sp_tor_contract_id')===false || strpos($db->sql,'depth>0')===false) throw new RuntimeException('Sync must follow contract parents and update descendants only');
$db->result=false;
if (prSyncNoneFixChildren($db,123)!==false) throw new RuntimeException('Sync failure must propagate to transaction');
echo "PASS: descendant sync uses contract-parent relationship and propagates failure\n";
