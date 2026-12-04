<?php
// Display normalization only; original workflow/event records remain intact.
function procurementReportStatus($value) {
    $status=trim((string)$value);
    if (preg_match('/^(?:จัดทำสัญญา\s*\(\s*ยังไม่จัดทำงวด\s*\)|บริหารสัญญา\s*\/\s*งวด)$/u',$status)) {
        return 'บริหารสัญญา';
    }
    return $status;
}
