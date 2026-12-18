<?php
function checkingHasLoanRepaymentColumn($db) {
    return intval($db->GetDataBySQL("SELECT COL_LENGTH('dbo.sp_check_period_hdr','i_loan_repayment')", array())) > 0;
}
