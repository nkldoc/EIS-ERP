-- One-time initialization: classify ALL existing rows as Excel uploads (2).
-- Run once before using the new input-source tracking.
-- New manual entries default to 0; API imports use 1; Excel imports use 2.
-- Do not rerun after new manual/API records have been created.
USE [NMU_ERP];
GO
SET XACT_ABORT ON;
BEGIN TRANSACTION;

IF COL_LENGTH('dbo.sp_tor_period_bill', 'i_input_type') IS NULL
BEGIN
    ALTER TABLE dbo.sp_tor_period_bill ADD i_input_type TINYINT NULL
        CONSTRAINT DF_sp_tor_period_bill_input_type DEFAULT (0);
END;

IF COL_LENGTH('dbo.sp_tor_period_bill_receive', 'i_input_type') IS NULL
BEGIN
    ALTER TABLE dbo.sp_tor_period_bill_receive ADD i_input_type TINYINT NULL
        CONSTRAINT DF_sp_tor_period_bill_receive_input_type DEFAULT (0);
END;

-- Dynamic SQL also supports columns added earlier in this same batch.
EXEC sys.sp_executesql N'UPDATE dbo.sp_tor_period_bill SET i_input_type = 2;';
EXEC sys.sp_executesql N'UPDATE dbo.sp_tor_period_bill_receive SET i_input_type = 2;';

COMMIT TRANSACTION;
GO
