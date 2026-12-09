<?php
// Four disjoint groups cover every active document.
function procurementYearlyStatusExpression($alias)
{
    return "CASE WHEN ISNULL($alias.i_enabled,0)<>1 OR $alias.i_type_bg IN (2,3,8,10,12) OR ISNULL($alias.i_is_notor,0)<>0 THEN 'other'
        WHEN $alias.i_type_bg=1 AND ISNULL($alias.sp_emp_id,0)>0 THEN 'assigned'
        WHEN $alias.i_type_bg=1 THEN 'unassigned' ELSE 'other' END";
}
function procurementYearlyStatusCondition($alias)
{
    if (!isset($_REQUEST['assignment_status'])) return '';
    $allowed = array('unassigned', 'assigned', 'continuing', 'other');
    $selected = array_intersect(explode(',', (string)$_REQUEST['assignment_status']), $allowed);
    $parts = array();
    foreach ($selected as $status) {
        $parts[] = '(' . procurementYearlyStatusExpression($alias) . ") = '$status'";
    }
    return ' AND (' . ($parts ? implode(' OR ', $parts) : '1=0') . ')';
}
