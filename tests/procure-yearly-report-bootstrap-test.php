<?php
// Run: php -n tests/procure-yearly-report-bootstrap-test.php. No DB connections.
$root=dirname(__DIR__);
$page=$root.'/public/procure/bi/reports/Yearly_PR_Performance_Summary.php';
$_SESSION=array('user_id'=>1); $_GET=array();
define('COMPANY_NAME','Test Company');define('__VPRODUCT_','test');
$source=file_get_contents($page);
$source=str_replace("require_once __DIR__ . '/../../conf/config.php';",'',$source);
chdir(dirname($page));
set_error_handler(function($severity,$message){throw new RuntimeException($message);});
ob_start();eval('?>'.$source);$html=ob_get_clean();restore_error_handler();
if(strpos($html,'id="monthlyTable"')===false)throw new RuntimeException('Yearly table missing');
if(strpos($html,'../../js/ext-3.4.0/resources/css/ext-all.css')===false)throw new RuntimeException('Report CSS missing');
foreach(array('Key_Performance_Indicator.php','Budget_Monitoring_Dashboard_New.php','Report_StatusReply.php') as $name){
 $template=file_get_contents(dirname($page).'/'.$name);
 $template=str_replace("require_once __DIR__ . '/../../conf/config.php';",'',$template);
 set_error_handler(function($severity,$message){throw new RuntimeException($message);});
 ob_start();eval('?>'.$template);ob_end_clean();restore_error_handler();
}
$detail=file_get_contents($root.'/public/procure/bi/api/Rep_DetailByTypeV7.php');
$start=strpos($detail,'$fiscalYear =');$end=strpos($detail,'// ===== fn router',$start);$periodCode=substr($detail,$start,$end-$start);
foreach(array(array(1,2026,10),array(3,2026,12),array(4,2027,1),array(12,2027,9)) as $case){
 $monthbg=$case[0];$_GET=array('yearEn'=>2027,'year'=>($case[0]<=3?2569:2570));eval($periodCode);
 if($year_doc!==$case[1]||$month_doc!==$case[2])throw new RuntimeException('Wrong fiscal detail month');
}
echo "Passed: yearly report renders; October/December/January/September detail periods\n";
