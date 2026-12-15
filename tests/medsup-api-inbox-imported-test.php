<?php
// Offline: only committed, active ERP receipts matching the full source identity count.
require __DIR__.'/../public/supplies/sp/tor/api/medsupApiInbox.php';
function importedCheck($ok,$msg) {if (!$ok) throw new RuntimeException($msg);}
class ImportedMysql {
    public $sql,$params;
    function prepare($sql) {$this->sql=$sql; return $this;}
    function execute($params) {$this->params=$params;}
    function fetchAll($style) {
        return array(
            array('id'=>11,'payload'=>json_encode(array('pr_id'=>418,'po_id'=>532,'chk_id'=>1212,'c_arrive_code'=>'IN/418','c_doc_ref'=>'INV1'))),
            array('id'=>12,'payload'=>json_encode(array('pr_id'=>418,'po_id'=>532,'chk_id'=>1213,'c_arrive_code'=>'IN/418','c_doc_ref'=>'INV2'))),
            array('id'=>13,'payload'=>'{}')
        );
    }
}
class ImportedErp {
    public $calls=0;
    function GetDataBySQL($sql,$params) {
        if (!$params) return 1;
        $this->calls++;
        importedCheck(strpos($sql,'r.i_enabled=1 AND b.i_enabled=1')!==false,'Disabled imports excluded');
        importedCheck($params[0]==='418' && $params[1]==='532' && $params[3]==='IN/418','Bind source identity');
        return $params[2]==='1212' && $params[4]==='INV1' ? 99 : null;
    }
}
$mysql=new ImportedMysql(); $erp=new ImportedErp();
$ids=medsupApiInboxImportedIds($mysql,$erp,array('email'=>'owner@example.org'));
importedCheck($ids===array(11) && $erp->calls===2,'Partial imports tracked per queue row; incomplete identity skipped');
importedCheck($mysql->params===array('owner@example.org'),'Owner scope remains server bound');
importedCheck(strpos(medsupApiInboxImportedExpression(array('imported_ids'=>$ids)),'q.id IN (11)')!==false,'Historical imports included in list status');
medsupApiInboxImportedIds($mysql,$erp,array('is_admin'=>true));
importedCheck($mysql->params===array(),'Admin can see all import states');
echo "PASS: committed receipt matching, partial import identity, legacy imported state and owner scope\n";
