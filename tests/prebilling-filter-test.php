<?php
// php -n tests/prebilling-filter-test.php; evaluates filter construction without SQL Server.
$source = file_get_contents(__DIR__ . '/../public/supplies/sp/tor/api/List_SpPreBilling.php');
$start = strpos($source, '    if ($i_status_checking == 4) {');
$end = strpos($source, '    $sqlTempTable = ', $start);
$filter = substr($source, $start, $end - $start);
foreach (array(1, 2, 3, 4) as $i_status_checking) {
    $dateConfig = "convert(varchar,'2026-12-04')";
    $wh = ' and a.c_name like ?';
    $d_doc_arrive_dt = null;
    eval($filter);
    $sql = $wh . $d_doc_arrive_dt;
    if (strpos($sql, 'and a.c_name like ?') === false) {
        throw new RuntimeException('Search condition lost');
    }
    if ($i_status_checking === 4) {
        foreach (array('a.i_status_checking = 1', 'isnull(a.po_working_hdr_id,0) = 0', 'not exists', 'wd.i_enable = 1') as $condition) {
            if (strpos($sql, $condition) === false) throw new RuntimeException('Missing ' . $condition);
        }
        if (strpos($sql, 'i_status_billing') !== false || strpos($sql, 'd_doc_arrive_dt') !== false) {
            throw new RuntimeException('Unbilled filter must include all billing stages/rounds');
        }
    } elseif ($i_status_checking === 2) {
        if (strpos($sql, 'a.i_status_billing>=4') === false) throw new RuntimeException('Sent billing filter changed');
    } else {
        if (strpos($sql, 'isnull(a.i_status_billing,0)=0') === false) throw new RuntimeException('Pending billing filter changed');
    }
}
echo "PASS: all 4 prebilling search filters\n";
