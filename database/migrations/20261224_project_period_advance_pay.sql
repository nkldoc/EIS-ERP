-- Apply to the procure application's database before enabling advance-funded period saves.
-- Explicit metadata for the project period; independent of checking.i_reserve_pay.
IF COL_LENGTH('dbo.sp_tor_hdr_period', 'i_project_advance_pay') IS NULL
BEGIN
    ALTER TABLE dbo.sp_tor_hdr_period ADD i_project_advance_pay bit NOT NULL
        CONSTRAINT DF_sp_tor_hdr_period_project_advance DEFAULT (0) WITH VALUES;
END;
