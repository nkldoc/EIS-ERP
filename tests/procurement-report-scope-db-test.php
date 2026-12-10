<?php
// Read-only integration checks. Uses the exact SQL text in the report endpoints.
$_SERVER['SERVER_NAME']='localhost';
ob_start(); require 'C:/xampp/htdocs/api-nmu/conf/config.php'; ob_end_clean();
$conn=@sqlsrv_connect(DB_SERVER,array('Database'=>'NMU_ERP','UID'=>DB_USER,'PWD'=>DB_PASS,'CharacterSet'=>'UTF-8','LoginTimeout'=>5));
if (!$conn) throw new RuntimeException('Database unavailable');
require __DIR__.'/../public/supplies/bi/api/ProcurementReportScope.php';
require __DIR__.'/../public/supplies/bi/api/ProcurementYearlyStatusFilter.php';
require __DIR__.'/../public/supplies/bi/api/ProcurementDocuments.php';
require __DIR__.'/../public/supplies/bi/api/ProcurementYearlyItems.php';
require __DIR__.'/../public/supplies/bi/api/ProcurementWorklineFilter.php';
function reportQuery($sql,$params=array()) {
    global $conn;
    $stmt=sqlsrv_query($conn,$sql,$params,array('QueryTimeout'=>60));
    if (!$stmt) throw new RuntimeException(json_encode(sqlsrv_errors()));
    $rows=array(); while($r=sqlsrv_fetch_array($stmt,SQLSRV_FETCH_ASSOC)) $rows[]=$r;
    return $rows;
}
function reportCheck($value,$message) { if (!$value) throw new RuntimeException($message); }
function reportAssignment($file,$variable,$variables) {
    extract($variables);
    $source=file_get_contents(__DIR__.'/../public/supplies/bi/api/'.$file);
    if (!preg_match('/\$'.preg_quote($variable,'/').' = (".*?");/s',$source,$m)) throw new RuntimeException('SQL assignment not found');
    return eval('return '.$m[1].';');
}
$scope=procurementReportScope('s'); $periodKey=procurementReportPeriodKey('p');
$where=' WHERE '.$scope.' AND ('.procurementReportYear('s').')-543 BETWEEN ? AND ?';
$sql=reportAssignment('List_ProcurementProgress.php','sql',compact('where','periodKey'));
$overview=reportQuery($sql,array(2027,2027));
$ids=array_column($overview,'tor_id');
$withDocuments=procurementDocumentsEnrich($overview,function($sql,$params){return reportQuery($sql,$params);});
reportCheck(array_column($withDocuments,'tor_id')===$ids,'Document references must not duplicate or remove PRs');
$documentCount=0;
foreach($withDocuments as $row) foreach($row['document_records'] as $doc) {
    reportCheck((int)$doc['sp_tor_id']===(int)$row['tor_id'],'Document must belong to the same PR');
    $documentCount++;
}
reportCheck($documentCount>0,'Live document references should be populated');
reportCheck(count($ids)===count(array_unique($ids)),'Overview must contain unique PRs');
foreach($overview as $r) {
    reportCheck($r['paid_total']<=$r['period_total'],'Paid periods cannot exceed installments');
    reportCheck($r['inspection_total']<=$r['period_total'],'Inspections cannot exceed installments');
}
$population=$scope; $statusCondition=''; $statusExpression=procurementYearlyStatusExpression('s');
$worklineCondition='';
$vars=compact('population','statusCondition','statusExpression','worklineCondition');
$monthly=reportQuery(reportAssignment('List_Rep_Yearly_PR_Performance_Summary.php','sqlMain',$vars));
$statuses=reportQuery(reportAssignment('List_Rep_Yearly_PR_Performance_Summary.php','totalsSql',$vars));
$funds=reportQuery(reportAssignment('List_Rep_Yearly_PR_Performance_Summary.php','fundSql',$vars));
$monthlyTotal=0; $statusTotal=0; $fundTotal=0;
foreach($monthly as $r) if($r['year_th']==2570) $monthlyTotal+=(int)$r['total_pr'];
foreach($statuses as $r) if($r['year_th']==2570) $statusTotal+=(int)$r['total_pr'];
foreach($funds as $r) if($r['year_th']==2570) $fundTotal+=(float)$r['amount'];
reportCheck(count($overview)===$monthlyTotal && $monthlyTotal===$statusTotal,'Overview/monthly/status counts must match');
reportCheck(abs(array_sum(array_column($overview,'pr_amount'))-$fundTotal)<0.02,'Funding must equal PR amounts');
$detail=reportQuery(reportAssignment('List_DetailBgV6.php','sqlMain',array('where'=>' AND '.procurementReportScope('b').' AND ('.procurementReportYear('b').')=2570','typeCondition'=>'')));
$detailIds=array_column($detail,'pr_id'); sort($detailIds); sort($ids);
reportCheck($detailIds===$ids,'Drilldown and overview must contain identical IDs');
$itemRows=array_map(function($row){$row['tor_id']=$row['pr_id'];return $row;},$detail);
$itemRows=procurementYearlyItemsEnrich($itemRows,function($sql,$params){return reportQuery($sql,$params);});
reportCheck(count($itemRows)===count($detail),'Item enrichment must not duplicate PRs');
$worklines=array();$methods=array();$itemCount=0;
foreach($itemRows as $row){
    reportCheck(isset($row['method_id'],$row['workline_id']),'Yearly grouping metadata required');
    $line=(string)$row['workline_id'];$method=$line.':'.$row['method_id'];
    $worklines[$line]=($worklines[$line]??0)+1;$methods[$method]=($methods[$method]??0)+1;
    $itemCount+=count($row['item_names']);
}
reportCheck(array_sum($worklines)===count($overview)&&array_sum($methods)===count($overview),'Yearly workline/method totals must equal clicked PR total');
reportCheck($itemCount>0,'Live yearly PR line items must be loaded');
foreach(array_keys($worklines) as $worklineId){
    $bound=array();$lineCondition=procurementWorklineCondition('s',$bound,array('workline_id'=>$worklineId));
    $lineVars=array_merge($vars,array('worklineCondition'=>$lineCondition));
    $lineMonthly=reportQuery(reportAssignment('List_Rep_Yearly_PR_Performance_Summary.php','sqlMain',$lineVars),$bound);
    $lineStatuses=reportQuery(reportAssignment('List_Rep_Yearly_PR_Performance_Summary.php','totalsSql',$lineVars),$bound);
    $lineFunds=reportQuery(reportAssignment('List_Rep_Yearly_PR_Performance_Summary.php','fundSql',$lineVars),$bound);
    $countMonthly=0;$countStatuses=0;$amountFunds=0;
    foreach($lineMonthly as $r)if($r['year_th']==2570)$countMonthly+=(int)$r['total_pr'];
    foreach($lineStatuses as $r)if($r['year_th']==2570)$countStatuses+=(int)$r['total_pr'];
    foreach($lineFunds as $r)if($r['year_th']==2570)$amountFunds+=(float)$r['amount'];
    $visible=array_values(array_filter($overview,function($r)use($worklineId){return (int)$r['workline_id']===(int)$worklineId;}));
    $detailBound=array();$detailCondition=' AND '.procurementReportScope('b').' AND ('.procurementReportYear('b').')=2570'.procurementWorklineCondition('b',$detailBound,array('workline_id'=>$worklineId));
    $lineDetail=reportQuery(reportAssignment('List_DetailBgV6.php','sqlMain',array('where'=>$detailCondition,'typeCondition'=>'')),$detailBound);
    $wantedIds=array_column($visible,'tor_id');$foundIds=array_column($lineDetail,'pr_id');sort($wantedIds);sort($foundIds);
    reportCheck($wantedIds===$foundIds&&count($visible)===$countMonthly&&$countMonthly===$countStatuses,'Overview/yearly/status/detail workline IDs or counts diverged');
    reportCheck(abs(array_sum(array_column($visible,'pr_amount'))-$amountFunds)<0.02,'Workline funding amounts diverged');
}
foreach(array('all','assigned') as $assignment){
    $expected=0;
    foreach(($assignment==='all'?$monthly:$statuses) as $entry){
        if($entry['year_th']==2570&&$entry['month_no']==1&&($assignment==='all'||$entry['assignment_status']==='assigned'))$expected+=(int)$entry['total_pr'];
    }
    $condition=' AND '.procurementReportScope('b').' AND ('.procurementReportYear('b').')=2570 AND TRY_CONVERT(INT,SUBSTRING(b.c_code,7,2))=10';
    if($assignment==='assigned')$condition.=' AND ('.procurementYearlyStatusExpression('b').")='assigned'";
    $subset=reportQuery(reportAssignment('List_DetailBgV6.php','sqlMain',array('where'=>$condition,'typeCondition'=>'')));
    reportCheck(count($subset)===$expected,'Yearly October/status drilldown must match the clicked count');
}
reportCheck(abs(array_sum(array_column($detail,'f_amt'))-$fundTotal)<0.02,'Drilldown amounts must match summary');
$years=reportQuery('SELECT '.procurementReportYear('s').' AS year_th,COUNT(*) AS total FROM dbo.sp_tor s WHERE '.$scope.' GROUP BY '.procurementReportYear('s'));
foreach($years as $year) {
    if($year['year_th']<2566) continue;
    $sum=0; $statusSum=0;
    foreach($monthly as $m) if($m['year_th']==$year['year_th']) $sum+=(int)$m['total_pr'];
    foreach($statuses as $m) if($m['year_th']==$year['year_th']) $statusSum+=(int)$m['total_pr'];
    reportCheck($sum==(int)$year['total'] && $sum===$statusSum,'Historical yearly/monthly/status mismatch');
}
$contractSql=reportAssignment('List_ProcurementProgress.php','contractSql',array('periodKey'=>$periodKey,'ids'=>array_map('intval',$ids)));
$contracts=reportQuery($contractSql,array_map('intval',$ids));
reportCheck(array_sum(array_column($contracts,'installment_count'))===array_sum(array_column($overview,'period_total')),'Contract and overview installment counts must match');
// Two split rows are one installment; partial payment does not complete it.
$fixture=reportQuery("WITH p AS (SELECT * FROM (VALUES (1,9,1,100,1),(2,9,1,200,0),(3,10,1,50,1),(4,9,NULL,20,0),(5,9,NULL,30,0)) v(sp_tor_hdr_period_id,sp_tor_contract_id,i_period,amount,paid))
 SELECT sp_tor_contract_id,{$periodKey} AS period_key,SUM(amount) AS amount,MIN(paid) AS paid FROM p GROUP BY sp_tor_contract_id,{$periodKey}");
reportCheck(count($fixture)===4,'Split rows merge; different contracts and unknown periods remain separate');
foreach($fixture as $r) if($r['sp_tor_contract_id']==9 && $r['period_key']==='period:1') reportCheck($r['amount']==300 && $r['paid']==0,'Preserve split amount and incomplete payment');
$scopeFixture=reportQuery("WITH s AS (SELECT * FROM (VALUES
 (1,1,2027,1,0,'PR25691000001'),
 (2,1,2027,1,0,'PR25690900001'),
 (3,1,2027,2,0,'PR25691000002'),
 (4,1,2027,12,0,'PR25691000003'),
 (5,1,2027,10,1,NULL),
 (6,1,2027,1,3,'PR25691000004'),
 (7,2,2027,1,0,'PR25691000005'),
 (8,1,2027,4,0,'PR25691000006'),
 (9,1,2027,1,0,'PR25691300001'),
 (10,1,2027,1,0,'PR25661200001/2570'),
 (11,1,2027,0,0,'PR25691000007'),
 (12,1,2027,1,0,'PR25691000008/2570')) v(tor_id,i_enabled,i_yyyy,i_type_bg,i_is_notor,c_code))
 SELECT tor_id FROM s WHERE {$scope} ORDER BY tor_id");
reportCheck(array_map('intval',array_column($scopeFixture,'tor_id'))===array(1,2,3,4,7,8,11),'Scope counts base PR codes regardless of activity/type/stored year and excludes invalid months or suffixes');
echo json_encode(array('overview_pr'=>count($overview),'monthly_pr'=>$monthlyTotal,'status_pr'=>$statusTotal,'detail_pr'=>count($detail),'periods'=>array_sum(array_column($overview,'period_total')),'contracts_with_periods'=>count($contracts),'fund_amount'=>$fundTotal),JSON_PRETTY_PRINT),"\nPASS: actual report SQL, identical populations and amounts, installment grouping\n";
