-- 2026-12-03: หมายเหตุจากชีตแผน 05 (เช่น รอวาระเงินบริจาค) และแหล่งเงินของแผนที่ยังไม่มีการจอง
IF COL_LENGTH('dbo.sp_plan_budget', 'c_sheet_remark') IS NULL
    ALTER TABLE dbo.sp_plan_budget ADD c_sheet_remark NVARCHAR(500) NULL;
GO
IF COL_LENGTH('dbo.sp_plan_budget', 'd_sheet_reserve_date') IS NULL
    ALTER TABLE dbo.sp_plan_budget ADD d_sheet_reserve_date DATE NULL;
GO
IF COL_LENGTH('dbo.sp_plan_budget', 'c_sheet_category') IS NULL
    ALTER TABLE dbo.sp_plan_budget ADD c_sheet_category NVARCHAR(100) NULL;
GO