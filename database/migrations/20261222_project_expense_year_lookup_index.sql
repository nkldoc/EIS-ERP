-- Run against NMU_EIS after reviewing existing indexes and the execution plan.
-- This migration is not run by the application.
USE [NMU_EIS];
GO
SET ANSI_NULLS ON;
SET QUOTED_IDENTIFIER ON;
SET ANSI_PADDING ON;
SET ANSI_WARNINGS ON;
SET CONCAT_NULL_YIELDS_NULL ON;
SET ARITHABORT ON;
SET NUMERIC_ROUNDABORT OFF;
GO
IF NOT EXISTS (SELECT 1 FROM sys.indexes
    WHERE object_id=OBJECT_ID(N'dbo.bg_down_temp_dc_expense')
      AND name=N'IX_bg_down_temp_dc_expense_project_year')
BEGIN
    CREATE NONCLUSTERED INDEX IX_bg_down_temp_dc_expense_project_year
    ON dbo.bg_down_temp_dc_expense(i_year,bg_expense_id)
    INCLUDE(c_name)
    WHERE i_step=4;
END;
GO
