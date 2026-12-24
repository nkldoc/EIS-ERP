<?php
// One result per issued PR; missing/invalid dates are not KPI failures.
function kpiHtmlResult($row, $mode) {
    $method=(int)$row['tor_type_id']; $type=(int)$row['i_type_contract'];
    $limit=null;
    if (in_array($type,array(1,2,3),true)) {
        if ($method===4) $limit=$mode==='working'?61:100;
        elseif (in_array($method,array(1,3),true)) $limit=$mode==='working'?($type===2?26:40):($type===2?60:75);
    }
    $days=$row[$mode==='working'?'working_days':'calendar_days'];
    $reason='';
    if ((int)$row['i_enabled']!==1) $reason='PR ยกเลิก/ไม่ใช้งาน';
    elseif (empty($row['contract_code']) || empty($row['contract_date']) || $row['contract_date']<'2000-01-01') $reason='ยังไม่มีข้อมูลสัญญาที่สมบูรณ์';
    elseif (empty($row['egp_date']) || $row['egp_date']<'2000-01-01') $reason='ยังไม่มีวัน e-GP ที่ถูกต้อง';
    elseif ($row['egp_date']>$row['contract_date'] || $days===null || $days<0) $reason='วันที่ไม่ถูกลำดับ';
    elseif ($limit===null) $reason='ยังไม่มีเกณฑ์สำหรับวิธี/ประเภทสัญญานี้';
    return array('bucket'=>$reason!==''?3:($days<$limit?1:2),
        'label'=>$reason!==''?'ยังประเมินไม่ได้: '.$reason:($days<$limit?'ผ่าน':'ไม่ผ่าน'),
        'days'=>$reason!==''?'—':(int)$days,'limit'=>$limit===null?'—':$limit);
}
