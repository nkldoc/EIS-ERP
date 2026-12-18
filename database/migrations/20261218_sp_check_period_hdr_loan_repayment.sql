/* Apply separately in each supplies/procure application database.
   Persist the inspection checkbox for loan repayment. Existing rows default to off. */
IF COL_LENGTH('dbo.sp_check_period_hdr', 'i_loan_repayment') IS NULL
BEGIN
    ALTER TABLE dbo.sp_check_period_hdr
        ADD i_loan_repayment BIT NOT NULL
        CONSTRAINT DF_sp_check_period_hdr_loan_repayment DEFAULT (0) WITH VALUES;
END;
GO
