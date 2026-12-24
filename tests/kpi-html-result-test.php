<?php
require __DIR__.'/../public/supplies/sp/reports/KpiHtmlResult.php';
function checkKpi($ok) { if (!$ok) throw new RuntimeException('KPI regression failed'); }
$r=array('tor_type_id'=>1,'i_type_contract'=>2,'i_enabled'=>1,'contract_code'=>'C1','contract_date'=>'2026-12-20','egp_date'=>'2026-12-01','working_days'=>25,'calendar_days'=>59);
checkKpi(kpiHtmlResult($r,'calendar')['bucket']===1);
$r['calendar_days']=60; checkKpi(kpiHtmlResult($r,'calendar')['bucket']===2);
checkKpi(kpiHtmlResult($r,'working')['bucket']===1);
$r['working_days']=26; checkKpi(kpiHtmlResult($r,'working')['bucket']===2);
$r['egp_date']=null; checkKpi(kpiHtmlResult($r,'calendar')['bucket']===3);
$r['egp_date']='2026-12-21'; checkKpi(kpiHtmlResult($r,'calendar')['bucket']===3);
$r['egp_date']='2026-12-01'; $r['i_enabled']=2; checkKpi(kpiHtmlResult($r,'calendar')['bucket']===3);
$r['i_enabled']=1; $r['tor_type_id']=99; checkKpi(kpiHtmlResult($r,'calendar')['bucket']===3);
$r['tor_type_id']=4; $r['calendar_days']=99; checkKpi(kpiHtmlResult($r,'calendar')['bucket']===1);
$r['calendar_days']=100; checkKpi(kpiHtmlResult($r,'calendar')['bucket']===2);
echo "KPI HTML result tests passed\n";
