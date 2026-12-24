<?php
require __DIR__.'/../public/supplies/sp/reports/KpiXlsx.php';
$bytes=kpiXlsx(array(array('เลข PR','จำนวนเงิน'),array('PR25691200027',123.5),array('=1+1','ทดสอบ & ตรวจสอบ'),array(),array('รวม',123.5)),2);
$path=tempnam(sys_get_temp_dir(),'kpi_test_');
try {
    file_put_contents($path,$bytes); $zip=new ZipArchive();
    if ($zip->open($path)!==true) throw new RuntimeException('Invalid XLSX');
    foreach(array('[Content_Types].xml','_rels/.rels','xl/workbook.xml','xl/_rels/workbook.xml.rels','xl/worksheets/sheet1.xml') as $part) {
        $xml=$zip->getFromName($part);
        if (!$xml || !simplexml_load_string($xml)) throw new RuntimeException('Invalid XML part');
    }
    $sheet=$zip->getFromName('xl/worksheets/sheet1.xml');
    if (strpos($sheet,'<autoFilter ref="A1:B3"/>')===false || strpos($sheet,'state="frozen"')===false) throw new RuntimeException('Filter range must exclude totals and freeze the header');
    if (strpos($sheet,'PR25691200027')===false || strpos($sheet,'<v>123.5</v>')===false || strpos($sheet,'<f>')!==false) throw new RuntimeException('Wrong cell values/types');
    $zip->close(); echo "KPI XLSX tests passed\n";
} finally { unlink($path); }
