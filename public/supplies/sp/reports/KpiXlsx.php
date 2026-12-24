<?php
function kpiXlsx($rows, $dataRowCount=null) {
    $sheet='<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><sheetViews><sheetView workbookViewId="0"><pane ySplit="1" topLeftCell="A2" activePane="bottomLeft" state="frozen"/></sheetView></sheetViews><sheetData>';
    foreach ($rows as $i=>$row) {
        $sheet.='<row r="'.($i+1).'">';
        foreach (array_values($row) as $j=>$v) {
            $ref=chr(65+$j).($i+1);
            $sheet.=(is_int($v)||is_float($v))?'<c r="'.$ref.'"><v>'.$v.'</v></c>':'<c r="'.$ref.'" t="inlineStr"><is><t xml:space="preserve">'.htmlspecialchars((string)$v,ENT_XML1|ENT_QUOTES,'UTF-8').'</t></is></c>';
        }
        $sheet.='</row>';
    }
    $sheet.='</sheetData>';
    if ($dataRowCount!==null && !empty($rows[0])) {
        $lastColumn=chr(64+count($rows[0]));
        $sheet.='<autoFilter ref="A1:'.$lastColumn.(max(0,(int)$dataRowCount)+1).'"/>';
    }
    $sheet.='</worksheet>';
    $path=tempnam(sys_get_temp_dir(),'kpi_');
    if ($path===false) throw new RuntimeException('Cannot create export');
    try {
        $zip=new ZipArchive();
        if ($zip->open($path,ZipArchive::OVERWRITE)!==true) throw new RuntimeException('Cannot open export');
        $parts=array(
          '[Content_Types].xml'=>'<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"><Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/><Default Extension="xml" ContentType="application/xml"/><Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/><Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/></Types>',
          '_rels/.rels'=>'<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/></Relationships>',
          'xl/workbook.xml'=>'<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"><sheets><sheet name="KPI" sheetId="1" r:id="rId1"/></sheets></workbook>',
          'xl/_rels/workbook.xml.rels'=>'<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/></Relationships>',
          'xl/worksheets/sheet1.xml'=>$sheet);
        foreach($parts as $name=>$xml) if (!$zip->addFromString($name,'<?xml version="1.0" encoding="UTF-8"?>'.$xml)) throw new RuntimeException('Cannot write export');
        if (!$zip->close()) throw new RuntimeException('Cannot save export');
        return file_get_contents($path);
    } finally { unlink($path); }
}
