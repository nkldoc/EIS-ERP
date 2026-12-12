<?php
// Offline: admin browsing spans owners, while selecting a Request retains its owner partition.
require __DIR__.'/../public/supplies/sp/tor/api/medsupApiInbox.php';
function verifyAdmin($ok,$message) {if (!$ok) throw new RuntimeException($message);}
class AdminInboxDb {
    public $statements=array();
    function prepare($sql) {$stmt=new AdminInboxStmt($sql);$this->statements[]=$stmt;return $stmt;}
}
class AdminInboxStmt {
    public $sql,$params;
    function __construct($sql) {$this->sql=$sql;}
    function execute($params) {$this->params=$params;}
    function fetchColumn() {
        verifyAdmin(strpos($this->sql,'COUNT(DISTINCT q.request_id,COALESCE(')!==false,'Pagination counts Request/owner groups');
        return 2;
    }
    function fetchAll($style) {
        if (strpos($this->sql,'SELECT q.payload')===0) {
            verifyAdmin($this->params===array('second@example.org',str_repeat('a',32)),'Read selected owner partition, not admin email');
            verifyAdmin(strpos($this->sql,'COALESCE(s.is_active,1)=1')!==false,'Disabled rows still cannot be imported');
            return array(array('payload'=>'{"responsible_email":"second@example.org","pr_id":123}'));
        }
        verifyAdmin(strpos($this->sql,"AS responsible_email")!==false,'Owner is selected from payload');
        verifyAdmin(strpos($this->sql,"GROUP BY")!==false,'Each owner gets a separate row');
        return array(
            array('request_id'=>str_repeat('a',32),'responsible_email'=>'first@example.org','row_count'=>1),
            array('request_id'=>str_repeat('a',32),'responsible_email'=>'second@example.org','row_count'=>1)
        );
    }
}
$owner=array('email'=>'admin@example.org','name'=>'Admin','is_admin'=>true);
$db=new AdminInboxDb();
$list=medsupApiInboxFetch($db,$owner,'API_LIST',array('status_filter'=>'all'));
verifyAdmin($list['is_admin'] && $list['total']===2,'Admin sees both owners');
foreach($db->statements as $stmt) verifyAdmin($stmt->params===array(),'No admin email filtering in list/count');
verifyAdmin($list['data'][0]['responsible_email']==='first@example.org','Do not replace actual owner with admin');
verifyAdmin($list['data'][1]['responsible_email']==='second@example.org','Second partition preserved');
verifyAdmin($list['data'][0]['can_manage_status']===0,'Viewing all does not grant status mutation on another owner');
$missing=medsupApiInboxFetch($db,$owner,'API_ROWS',array('request_id'=>str_repeat('a',32)));
verifyAdmin(!$missing['success'],'Admin must select an owner partition');
$selected=medsupApiInboxFetch($db,$owner,'API_ROWS',array('request_id'=>str_repeat('a',32),'responsible_email'=>' Second@Example.org '));
verifyAdmin($selected['success'] && $selected['data'][0]->responsible_email==='second@example.org','Admin opens selected owner rows');
echo "PASS: admin all-owner list, partition-aware pagination/selection, real owner identity, disabled-row guard and unchanged mutation scope\n";
