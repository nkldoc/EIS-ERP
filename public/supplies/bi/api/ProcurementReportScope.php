<?php
// Shared population for the dashboard, yearly totals, funding and drilldowns.
function procurementReportYear($alias) {
    $month = procurementReportMonth($alias);
    return "TRY_CONVERT(INT,SUBSTRING($alias.c_code,3,4)) + CASE WHEN $month>=10 THEN 1 ELSE 0 END";
}
function procurementReportMonth($alias) {
    return "TRY_CONVERT(INT,SUBSTRING($alias.c_code,7,2))";
}
function procurementReportScope($alias) {
    $month = procurementReportMonth($alias);
    $year = procurementReportYear($alias);
    // Count issued PR numbers, including inactive and pre-budget documents.
    // Exact base codes exclude rollover /BE-year documents and malformed numbers.
    return "ISNULL($alias.i_type_bg,0)<>10 AND ISNULL($alias.i_is_notor,0)=0
        AND LEN(RTRIM($alias.c_code))=13 AND $alias.c_code LIKE 'PR%'
        AND SUBSTRING($alias.c_code,3,11) NOT LIKE '%[^0-9]%'
        AND $month BETWEEN 1 AND 12
        AND TRY_CONVERT(INT,SUBSTRING($alias.c_code,3,4)) + CASE WHEN $month>=10 THEN 1 ELSE 0 END = ($year)";
}
function procurementReportPeriodKey($alias) {
    // Blank/zero installment numbers are not evidence that two rows are one installment.
    return "CASE WHEN ISNULL($alias.i_period,0)>0 THEN CONCAT('period:', $alias.i_period)
        ELSE CONCAT('row:', $alias.sp_tor_hdr_period_id) END";
}
