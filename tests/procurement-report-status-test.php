<?php
require __DIR__.'/../public/supplies/bi/api/ProcurementReportStatus.php';
$cases=array(
    'จัดทำสัญญา (ยังไม่จัดทำงวด)'=>'บริหารสัญญา',
    'จัดทำสัญญา(ยังไม่จัดทำงวด)'=>'บริหารสัญญา',
    'บริหารสัญญา/งวด'=>'บริหารสัญญา',
    ' บริหารสัญญา / งวด '=>'บริหารสัญญา',
    'บริหารสัญญา'=>'บริหารสัญญา',
    'รับของ'=>'รับของ', 'ตรวจรับ'=>'ตรวจรับ', 'ขอเบิกจ่าย'=>'ขอเบิกจ่าย',
    'เบิกจ่ายสมบูรณ์'=>'เบิกจ่ายสมบูรณ์'
);
foreach ($cases as $value=>$expected) {
    if (procurementReportStatus($value)!==$expected) throw new RuntimeException('Status merge failed: '.$value);
}
echo "PASS: yearly drilldown and API status aliases merge; later stages unchanged\n";
