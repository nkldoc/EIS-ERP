<?php
include('../conf/config.php');
if (empty($_SESSION['user_id'])) {
    echo '<script>window.top.location.href="../access/signin.php"</script>'; exit;
}
require_once '../lib/database/DatabaseServer.php';
require_once '../bi/api/ProcurementReportScope.php';
function kpiArabicDigits($v) { return strtr((string)$v,array('๐'=>'0','๑'=>'1','๒'=>'2','๓'=>'3','๔'=>'4','๕'=>'5','๖'=>'6','๗'=>'7','๘'=>'8','๙'=>'9')); }
function kpiHtml($v) { return htmlspecialchars(kpiArabicDigits($v), ENT_QUOTES, 'UTF-8'); }
function kpiThaiDate($value) {
    if (!$value || $value<'2000-01-01') return '';
    $months=array('ม.ค.','ก.พ.','มี.ค.','เม.ย.','พ.ค.','มิ.ย.','ก.ค.','ส.ค.','ก.ย.','ต.ค.','พ.ย.','ธ.ค.');
    return (int)substr($value,8,2).' '.$months[(int)substr($value,5,2)-1].' '.((int)substr($value,0,4)+543);
}
$year=filter_input(INPUT_GET,'year',FILTER_VALIDATE_INT);
if (!$year) $year=(int)date('Y')+((int)date('n')>=10?1:0)+543;
$mode=($_GET['mode'] ?? '')==='working'?'working':'calendar';
$ownerFilterSubmitted=isset($_GET['owner_filter']);
$ownerInput=$_GET['owners'] ?? array();
$selectedOwners=is_array($ownerInput)?array_values(array_unique(array_map('intval',array_filter($ownerInput,'is_scalar')))):array();
$selectedMethod=max(0,(int)($_GET['method'] ?? 0));
$methodFilterSubmitted=isset($_GET['method_filter']);
$methodInput=$_GET['methods'] ?? array();
$selectedMethods=is_array($methodInput)?array_values(array_unique(array_map('intval',array_filter($methodInput,'is_scalar')))):array();
// Keep existing single-method report URLs usable.
if (!$methodFilterSubmitted && $selectedMethod) { $methodFilterSubmitted=true; $selectedMethods=array($selectedMethod); }
$selectedType=max(0,(int)($_GET['contract'] ?? 0));
$selectedTypes=isset($_GET['type_filter'])?array_map('intval',array_filter((array)($_GET['types'] ?? array()),'is_scalar')):array(1,2,3);
$reportView=($_GET['view'] ?? '')==='detail'?'detail':'summary';
$dateFilters=array();
$reportToday=new DateTimeImmutable('now',new DateTimeZone('Asia/Bangkok'));
foreach (array('contract_from','contract_to','egp_from','egp_to') as $key) {
    $defaultDate=$reportToday->format(substr($key,-5)==='_from'?'Y-m-01':'Y-m-d');
    $value=is_string($_GET[$key] ?? null)?$_GET[$key]:$defaultDate;
    $valid=$value==='' || (preg_match('/^\d{4}-\d{2}-\d{2}$/D',$value) && checkdate((int)substr($value,5,2),(int)substr($value,8,2),(int)substr($value,0,4)));
    $dateFilters[$key]=$valid?$value:'';
}
$where=procurementReportScope('s').' AND ('.procurementReportYear('s').')=?';
$params=array($year); $scope='พนักงานทั้งหมด / ทุกสายงาน';
$isExcelExport=($_GET['export'] ?? '')==='xlsx';
// Narrow export rows before the holiday calculation and PHP rendering work.
if ($isExcelExport) {
    foreach(array('contract'=>'c.d_doc_date','egp'=>'s.d_egp_date') as $prefix=>$column) {
        foreach(array('_from'=>'>=','_to'=>'<=') as $suffix=>$operator) {
            if ($dateFilters[$prefix.$suffix]!=='') {
                $where.=' AND CONVERT(date,'.$column.') '.$operator.' ?';
                $params[]=$dateFilters[$prefix.$suffix];
            }
        }
    }
    if ($ownerFilterSubmitted) {
        if (!$selectedOwners) $where.=' AND 1=0';
        else {
            $where.=' AND s.sp_emp_id IN ('.implode(',',array_fill(0,count($selectedOwners),'?')).')';
            $params=array_merge($params,$selectedOwners);
        }
    }
    if ($methodFilterSubmitted) {
        if (!$selectedMethods) $where.=' AND 1=0';
        else {
            $where.=' AND s.tor_type_id IN ('.implode(',',array_fill(0,count($selectedMethods),'?')).')';
            $params=array_merge($params,$selectedMethods);
        }
    }
    if ($selectedType) { $where.=' AND s.i_type_contract=?'; $params[]=$selectedType; }
    if (isset($_GET['type_filter'])) {
        if (!$selectedTypes) $where.=' AND 1=0';
        else {
            $where.=' AND s.i_type_contract IN ('.implode(',',array_fill(0,count($selectedTypes),'?')).')';
            $params=array_merge($params,$selectedTypes);
        }
    }
}
session_write_close();
$rows=array(); $error=''; $owners=array(); $methods=array();
if ($year<2500 || $year>2700) $error='ปีงบประมาณไม่ถูกต้อง';
else {
    $sql="SELECT s.tor_id,s.c_code,s.c_name,s.i_enabled,s.sp_emp_id,s.tor_type_id,s.i_type_contract,s.i_pr_year,s.f_total_amt,
      ISNULL((SELECT TOP 1 d.c_name FROM dbo.sp_emp e INNER JOIN dbo.sp_department d ON d.dc_department_id=e.dc_department_id WHERE e.sp_emp_id=s.sp_emp_id),N'ไม่ระบุ') AS department_name,
      ISNULL((SELECT TOP 1 e.c_name FROM dbo.sp_emp e WHERE e.sp_emp_id=s.sp_emp_id),N'ไม่ระบุ') AS owner_name,
      ISNULL((SELECT TOP 1 m.c_name FROM dbo.sp_type_status m WHERE m.sp_type_status_id=s.tor_type_id),N'ไม่ระบุ') AS method_name,
      CONVERT(varchar(10),s.d_egp_date,23) AS egp_date,
      c.c_code AS contract_code,CONVERT(varchar(10),c.d_doc_date,23) AS contract_date,
      DATEDIFF(day,CONVERT(date,s.d_egp_date),CONVERT(date,c.d_doc_date)) AS calendar_days,
      DATEDIFF(day,CONVERT(date,s.d_egp_date),CONVERT(date,c.d_doc_date))-
      (SELECT COUNT(DISTINCT CONVERT(date,h.d_holiday)) FROM dbo.sp_holiday_dtl h
       WHERE CONVERT(date,h.d_holiday) BETWEEN CONVERT(date,s.d_egp_date) AND CONVERT(date,c.d_doc_date)) AS working_days
      FROM dbo.sp_tor s
      OUTER APPLY (SELECT TOP 1 x.c_code,x.d_doc_date FROM dbo.sp_tor_contract x
       WHERE x.sp_tor_id=s.tor_id AND x.i_enabled=1 AND ISNULL(x.i_notor,0)=0
       ORDER BY x.sp_tor_contract_id DESC) c
      WHERE $where ORDER BY s.c_code,s.tor_id";
    $db=new DatabaseServer(); $stmt=$db->QueryParam($sql,$params);
    if (!$stmt) $error='โหลดรายงานไม่สำเร็จ กรุณาลองใหม่';
    else while ($r=$db->Fetch($stmt)) {
        $owners[(int)$r['sp_emp_id']]=$r['owner_name'];
        $methods[(int)$r['tor_type_id']]=$r['method_name'];
        $rows[]=$r;
    }
}
require_once __DIR__.'/reports/KpiHtmlResult.php';
$population=count($rows); $summary=array(); $totals=array(0,0,0,0); $details=array(); $totalAmount=0;
foreach ($rows as $r) {
    if ($ownerFilterSubmitted && !in_array((int)$r['sp_emp_id'],$selectedOwners,true)) continue;
    if ($methodFilterSubmitted && !in_array((int)$r['tor_type_id'],$selectedMethods,true)) continue;
    if ($selectedType && (int)$r['i_type_contract']!==$selectedType) continue;
    if (isset($_GET['type_filter']) && !in_array((int)$r['i_type_contract'],$selectedTypes,true)) continue;
    $outside=false;
    foreach (array('contract'=>'contract_date','egp'=>'egp_date') as $prefix=>$column) {
        $from=$dateFilters[$prefix.'_from']; $to=$dateFilters[$prefix.'_to'];
        if (($from!=='' && (empty($r[$column]) || $r[$column]<$from)) || ($to!=='' && (empty($r[$column]) || $r[$column]>$to))) $outside=true;
    }
    if ($outside) continue;
    $result=kpiHtmlResult($r,$mode);
    $id=(int)$r['sp_emp_id'];
    if (!isset($summary[$id])) $summary[$id]=array('name'=>$r['owner_name'],'counts'=>array(0,0,0,0));
    $totals[0]++; $totals[$result['bucket']]++;
    $summary[$id]['counts'][0]++; $summary[$id]['counts'][$result['bucket']]++;
    $details[]=array($r,$result);
    $totalAmount+=(float)$r['f_total_amt'];
}
usort($details,function($a,$b){
    foreach(array('department_name','owner_name','c_code') as $key) {
        $cmp=strcmp((string)$a[0][$key],(string)$b[0][$key]); if ($cmp) return $cmp;
    }
    return 0;
});
if (($_GET['export'] ?? '')==='xlsx') {
    if ($error) { http_response_code(500); exit($error); }
    require_once __DIR__.'/reports/KpiXlsx.php';
    $exportRows=array(
        array('มหาวิทยาลัยนวมินทราธิราช คณะแพทยศาสตร์วชิรพยาบาล'),
        array('รายงานสถิติการทำงานบุคลากร', $mode==='working'?'วันทำการ':'วันปฏิทิน','ปีงบประมาณ',$year),
        array('วันที่สัญญา',$dateFilters['contract_from'],$dateFilters['contract_to'],'วันที่ e-GP',$dateFilters['egp_from'],$dateFilters['egp_to']),
        array('สายงาน','ผู้ปฏิบัติงาน','เลข PR','ปี PR','ชื่อเรื่อง','วิธีการดำเนินงาน','ประเภทสัญญา','จำนวนเงิน','วันที่ประกาศแผน e-GP','วันที่ออกเลขสัญญา','เดือน','จำนวนวัน','สถานะ')
    );
    foreach($details as $item) {
        list($r,$result)=$item;
        $exportRows[]=array($r['department_name'],$r['owner_name'],kpiArabicDigits($r['c_code']),empty($r['i_pr_year'])?'':(int)$r['i_pr_year']+543,$r['c_name'],$r['method_name'],array(1=>'สัญญา',2=>'ใบสั่ง',3=>'จะซื้อจะขาย')[(int)$r['i_type_contract']] ?? 'ไม่ระบุ',(float)$r['f_total_amt'],kpiThaiDate($r['egp_date']),kpiThaiDate($r['contract_date']),$r['egp_date']?substr($r['egp_date'],0,7):'',$result['days'],$result['label']);
    }
    $exportRows[]=array('รวมทั้งหมด',$totals[0],'รายการ','','','','',$totalAmount);
    $exportRows[]=array('ผ่าน',$totals[1],'ไม่ผ่าน',$totals[2],'ยังประเมินไม่ได้',$totals[3]);
    foreach($exportRows as &$exportRow) foreach($exportRow as &$value) if (is_string($value)) $value=kpiArabicDigits($value);
    unset($exportRow,$value);
    $content=kpiXlsx($exportRows);
    header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
    header('Content-Disposition: attachment; filename="KPI-'.$year.'.xlsx"');
    header('Cache-Control: no-store');
    echo $content; exit;
}
?>
<!doctype html><html lang="th"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>รายงาน KPI</title>
<style>
body{font:14px Tahoma,sans-serif;background:#f2f5fa;color:#24354b;margin:0;padding:24px}h1{font-size:23px}section{background:white;padding:20px;border:1px solid #dce4ef;border-radius:10px;margin-bottom:16px}form{display:flex;gap:12px;flex-wrap:wrap;align-items:end}label{display:grid;gap:6px}input,select,button{font:inherit;padding:8px;border:1px solid #bccbdf;border-radius:5px}button{cursor:pointer;background:#165bb0;color:white}.cards{display:flex;gap:12px;flex-wrap:wrap;margin-top:18px}.cards div{background:#edf3fc;padding:16px;flex:1;min-width:130px}.cards strong{display:block;font-size:28px;margin-top:8px}.scroll{overflow:auto;max-height:65vh}table{border-collapse:collapse;width:100%}th,td{text-align:left;padding:10px;border-bottom:1px solid #dce4ef;vertical-align:top}th{background:#eef3fa;position:sticky;top:0}.note{color:#566981;line-height:1.8}.error{color:#a22}@media print{body{padding:0;background:white}form{display:none}.scroll{max-height:none;overflow:visible}section{border:0;padding:6px}th{position:static}tr{break-inside:avoid}}
.employee-combo{position:relative;min-width:260px}.employee-combo summary{padding:9px;border:1px solid #bccbdf;border-radius:5px;cursor:pointer;background:white}.employee-panel{position:absolute;z-index:5;top:100%;left:0;background:white;border:1px solid #bccbdf;box-shadow:0 4px 12px #0002;width:340px;max-width:80vw;max-height:320px;overflow:auto;padding:10px}.employee-panel label{display:flex;align-items:center;gap:8px;padding:7px}.employee-actions{display:flex;gap:8px;position:sticky;top:-10px;background:white;padding:8px 0}.employee-panel input{margin:0}
body{padding:6px;font:12px Tahoma,sans-serif;background:#f5f5f5;color:#15428b}h1{font-size:12px;margin:0;padding:6px;background:#dfe8f6;border:1px solid #99bbe8}section{border-radius:0;margin:0 0 10px;padding:18px;background:#dfe8f6;border:1px solid #99bbe8}form{display:block;max-width:1050px;margin:5px 0 15px 100px}form>label,.filter-row{display:flex;align-items:center;gap:8px;margin:7px 0}form>label{justify-content:flex-start}form>label,input,select{font-size:12px}form>label{width:520px}form>label>input,form>label>select{margin-left:auto;width:290px;box-sizing:border-box}.filter-row>span{width:222px;text-align:right;flex-shrink:0}input,select,button{padding:3px 6px;border-radius:0}.employee-combo{min-width:290px}.employee-combo summary{padding:4px;border-radius:0}.choices{display:flex;gap:10px;flex-wrap:wrap}.choices label{display:flex;gap:3px;align-items:center;white-space:nowrap}button{color:#15428b;background:linear-gradient(#fff,#d9e8fb);border:1px solid #99bbe8;margin:4px 0}.cards{display:none}.jasper-report{background:white;color:black;border:1px solid #bbb;padding:20px;font:16px 'TH SarabunPSK','TH Sarabun New',Tahoma,sans-serif}.report-heading{text-align:center;font-size:20px;line-height:1.4}.report-date{float:right}.report-period{font-size:14px}.jasper-table{min-width:1450px}.jasper-table th{background:#fff;color:#000;border:1px solid #777;text-align:center;padding:7px 4px}.jasper-table td{border:1px solid #aaa;padding:5px;vertical-align:top}.jasper-table td:nth-child(5){min-width:250px}.money{text-align:right!important;white-space:nowrap}.report-totals{display:flex;gap:40px;justify-content:flex-end;margin:15px 0;font-weight:bold}.jasper-report .note{font-size:12px}.jasper-report .scroll{max-height:none}@media(max-width:800px){form{margin-left:0}form>label{width:100%;max-width:520px}.filter-row>span{width:120px}.employee-combo{min-width:200px}.report-totals{flex-wrap:wrap;gap:10px}.report-date{float:none;display:block}}@media print{@page{size:A3 landscape;margin:10mm}body>h1,body>section:first-of-type{display:none}.jasper-report{border:0;padding:0}.jasper-table{min-width:0;font-size:12px}.jasper-table td:nth-child(5){min-width:0}.jasper-report .scroll{overflow:visible}thead{display:table-header-group}tfoot{display:table-row-group}}</style></head><body><h1>รายงานสถิติการทำงานบุคลากร (KPI)</h1><section>
<form method="get">
<input type="hidden" name="owner_filter" value="1">
<div class="filter-row"><span>ชื่อพนักงาน:</span><details class="employee-combo"><summary id="employee-caption">เลือกพนักงาน</summary><div class="employee-panel">
<div class="employee-actions"><button type="button" data-employees="all">Select all</button><button type="button" data-employees="none">Deselect all</button></div>
<?php foreach ($owners as $id=>$name): ?><label><input type="checkbox" name="owners[]" value="<?=kpiHtml($id)?>" <?=!$ownerFilterSubmitted || in_array((int)$id,$selectedOwners,true)?'checked':''?>><?=kpiHtml($name)?></label><?php endforeach ?>
<?php if (!$owners): ?><p>ไม่พบพนักงานที่มี PR ในปีนี้</p><?php endif ?>
</div></details></div>
<label>ปีงบประมาณ:<input name="year" type="number" min="2500" max="2700" required value="<?=kpiHtml($year)?>"></label>
<?php foreach(array('contract_from'=>'วันที่ในสัญญา:','contract_to'=>'ถึงวันที่:','egp_from'=>'วันที่ประกาศแผน e-GP:','egp_to'=>'ถึงวันที่:') as $key=>$label): ?>
<label><?=kpiHtml($label)?><input type="date" name="<?=kpiHtml($key)?>" value="<?=kpiHtml($dateFilters[$key])?>"></label>
<?php endforeach ?>
<input type="hidden" name="method_filter" value="1">
<div class="filter-row"><span>วิธีดำเนินงาน:</span><details class="employee-combo" data-caption="วิธีดำเนินงาน"><summary>เลือกวิธีดำเนินงาน</summary><div class="employee-panel">
<div class="employee-actions"><button type="button" data-employees="all">Select all</button><button type="button" data-employees="none">Deselect all</button></div>
<?php foreach ($methods as $id=>$name): ?><label><input type="checkbox" name="methods[]" value="<?=kpiHtml($id)?>" <?=!$methodFilterSubmitted || in_array((int)$id,$selectedMethods,true)?'checked':''?>><?=kpiHtml($name)?></label><?php endforeach ?>
<?php if (!$methods): ?><p>ไม่พบวิธีดำเนินงานในปีนี้</p><?php endif ?>
</div></details></div>
<input type="hidden" name="type_filter" value="1">
<div class="filter-row"><span>ประเภทสัญญา:</span><div class="choices"><?php foreach(array(1=>'สัญญา',2=>'ใบสั่ง',3=>'จะซื้อจะขาย') as $id=>$label): ?><label><input type="checkbox" name="types[]" value="<?=$id?>" <?=in_array($id,$selectedTypes,true)?'checked':''?>><?=kpiHtml($label)?></label><?php endforeach ?></div></div>
<div class="filter-row"><span>รายงาน:</span><div class="choices"><label><input type="radio" name="mode" value="working" <?=$mode==='working'?'checked':''?>>รายงานแบบสรุปรวม KPI (วันทำการ)</label><label><input type="radio" name="mode" value="calendar" <?=$mode==='calendar'?'checked':''?>>รายงานแบบสรุปรวม KPI (นับปฏิทิน)</label></div></div>
<div class="filter-row"><span>แสดงข้อมูล:</span><div class="choices"><label><input type="radio" name="view" value="summary" <?=$reportView==='summary'?'checked':''?>>สรุปรวม KPI</label><label><input type="radio" name="view" value="detail" <?=$reportView==='detail'?'checked':''?>>รายงาน KPI รายละเอียด</label></div></div>
<button type="submit">แสดงรายงาน</button><button type="submit" name="export" value="xlsx">Export Excel</button><button type="button" onclick="window.print()">พิมพ์ / บันทึก PDF</button></form>
<p class="note">ปีงบประมาณ <?=kpiHtml($year)?> • <?=kpiHtml($scope)?> • ชุด PR ก่อนกรอง <?=number_format($population)?> รายการ • เรียกรายงาน <?=kpiHtml(date('d/m/Y H:i'))?><br>
นับ PR ครั้งเดียวตามเกณฑ์ Dashboard: เลข PR มาตรฐาน 13 ตัว ปีงบประมาณจากเลข PR รวมรายการ inactive ตัด no-TOR ประเภทงบ 10 และเลขที่ต่อท้าย /ปี<br>
ใช้สัญญาที่เปิดใช้งานล่าสุดต่อ PR ตาม Dashboard ผ่านเมื่อจำนวนวันน้อยกว่าเกณฑ์ วันทำการหักวันที่ในทะเบียนวันหยุดของระบบ</p>
<?php if ($error): ?><p class="error" role="alert"><?=kpiHtml($error)?></p><?php else: ?>
<div class="cards"><?php foreach(array('PR ทั้งหมด','ผ่าน KPI','ไม่ผ่าน KPI','ยังประเมินไม่ได้') as $i=>$label): ?><div><?=kpiHtml($label)?><strong><?=number_format($totals[$i])?></strong></div><?php endforeach ?></div><?php endif ?></section>
<section class="jasper-report">
<header class="report-heading"><strong>มหาวิทยาลัยนวมินทราธิราช คณะแพทยศาสตร์วชิรพยาบาล</strong><br>รายงานสถิติการทำงานบุคลากร (นับจาก <?=$mode==='working'?'วันทำการ':'ปฏิทิน'?>)<br>นับจากวันที่ประกาศแผน</header>
<p>ชื่อพนักงาน : <?=kpiHtml(!$ownerFilterSubmitted?'ทั้งหมด':implode(', ',array_intersect_key($owners,array_flip($selectedOwners))))?><br>ปีงบประมาณ : <?=kpiHtml($year)?> <span class="report-date">วันที่เรียกรายงาน <?=kpiHtml(kpiThaiDate(date('Y-m-d')))?> <?=date('H:i')?></span></p>
<p class="report-period">วันที่ในสัญญา : <?=kpiHtml(kpiThaiDate($dateFilters['contract_from'])?:'ไม่จำกัด')?> ถึง <?=kpiHtml(kpiThaiDate($dateFilters['contract_to'])?:'ไม่จำกัด')?> • วันที่ประกาศแผน e-GP : <?=kpiHtml(kpiThaiDate($dateFilters['egp_from'])?:'ไม่จำกัด')?> ถึง <?=kpiHtml(kpiThaiDate($dateFilters['egp_to'])?:'ไม่จำกัด')?></p>
<div class="scroll"><table class="jasper-table"><thead><tr><th>สายงาน</th><th>ผู้ปฏิบัติงาน</th><th>เลข PR</th><th>ปี PR</th><th>ชื่อเรื่อง</th><th>วิธีการดำเนินงาน</th><th>ประเภทสัญญา</th><th>จำนวนเงิน</th><th>วันที่ประกาศแผน e-GP</th><th>วันที่ออกเลขสัญญา</th><th>เดือน</th><th>จำนวนวัน</th><th>สถานะ</th></tr></thead><tbody>
<?php $lastDepartment=null; $lastOwner=null; foreach($details as $item): list($r,$result)=$item; $newDepartment=$lastDepartment!==$r['department_name']; $newOwner=$newDepartment || $lastOwner!==$r['owner_name']; ?>
<tr><td><?=$newDepartment?kpiHtml($r['department_name']):''?></td><td><?=$newOwner?kpiHtml($r['owner_name']):''?></td><td><?=kpiHtml($r['c_code'])?></td><td><?=empty($r['i_pr_year'])?'':kpiHtml((int)$r['i_pr_year']+543)?></td><td><?=kpiHtml($r['c_name'])?></td><td><?=kpiHtml($r['method_name'])?></td><td><?=kpiHtml(array(1=>'สัญญา',2=>'ใบสั่ง',3=>'จะซื้อจะขาย')[(int)$r['i_type_contract']] ?? 'ไม่ระบุ')?></td><td class="money"><?=number_format((float)$r['f_total_amt'],2)?></td><td><?=kpiHtml(kpiThaiDate($r['egp_date']))?></td><td><?=kpiHtml(kpiThaiDate($r['contract_date']))?></td><td><?=kpiHtml($r['egp_date']?substr(kpiThaiDate($r['egp_date']),strpos(kpiThaiDate($r['egp_date']),' ')+1):'')?></td><td class="money"><?=kpiHtml($result['days'])?></td><td><?=kpiHtml($result['label'])?></td></tr>
<?php $lastDepartment=$r['department_name']; $lastOwner=$r['owner_name']; endforeach ?>
<?php if (!$details && !$error): ?><tr><td colspan="13">ไม่พบข้อมูลตามเงื่อนไข</td></tr><?php endif ?>
</tbody><tfoot><tr><th colspan="7">รวมทั้งหมด : <?=number_format($totals[0])?> รายการ</th><th class="money"><?=number_format($totalAmount,2)?></th><th colspan="5"></th></tr></tfoot></table></div>
<div class="report-totals"><span>ผ่านทั้งหมด: <?=number_format($totals[1])?> รายการ</span><span>ไม่ผ่านทั้งหมด: <?=number_format($totals[2])?> รายการ</span><span>ยังประเมินไม่ได้: <?=number_format($totals[3])?> รายการ</span></div>
<p class="note">นับ PR แต่ละรายการครั้งเดียวตาม Dashboard • เกณฑ์ผ่าน: น้อยกว่า <?=$mode==='working'?'26 / 40 / 61':'60 / 75 / 100'?> วัน ตามวิธีดำเนินงานและประเภทสัญญา • รายการที่ข้อมูลไม่ครบแสดงเหตุผลในช่องสถานะ</p>
</section>
<div id="report-loading" role="status" aria-live="polite" hidden><div><span class="report-spinner"></span><p>กำลังจัดทำรายงาน กรุณารอสักครู่...</p></div></div>
<style>
.jasper-report{font-family:Tahoma,Arial,sans-serif;font-variant-numeric:lining-nums}.report-heading{font-size:18px}
#report-loading:not([hidden]){position:fixed;inset:0;z-index:9999;background:#ffffffcc;display:flex;align-items:center;justify-content:center;text-align:center;color:#15428b}#report-loading>div{background:white;border:1px solid #99bbe8;padding:30px 45px;box-shadow:0 4px 18px #0002}.report-spinner{display:inline-block;width:34px;height:34px;border:4px solid #dbe7f7;border-top-color:#165bb0;border-radius:50%;animation:report-spin .8s linear infinite}@keyframes report-spin{to{transform:rotate(360deg)}}@media print{#report-loading{display:none!important}}
</style><script>
(function(){
    document.querySelectorAll('.employee-combo').forEach(function(combo){
    var boxes=Array.from(combo.querySelectorAll('input[type="checkbox"]'));
    function caption(){
        var n=boxes.filter(function(b){return b.checked;}).length;
        var label=combo.dataset.caption || 'พนักงาน';
        combo.querySelector('summary').textContent=label+': '+(n===0?'ไม่ได้เลือก':n===boxes.length?'ทั้งหมด ('+n+')':'เลือก '+n+' รายการ');
    }
    combo.addEventListener('change',caption);
    combo.querySelectorAll('[data-employees]').forEach(function(button){
        button.addEventListener('click',function(){boxes.forEach(function(b){b.checked=button.dataset.employees==='all';});caption();});
    });
    document.addEventListener('click',function(e){if(!combo.contains(e.target))combo.open=false;});
    caption();
    });
    var form=document.querySelector('form');
    var loading=document.getElementById('report-loading');
    form.addEventListener('submit',async function(e){
        if(e.submitter && e.submitter.name==='export') {
            e.preventDefault();
            if(form.getAttribute('aria-busy')==='true')return;
            loading.hidden=false;form.setAttribute('aria-busy','true');
            var button=e.submitter;button.disabled=true;
            try {
                var query=new URLSearchParams(new FormData(form));query.set('export','xlsx');
                var response=await fetch(window.location.pathname+'?'+query.toString(),{credentials:'same-origin'});
                if(!response.ok || !(response.headers.get('Content-Type')||'').includes('spreadsheetml'))throw new Error('ส่งออกไม่สำเร็จ กรุณาลองใหม่หรือตรวจสอบการเข้าสู่ระบบ');
                var blob=await response.blob(),url=URL.createObjectURL(blob),link=document.createElement('a');
                link.href=url;link.download='KPI-'+form.elements.year.value+'.xlsx';document.body.appendChild(link);link.click();link.remove();
                setTimeout(function(){URL.revokeObjectURL(url);},60000);
            } catch(error) {alert(error.message);}
            finally {loading.hidden=true;form.removeAttribute('aria-busy');button.disabled=false;}
            return;
        }
        loading.hidden=false;
        form.setAttribute('aria-busy','true');
    });
    window.addEventListener('pageshow',function(){loading.hidden=true;form.removeAttribute('aria-busy');});
})();
</script></body></html>
