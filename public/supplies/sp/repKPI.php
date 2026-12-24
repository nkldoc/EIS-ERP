<?php
include('../conf/config.php');
if (empty($_SESSION['user_id'])) {
    echo '<script>window.top.location.href="../access/signin.php"</script>'; exit;
}
require_once '../lib/database/DatabaseServer.php';
require_once '../bi/api/ProcurementReportScope.php';
function kpiHtml($v) { return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8'); }
$year=filter_input(INPUT_GET,'year',FILTER_VALIDATE_INT);
if (!$year) $year=(int)date('Y')+((int)date('n')>=10?1:0)+543;
$mode=($_GET['mode'] ?? '')==='working'?'working':'calendar';
$ownerFilterSubmitted=isset($_GET['owner_filter']);
$ownerInput=$_GET['owners'] ?? array();
$selectedOwners=is_array($ownerInput)?array_values(array_unique(array_map('intval',array_filter($ownerInput,'is_scalar')))):array();
$selectedMethod=max(0,(int)($_GET['method'] ?? 0));
$selectedType=max(0,(int)($_GET['contract'] ?? 0));
$where=procurementReportScope('s').' AND ('.procurementReportYear('s').')=?';
$params=array($year); $scope='พนักงานทั้งหมด / ทุกสายงาน';
session_write_close();
$rows=array(); $error=''; $owners=array(); $methods=array();
if ($year<2500 || $year>2700) $error='ปีงบประมาณไม่ถูกต้อง';
else {
    $sql="SELECT s.tor_id,s.c_code,s.c_name,s.i_enabled,s.sp_emp_id,s.tor_type_id,s.i_type_contract,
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
$population=count($rows); $summary=array(); $totals=array(0,0,0,0); $details=array();
foreach ($rows as $r) {
    if ($ownerFilterSubmitted && !in_array((int)$r['sp_emp_id'],$selectedOwners,true)) continue;
    if ($selectedMethod && (int)$r['tor_type_id']!==$selectedMethod) continue;
    if ($selectedType && (int)$r['i_type_contract']!==$selectedType) continue;
    $result=kpiHtmlResult($r,$mode);
    $id=(int)$r['sp_emp_id'];
    if (!isset($summary[$id])) $summary[$id]=array('name'=>$r['owner_name'],'counts'=>array(0,0,0,0));
    $totals[0]++; $totals[$result['bucket']]++;
    $summary[$id]['counts'][0]++; $summary[$id]['counts'][$result['bucket']]++;
    $details[]=array($r,$result);
}
?>
<!doctype html><html lang="th"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>รายงาน KPI</title>
<style>
body{font:14px Tahoma,sans-serif;background:#f2f5fa;color:#24354b;margin:0;padding:24px}h1{font-size:23px}section{background:white;padding:20px;border:1px solid #dce4ef;border-radius:10px;margin-bottom:16px}form{display:flex;gap:12px;flex-wrap:wrap;align-items:end}label{display:grid;gap:6px}input,select,button{font:inherit;padding:8px;border:1px solid #bccbdf;border-radius:5px}button{cursor:pointer;background:#165bb0;color:white}.cards{display:flex;gap:12px;flex-wrap:wrap;margin-top:18px}.cards div{background:#edf3fc;padding:16px;flex:1;min-width:130px}.cards strong{display:block;font-size:28px;margin-top:8px}.scroll{overflow:auto;max-height:65vh}table{border-collapse:collapse;width:100%}th,td{text-align:left;padding:10px;border-bottom:1px solid #dce4ef;vertical-align:top}th{background:#eef3fa;position:sticky;top:0}.note{color:#566981;line-height:1.8}.error{color:#a22}@media print{body{padding:0;background:white}form{display:none}.scroll{max-height:none;overflow:visible}section{border:0;padding:6px}th{position:static}tr{break-inside:avoid}}
.employee-combo{position:relative;min-width:260px}.employee-combo summary{padding:9px;border:1px solid #bccbdf;border-radius:5px;cursor:pointer;background:white}.employee-panel{position:absolute;z-index:5;top:100%;left:0;background:white;border:1px solid #bccbdf;box-shadow:0 4px 12px #0002;width:340px;max-width:80vw;max-height:320px;overflow:auto;padding:10px}.employee-panel label{display:flex;align-items:center;gap:8px;padding:7px}.employee-actions{display:flex;gap:8px;position:sticky;top:-10px;background:white;padding:8px 0}.employee-panel input{margin:0}
</style></head><body><h1>รายงานสถิติการทำงานบุคลากร (KPI)</h1><section>
<form method="get">
<label>ปีงบประมาณ (พ.ศ.)<input name="year" type="number" min="2500" max="2700" required value="<?=kpiHtml($year)?>"></label>
<input type="hidden" name="owner_filter" value="1">
<details class="employee-combo"><summary id="employee-caption">เลือกพนักงาน</summary><div class="employee-panel">
<div class="employee-actions"><button type="button" data-employees="all">Select all</button><button type="button" data-employees="none">Deselect all</button></div>
<?php foreach ($owners as $id=>$name): ?><label><input type="checkbox" name="owners[]" value="<?=kpiHtml($id)?>" <?=!$ownerFilterSubmitted || in_array((int)$id,$selectedOwners,true)?'checked':''?>><?=kpiHtml($name)?></label><?php endforeach ?>
<?php if (!$owners): ?><p>ไม่พบพนักงานที่มี PR ในปีนี้</p><?php endif ?>
</div></details>
<?php foreach (array('method'=>array('วิธีดำเนินงาน',$methods,$selectedMethod),'contract'=>array('ประเภทสัญญา',array(1=>'สัญญา',2=>'ใบสั่ง',3=>'จะซื้อจะขาย'),$selectedType)) as $key=>$filter): ?>
<label><?=kpiHtml($filter[0])?><select name="<?=kpiHtml($key)?>"><option value="0">ทั้งหมดตามสิทธิ์</option><?php foreach ($filter[1] as $id=>$name): ?><option value="<?=kpiHtml($id)?>" <?=$filter[2]==$id?'selected':''?>><?=kpiHtml($name)?></option><?php endforeach ?></select></label>
<?php endforeach ?>
<label>การนับวัน<select name="mode"><option value="calendar" <?=$mode==='calendar'?'selected':''?>>วันปฏิทิน (60/75/100 วัน)</option><option value="working" <?=$mode==='working'?'selected':''?>>วันทำการ (26/40/61 วัน)</option></select></label>
<button type="submit">แสดงรายงาน</button><button type="button" onclick="window.print()">พิมพ์ / บันทึก PDF</button></form>
<p class="note">ปีงบประมาณ <?=kpiHtml($year)?> • <?=kpiHtml($scope)?> • ชุด PR ก่อนกรอง <?=number_format($population)?> รายการ • เรียกรายงาน <?=kpiHtml(date('d/m/Y H:i'))?><br>
นับ PR ครั้งเดียวตามเกณฑ์ Dashboard: เลข PR มาตรฐาน 13 ตัว ปีงบประมาณจากเลข PR รวมรายการ inactive ตัด no-TOR ประเภทงบ 10 และเลขที่ต่อท้าย /ปี<br>
ใช้สัญญาที่เปิดใช้งานล่าสุดต่อ PR ตาม Dashboard ผ่านเมื่อจำนวนวันน้อยกว่าเกณฑ์ วันทำการหักวันที่ในทะเบียนวันหยุดของระบบ</p>
<?php if ($error): ?><p class="error" role="alert"><?=kpiHtml($error)?></p><?php else: ?>
<div class="cards"><?php foreach(array('PR ทั้งหมด','ผ่าน KPI','ไม่ผ่าน KPI','ยังประเมินไม่ได้') as $i=>$label): ?><div><?=kpiHtml($label)?><strong><?=number_format($totals[$i])?></strong></div><?php endforeach ?></div><?php endif ?></section>
<section><h2>สรุปตามผู้รับผิดชอบ</h2><div class="scroll"><table><thead><tr><th>ผู้รับผิดชอบ</th><th>PR ทั้งหมด</th><th>ผ่าน</th><th>ไม่ผ่าน</th><th>ยังประเมินไม่ได้</th></tr></thead><tbody><?php foreach($summary as $s): ?><tr><td><?=kpiHtml($s['name'])?></td><?php foreach($s['counts'] as $n): ?><td><?=number_format($n)?></td><?php endforeach ?></tr><?php endforeach ?></tbody></table></div></section>
<section><h2>รายละเอียด PR</h2><p class="note">ผ่าน + ไม่ผ่าน + ยังประเมินไม่ได้ = PR ทั้งหมด รายการที่ข้อมูลไม่ครบหรือไม่ใช้งานยังอยู่ในยอด PR และแสดงเหตุผลที่ประเมินไม่ได้</p><div class="scroll"><table><thead><tr><th>PR / ชื่อเรื่อง</th><th>ผู้รับผิดชอบ</th><th>วิธีดำเนินงาน</th><th>สัญญาล่าสุด</th><th>วัน e-GP</th><th>วันสัญญา</th><th>จำนวนวัน / เกณฑ์</th><th>ผล KPI</th></tr></thead><tbody>
<?php foreach($details as $item): list($r,$result)=$item; ?><tr><td><?=kpiHtml($r['c_code'])?><br><?=kpiHtml($r['c_name'])?></td><td><?=kpiHtml($r['owner_name'])?></td><td><?=kpiHtml($r['method_name'])?></td><td><?=kpiHtml($r['contract_code'])?></td><td><?=kpiHtml($r['egp_date'])?></td><td><?=kpiHtml($r['contract_date'])?></td><td><?=kpiHtml($result['days'])?> / <?=kpiHtml($result['limit'])?></td><td><?=kpiHtml($result['label'])?></td></tr><?php endforeach ?>
<?php if (!$details && !$error): ?><tr><td colspan="8">ไม่พบข้อมูลตามเงื่อนไข</td></tr><?php endif ?></tbody></table></div></section><script>
(function(){
    var combo=document.querySelector('.employee-combo');
    var boxes=Array.from(combo.querySelectorAll('input[type="checkbox"]'));
    function caption(){
        var n=boxes.filter(function(b){return b.checked;}).length;
        document.getElementById('employee-caption').textContent=n===0?'พนักงาน: ไม่ได้เลือก':n===boxes.length?'พนักงาน: ทั้งหมด ('+n+')':'พนักงาน: เลือก '+n+' คน';
    }
    combo.addEventListener('change',caption);
    combo.querySelectorAll('[data-employees]').forEach(function(button){
        button.addEventListener('click',function(){boxes.forEach(function(b){b.checked=button.dataset.employees==='all';});caption();});
    });
    document.addEventListener('click',function(e){if(!combo.contains(e.target))combo.open=false;});
    caption();
})();
</script></body></html>
