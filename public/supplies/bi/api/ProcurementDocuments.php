<?php
// Read document references in batches without multiplying the PR population.
function procurementDocumentsEnrich($rows, $fetch) {
    $indexes=array();
    foreach ($rows as $i=>$row) { $indexes[intval($row['tor_id'])]=$i; $rows[$i]['document_records']=array(); }
    foreach (array_chunk(array_keys($indexes),400) as $ids) {
        $marks=implode(',',array_fill(0,count($ids),'?'));
        $docs=$fetch("SELECT DISTINCT c.sp_tor_id,c.sp_tor_contract_id,c.c_code AS contract_code,
            p.sp_tor_hdr_period_id,p.i_period,h.sp_check_period_hdr_id,
            h.c_arrive_code AS arrival_code,h.c_code AS inspection_code,h.c_code_debt AS debt_code
            FROM dbo.sp_tor_contract c
            LEFT JOIN dbo.sp_tor_hdr_period p ON p.sp_tor_contract_id=c.sp_tor_contract_id AND p.i_enabled=1
            LEFT JOIN dbo.sp_check_period_hdr h ON h.sp_tor_hdr_period_id=p.sp_tor_hdr_period_id AND h.i_enabled=1
            WHERE c.i_enabled=1 AND ISNULL(c.i_notor,0)=0 AND c.sp_tor_id IN ($marks)
            ORDER BY c.sp_tor_id,c.sp_tor_contract_id,p.i_period,p.sp_tor_hdr_period_id,h.sp_check_period_hdr_id",$ids);
        foreach ($docs as $doc) {
            $id=intval($doc['sp_tor_id']);
            if (isset($indexes[$id])) $rows[$indexes[$id]]['document_records'][]=$doc;
        }
    }
    return $rows;
}
