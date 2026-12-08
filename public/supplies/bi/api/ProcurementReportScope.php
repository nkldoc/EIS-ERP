<?php
// Shared population for the dashboard, yearly totals, funding and drilldowns.
function procurementReportYear($alias) {
    return "CASE WHEN TRY_CONVERT(INT,$alias.i_yyyy)<2500 THEN TRY_CONVERT(INT,$alias.i_yyyy)+543 ELSE TRY_CONVERT(INT,$alias.i_yyyy) END";
}
function procurementReportMonth($alias) {
    return "TRY_CONVERT(INT,SUBSTRING($alias.c_code,7,2))";
}
function procurementReportScope($alias) {
    $month = procurementReportMonth($alias);
    $year = procurementReportYear($alias);
    // A current-year child PR remains eligible; prior-year rollovers do not.
    return "$alias.i_enabled=1 AND ISNULL($alias.i_type_bg,0) NOT IN(2,3,8,10,12)
        AND ISNULL($alias.i_is_notor,0)=0 AND $alias.c_code LIKE 'PR%'
        AND RTRIM($alias.c_code) NOT LIKE '%/[2-9][0-9][0-9][0-9]'
        AND $month BETWEEN 1 AND 12
        AND TRY_CONVERT(INT,SUBSTRING($alias.c_code,3,4)) + CASE WHEN $month>=10 THEN 1 ELSE 0 END = ($year)";
}
function procurementReportPeriodKey($alias) {
    // Blank/zero installment numbers are not evidence that two rows are one installment.
    return "CASE WHEN ISNULL($alias.i_period,0)>0 THEN CONCAT('period:', $alias.i_period)
        ELSE CONCAT('row:', $alias.sp_tor_hdr_period_id) END";
}
