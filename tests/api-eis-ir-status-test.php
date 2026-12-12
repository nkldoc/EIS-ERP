<?php
// Offline: SELECT statements are exercised with fake connections, no configured DB or API calls.
require __DIR__.'/../public/api-eis/procure/classes/ErpIncomingStatus.php';
function ensure($ok,$message) {if (!$ok) throw new RuntimeException($message);}
class StatusReadDb {
    public $source,$queries=[],$statements=[];
    function __construct($source) {$this->source=$source;}
    function prepare($sql) {
        ensure(strpos($sql,'SELECT ')===0,'Lookup must be read-only');
        $stmt=new StatusReadStatement($this,$sql);$this->statements[]=$stmt;return $stmt;
    }
}
class StatusReadStatement {
    public $db,$sql,$params;
    function __construct($db,$sql) {$this->db=$db;$this->sql=$sql;}
    function execute($params) {$this->params=$params;$this->db->queries[]=[$this->sql,$params];}
    function fetchAll($style) {
        if ($this->db->source==='mysql') {
            ensure(strpos($this->sql,'e.user_id=? AND l.username=?')!==false,'Scope must match token account');
            ensure($this->params[0]===7 && $this->params[1]==='sender','Identity is bound');
            if ($this->params[2]==='999') return [];
            $item=['pr_id'=>$this->params[2],'po_id'=>$this->params[3],'chk_id'=>$this->params[4], 'c_arrive_code'=>'ERP001','c_doc_ref'=>'INV1'];
            return [['payload'=>json_encode($item)],['payload'=>json_encode($item)]];
        }
        ensure(strpos($this->sql,'r.i_enabled=1 AND p.i_enabled=1')!==false,'Cancelled receipts excluded');
        ensure(strpos($this->sql,'c.i_enabled=1')!==false,'Cancelled checking excluded');
        ensure(array_slice($this->params,3)===['ERP001','INV1'],'Receipt selectors come from owned persisted payload');
        if ($this->params[0]==='1') return [];
        $row=['receipt_id'=>1,'ir_no'=>'IR50-70-00375','ap_no'=>null,'d_no'=>null];
        if ($this->params[0]==='3' || $this->params[0]==='4') $row['ap_no']='APF70-000367';
        if ($this->params[0]==='4') {$row['d_no']='D0370002538';$row['withdrawal_id']=2538;}
        if ($this->params[0]==='5') return [$row,array_merge($row,['receipt_id'=>2,'ap_no'=>'AP2','d_no'=>'D2','withdrawal_id'=>2])];
        return [$row];
    }
}
$mysql=new StatusReadDb('mysql');$mssql=new StatusReadDb('mssql');
$body=(object)['data'=>array_map(function($id){return (object)['pr_id'=>$id,'po_id'=>922,'chk_id'=>942];},[1,2,3,4,999,5])];
$queries=ErpIncomingStatus::queries($body);
$result=ErpIncomingStatus::lookup($mysql,$mssql,['id'=>7,'name'=>'sender'],$queries);
ensure(array_column(array_column($result,'status'),'code')===['PROCESSING','IR_ISSUED','INSPECTION_ISSUED','WITHDRAWAL_CREATED','NOT_FOUND','IR_ISSUED'],'Status progression and missing ownership');
ensure(count($result[5]['records'])===2 && $result[5]['status']['step']===1,'Partial completion must not advance whole request');
ensure(count($mssql->queries)===5,'Foreign request never queries supplies; replayed inputs deduplicate');
ensure($result[3]['records'][0]['d_no']==='D0370002538','Return actual D number');
ensure(ErpIncomingStatus::stage(['ir_no'=>'IR1','ap_no'=>'AP1','withdrawal_id'=>9])['step']===2,'Link without D number is not complete');
ensure(ErpIncomingStatus::stage(['ir_no'=>'','ap_no'=>'AP1','d_no'=>'D1','withdrawal_id'=>9])['step']===0,'No IR is still processing');
foreach ([[],[(object)['pr_id'=>1]],[(object)['pr_id'=>'1 OR 1=1','po_id'=>2,'chk_id'=>3]],array_fill(0,1001,(object)['pr_id'=>1,'po_id'=>2,'chk_id'=>3])] as $invalid) {
    try {ErpIncomingStatus::queries((object)['data'=>$invalid]);throw new LogicException('Expected invalid input');}
    catch(InvalidArgumentException $e) {}
}
echo "PASS: four stages, owned receipt authorization, exact references, replay deduplication, missing/invalid input and cancelled-record filters\n";
$receiver = file_get_contents(__DIR__.'/../public/api-eis/procure/incomingReceiver.php');
$logStart = strpos($receiver, '    $loggedBody =');
$logEnd = strpos($receiver, '    $requestId =', $logStart);
$body = (object)['data'=>[(object)['pr_id'=>1,'po_id'=>2,'chk_id'=>3]]];
$status = 200; $statusResult = $result;
eval(substr($receiver,$logStart,$logEnd-$logStart));
$persisted = json_decode(json_encode($loggedBody),true);
ensure($persisted['data'][0]['pr_id']===1,'Log retains original query');
ensure($persisted['status_response']['data'][3]['status']['code']==='WITHDRAWAL_CREATED','Log retains returned status snapshot');
$statusResult[3]['status']['code']='CHANGED_LATER';
ensure($persisted['status_response']['data'][3]['status']['code']==='WITHDRAWAL_CREATED','Saved response does not change with later state');
$statusResult=null;
eval(substr($receiver,$logStart,$logEnd-$logStart));
ensure($loggedBody===$body,'Normal incoming logging unchanged');
$status=403;
eval(substr($receiver,$logStart,$logEnd-$logStart));
ensure(!isset($loggedBody->data),'Rejected query does not retain sensitive payload');
echo "PASS: status query/response snapshots persist together and rejected requests omit payload\n";
$batchBody = (object)['data'=>array_map(function($id) {
    return (object)['pr_id'=>$id,'po_id'=>922,'chk_id'=>942];
}, range(3000,3999))];
$batchQueries = ErpIncomingStatus::queries($batchBody);
$batchMysql = new StatusReadDb('mysql'); $batchMssql = new StatusReadDb('mssql');
$batchResult = ErpIncomingStatus::lookup($batchMysql,$batchMssql,['id'=>7,'name'=>'sender'],$batchQueries);
ensure(count($batchResult)===1000,'Accept full 1,000-item batch');
ensure($batchResult[999]['pr_id']==='3999','Last item is processed in order');
ensure(count($batchMssql->queries)===1000,'Each distinct reference is processed');
$body=$batchBody; $status=200; $statusResult=$batchResult;
eval(substr($receiver,$logStart,$logEnd-$logStart));
$savedBatch=json_decode(json_encode($loggedBody),true);
ensure(count($savedBatch['data'])===1000 && count($savedBatch['status_response']['data'])===1000,'Log includes all 1,000 requests and responses');
echo "PASS: full 1,000-item batch validation, lookup, ordering and log snapshot\n";
