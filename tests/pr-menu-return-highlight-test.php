<?php
// Offline: php -n tests/pr-menu-return-highlight-test.php. Never connects to SQL Server.
require __DIR__.'/../public/supplies/sp/tor/api/PRMenuReturnHistory.php';
define('SQLSRV_FETCH_ASSOC',2);
$queries=array();$fail=false;
$entries=array(
    array('id'=>41,'old_value'=>'24','new_value'=>'26','source_code'=>'ST0003','source_name'=>'Assign employee','target_code'=>'ST0002','target_name'=>'Assign workline','moved_at'=>'2026-12-28 12:00:00.000','actor_name'=>'Admin <unsafe>','user_id'=>1,'remarks'=>'PR menu transfer batch; reason "test" <script>'),
    array('id'=>43,'old_value'=>'20','new_value'=>'13','source_code'=>'ST0008','source_name'=>'Contract','target_code'=>'ST0004','target_name'=>'Check','moved_at'=>'2026-12-28 12:00:00.000','actor_name'=>null,'user_id'=>2,'remarks'=>'PR menu transfer batch; correct'),
    array('id'=>44,'old_value'=>'20','new_value'=>'24','source_code'=>'ST0008','source_name'=>'Contract','target_code'=>'ST0003','target_name'=>'Assign employee','moved_at'=>'2026-12-28 12:00:00.000','actor_name'=>'Admin','user_id'=>1,'remarks'=>'PR menu transfer batch; correct')
);
function sqlsrv_query($conn,$sql,$params,$options){
    global $queries,$fail,$entries;
    $queries[]=array($sql,$params);
    foreach(array("l.field_name='tor_status_id'","ISNULL(CONVERT(nvarchar(4000),l.old_value),'')<>ISNULL(CONVERT(nvarchar(4000),l.new_value),'')",'ORDER BY l.date_create DESC','l.row_id=CONVERT(varchar(30),t.tor_id)','moved.new_value=CONVERT(varchar(30),t.tor_status_id)',"moved.remarks LIKE 'PR menu transfer %'","moved.remarks LIKE 'Admin status correction %'",'t.d_tor_status_date<=moved.date_create') as $fragment){
        if(strpos($sql,$fragment)===false)throw new RuntimeException('Missing guard '.$fragment);
    }
    if($options['QueryTimeout']!==10)throw new RuntimeException('Optional history must have a bounded timeout');
    if($fail)return false;
    return (object)array('rows'=>array_values(array_filter($entries,function($row)use($params){return in_array($row['id'],$params,true);})));
}
function sqlsrv_fetch_array($s,$mode){return array_shift($s->rows);}
function sqlsrv_free_stmt($s){}
function sqlsrv_errors(){return array(array('SQLSTATE'=>'42000','code'=>402,'message'=>'simulated audit type error'));}
function highlightCheck($condition,$message){if(!$condition)throw new RuntimeException($message);}
$db=(object)array('conn'=>'fake');
$data=array(
    array('id'=>41,'c_code'=>'PR<41>','c_codeStatus'=>'original41','tor_status_id'=>26),
    array('id'=>42,'c_code'=>'PR42','c_codeStatus'=>'original42','tor_status_id'=>20),
    array('id'=>43,'c_code'=>'PR43','c_codeStatus'=>'original43','tor_status_id'=>13,'sp_tor_delete'=>1,'tor_delete_comment'=>'Fix <comment>'),
    array('id'=>44,'c_code'=>'PR44','c_codeStatus'=>'original44','tor_status_id'=>26)
);
$result=prMenuReturnDecorate($db,$data);
highlightCheck(count($queries)===1 && $queries[0][1]===array(41,42,43,44),'Only visible PR IDs may be queried in one batch');
highlightCheck(count($result)===count($data),'List row count must stay intact');
highlightCheck(strpos($result[0]['c_codeStatus'],'#7c3aed')!==false && strpos($result[0]['c_codeStatus'],'ST0003')!==false,'Transferred PR must be purple with source menu');
highlightCheck(strpos($result[0]['c_codeStatus'],'PR&lt;41&gt;')!==false && strpos($result[0]['c_codeStatus'],'<script>')===false,'PR and audit text must be escaped');
highlightCheck(strpos($result[0]['c_codeStatus'],'&lt;script&gt;')!==false && strpos($result[0]['c_codeStatus'],'Admin &lt;unsafe&gt;')!==false,'Tooltip must include escaped reason and actor');
highlightCheck($result[1]===$data[1],'Normal PR rendering must remain unchanged');
highlightCheck(strpos($result[2]['c_codeStatus'],'#F43217')!==false && strpos($result[2]['c_codeStatus'],'(แก้ไข)')!==false,'Existing red correction marker must remain');
highlightCheck(strpos($result[2]['c_codeStatus'],'ST0008')!==false && strpos($result[2]['c_codeStatus'],'Fix &lt;comment&gt;')!==false,'Correction and transfer explanations must coexist');
highlightCheck($result[3]===$data[3],'Never mark a list snapshot whose current menu differs from audit destination');
$before=count($queries);highlightCheck(prMenuReturnDecorate($db,array())===array() && count($queries)===$before,'Empty results must not query history');
$fail=true;highlightCheck(prMenuReturnDecorate($db,$data)===$data,'Audit DB failure must not break or change normal lists');$fail=false;
$many=array();for($i=1;$i<=1001;$i++)$many[]=array('id'=>$i,'c_code'=>'PR'.$i,'c_codeStatus'=>'normal','tor_status_id'=>26);
$before=count($queries);prMenuReturnDecorate($db,$many);
highlightCheck(count($queries)===$before+2 && count($queries[$before][1])===1000 && count($queries[$before+1][1])===1,'Large visible results must stay within SQL parameter limits');
$api=file_get_contents(__DIR__.'/../public/supplies/sp/tor/api/List_TorStep.php');
highlightCheck(substr_count($api,'listTorStepMenuHistory($db, ${$root})')===12,'All shared PR list branches must use optional metadata after permission filtering');
highlightCheck(substr_count($api,"if (\$mode !== 'EXPORT_EXCEL')")===12,'Excel export must remain unchanged');
echo "PASS: visible-only transfer provenance, destination and timestamp guards, safe tooltip, red corrections, normal rows, batching and audit outage fallback\n";
