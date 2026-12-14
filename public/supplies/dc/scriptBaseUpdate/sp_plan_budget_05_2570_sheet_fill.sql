/* แผน 05 ปี 2570: เติมข้อมูลจาก Google Sheet (ดึงเมื่อ 11/12/2569)
   แหล่งเงิน (เฉพาะแผนที่ยังว่าง), หมายเหตุ, วันที่จองเงิน, หมวดเงิน
   ไม่แตะสถานะ เลข PR และวงเงิน
   ต้องรัน database/migrations/2026-12-03_sp_plan_budget_sheet_remark.sql ก่อน รันซ้ำได้ */
SET NOCOUNT ON;
SET XACT_ABORT ON;
USE NMU_ERP;

CREATE TABLE #s (
    plan_code    NVARCHAR(60)  COLLATE DATABASE_DEFAULT PRIMARY KEY,
    fund_id      INT           NULL,
    unknown_fund NVARCHAR(100) COLLATE DATABASE_DEFAULT NULL,
    category     NVARCHAR(100) COLLATE DATABASE_DEFAULT NULL,
    reserve_date DATE          NULL,
    donate_note  NVARCHAR(300) COLLATE DATABASE_DEFAULT NULL,
    pr_code      NVARCHAR(200) COLLATE DATABASE_DEFAULT NULL
);

INSERT INTO #s VALUES
(N'05-BMS-000-004-2570',5,NULL,N'ครุภัณฑ์การแพทย์','2026-10-19',NULL,N'PR25691000219'),
(N'05-ESA-000-005-2570',5,NULL,N'ครุภัณฑ์การศึกษา',NULL,NULL,NULL),
(N'05-MED-CRIT-001-2570',5,NULL,N'ครุภัณฑ์การแพทย์','2026-10-19',NULL,N'PR25691000283'),
(N'05-ODI-PTH-005-2570',5,NULL,N'ครุภัณฑ์การแพทย์','2026-10-19',NULL,N'PR25691000225'),
(N'05-ESA-000-004-2570',5,NULL,N'ครุภัณฑ์การศึกษา',NULL,NULL,NULL),
(N'05-ODI-PTH-004-2570',5,NULL,N'ครุภัณฑ์การแพทย์','2026-10-19',NULL,N'PR25691000235'),
(N'05-BMS-000-003-2570',5,NULL,N'ครุภัณฑ์การแพทย์','2026-10-19',NULL,N'PR25691000301'),
(N'05-ODI-PT-001-2570',NULL,N'05 เงิน สปสช.',N'ครุภัณฑ์การแพทย์','2026-10-29',NULL,N'PR25691000223'),
(N'05-ESA-000-003-2570',5,NULL,N'ครุภัณฑ์การศึกษา',NULL,NULL,NULL),
(N'05-ESA-000-001-2570',5,NULL,N'ครุภัณฑ์การศึกษา',NULL,NULL,NULL),
(N'05-ESA-000-002-2570',5,NULL,N'ครุภัณฑ์การศึกษา',NULL,NULL,NULL),
(N'05-OPH-000-004-2570',8,NULL,N'ครุภัณฑ์การแพทย์','2026-11-05',NULL,N'PR25691100039'),
(N'05-OPH-000-003-2570',8,NULL,N'ครุภัณฑ์การแพทย์','2026-10-19',NULL,N'PR25691000256'),
(N'05-ESA-000-009-2570',5,NULL,N'ครุภัณฑ์การศึกษา',NULL,NULL,NULL),
(N'05-ODI-PTH-001-2570',5,NULL,N'ครุภัณฑ์การแพทย์','2026-10-19',NULL,N'PR25691000233'),
(N'05-ODI-PTH-002-2570',NULL,N'05 เงิน สปสช.',N'ครุภัณฑ์การแพทย์',NULL,NULL,NULL),
(N'05-ORT-000-001-2570',8,NULL,N'ครุภัณฑ์การแพทย์','2026-10-19',NULL,N'PR25691000280'),
(N'05-ODI-PTH-003-2570',8,NULL,N'ครุภัณฑ์การแพทย์','2026-10-19',NULL,N'PR25691000229'),
(N'05-ODI-RAD-002-2570',4,NULL,N'ครุภัณฑ์การแพทย์','2026-10-14',NULL,N'PR25691000224'),
(N'05-ODI-RAD-003-2570',NULL,N'01 เงินอุดหนุน กทม., 04 เงินสะสม',N'ครุภัณฑ์การแพทย์','2026-10-19',NULL,N'PR25691000226'),
(N'05-ANE-000-002-2570',5,NULL,N'ครุภัณฑ์การแพทย์','2026-11-04',NULL,N'PR25691000263'),
(N'05-SUR-GEN-001-2570',NULL,N'05 เงิน สปสช.',N'ครุภัณฑ์การแพทย์','2026-10-29',NULL,N'PR25691000267'),
(N'05-SUR-CVT-001-2570',NULL,N'05 เงิน สปสช.',N'ครุภัณฑ์การแพทย์','2026-10-29',NULL,N'PR25691000270'),
(N'05-MED-GI-001-2570',8,NULL,N'ครุภัณฑ์การแพทย์','2026-10-19',NULL,N'PR25691000281'),
(N'05-MED-NEP-002-2570',5,NULL,N'ครุภัณฑ์การแพทย์','2026-10-19',NULL,N'PR25691000282'),
(N'05-ORT-000-002-2570',8,NULL,N'ครุภัณฑ์การแพทย์','2026-11-30',NULL,N'PR25691100152'),
(N'05-ODI-RAD-004-2570',8,NULL,N'ครุภัณฑ์การแพทย์','2026-11-05',NULL,N'PR25691100010'),
(N'05-CLB-000-001-2570',NULL,N'05 เงิน สปสช.',N'ครุภัณฑ์การแพทย์','2026-11-05',NULL,N'PR25691100034'),
(N'05-PED-000-001-2570',5,NULL,N'ครุภัณฑ์การแพทย์','2026-11-12',NULL,N'PR25691100060'),
(N'05-EMD-000-001-2570',5,NULL,N'ครุภัณฑ์การแพทย์',NULL,NULL,NULL),
(N'05-OBG-000-002-2570',5,NULL,N'ครุภัณฑ์การแพทย์','2026-11-05',NULL,N'PR25691100042'),
(N'05-ODI-PTH-006-2570',8,NULL,N'ครุภัณฑ์การแพทย์',NULL,NULL,NULL),
(N'05-OTO-000-002-2570',10,NULL,N'ครุภัณฑ์การแพทย์','2026-10-19',N'รอเข้าวาระ',N'PR25691000274'),
(N'05-CLB-000-002-2570',8,NULL,N'ครุภัณฑ์การแพทย์','2026-10-30',NULL,N'PR25691000412'),
(N'05-OBG-IVF-002-2570',5,NULL,N'ครุภัณฑ์การแพทย์','2026-10-29',NULL,N'PR25691000399'),
(N'05-OTO-000-001-2570',10,NULL,N'ครุภัณฑ์การแพทย์','2026-10-19',N'รอเข้าวาระ',N'PR25691000276'),
(N'05-ANE-000-001-2570',10,NULL,N'ครุภัณฑ์การแพทย์','2026-10-19',N'รอวาระมติประชุม',N'PR25691000265'),
(N'05-OTO-000-005-2570',10,NULL,N'ครุภัณฑ์การแพทย์','2026-10-19',N'รอเข้าวาระ',N'PR25691000273'),
(N'05-MED-HRT-001-2570',10,NULL,N'ครุภัณฑ์การแพทย์',NULL,N'รอวาระเงินบริจาค',N'PR25691100048'),
(N'05-BMS-000-002-2570',5,NULL,N'ครุภัณฑ์การแพทย์','2026-10-19',NULL,N'PR25691000300'),
(N'05-OPH-000-002-2570',10,NULL,N'ครุภัณฑ์การแพทย์','2026-10-19',N'รอเข้าวาระเงินบริจาค',N'PR25691000257'),
(N'05-BMS-000-001-2570',5,NULL,N'ครุภัณฑ์การแพทย์','2026-10-19',NULL,N'PR25691000302'),
(N'05-SUR-COL-001-2570',10,NULL,N'ครุภัณฑ์การแพทย์','2026-10-19',N'รอเข้าวาระการประชุม',N'PR25691000269'),
(N'05-ANE-000-003-2570',10,NULL,N'ครุภัณฑ์การแพทย์','2026-10-19',N'รอวาระมติที่ประชุม',N'PR25691000264'),
(N'05-PMR-000-002-2570',10,NULL,N'ครุภัณฑ์การแพทย์',NULL,N'รอวาระเงินบริจาค',N'PR25691100044'),
(N'05-OTO-000-004-2570',10,NULL,N'ครุภัณฑ์การแพทย์','2026-10-19',N'รอเข้าวาระ',N'PR25691000275'),
(N'05-DEN-000-004-2570',NULL,N'05 เงิน สปสช.',N'ครุภัณฑ์การแพทย์',NULL,NULL,N'PR25691100035'),
(N'05-SUR-VAS-001-2570',NULL,N'05 เงิน สปสช.',N'ครุภัณฑ์การแพทย์','2026-10-29',NULL,N'PR25691000268'),
(N'05-SUR-NEU-001-2570',4,NULL,N'ครุภัณฑ์การแพทย์','2026-11-05',NULL,N'PR25691100045'),
(N'05-CLP-000-005-2570',NULL,N'05 เงิน สปสช.',N'ครุภัณฑ์การแพทย์','2026-10-29',NULL,N'PR25691000262'),
(N'05-OBG-000-001-2570',NULL,N'05 เงิน สปสช.',N'ครุภัณฑ์การแพทย์','2026-11-05',NULL,N'PR25691100047'),
(N'05-OPH-000-001-2570',5,NULL,N'ครุภัณฑ์การแพทย์','2026-10-19',NULL,N'PR25691000255'),
(N'05-ESA-RTD-001-2570',5,NULL,N'ครุภัณฑ์การแพทย์','2026-10-19',NULL,N'PR25691000284'),
(N'05-ESA-000-006-2570',10,NULL,N'ครุภัณฑ์การแพทย์',NULL,NULL,NULL),
(N'05-ODI-RAD-001-2570',10,NULL,N'ครุภัณฑ์การแพทย์','2026-10-19',N'รอเข้าวาระ',N'PR25691000323'),
(N'05-PMR-000-001-2570',10,NULL,N'ครุภัณฑ์การแพทย์',NULL,N'รอวาระเงินบริจาค',N'PR25691100043'),
(N'05-DEN-000-002-2570',10,NULL,N'ครุภัณฑ์การแพทย์',NULL,N'รอวาระเงินบริจาค',N'PR25691100038'),
(N'05-MED-NEP-001-2570',10,NULL,N'ครุภัณฑ์การแพทย์',NULL,N'รอวาระเงินบริจาค',N'PR25691000410'),
(N'05-DEN-000-003-2570',NULL,N'03 เงินรายได้คณะ',N'ครุภัณฑ์การแพทย์','2026-11-05',NULL,N'PR25691100036'),
(N'05-CLP-000-004-2570',5,NULL,N'ครุภัณฑ์การแพทย์','2026-10-19',NULL,N'PR25691000261'),
(N'05-OBG-IVF-001-2570',NULL,N'03 เงินรายได้คณะ',N'ครุภัณฑ์การแพทย์','2026-11-05',NULL,N'PR25691100046'),
(N'05-OTO-000-003-2570',10,NULL,N'ครุภัณฑ์การแพทย์','2026-10-19',N'รอเข้าวาระ',N'PR25691000272'),
(N'05-DEN-000-001-2570',10,NULL,N'ครุภัณฑ์การแพทย์',NULL,N'รอวาระเงินบริจาค',N'PR25691100037'),
(N'05-ESA-000-008-2570',5,NULL,N'ครุภัณฑ์การศึกษา',NULL,NULL,NULL),
(N'05-CLP-000-003-2570',5,NULL,N'ครุภัณฑ์การแพทย์','2026-10-19',NULL,N'PR25691000260'),
(N'05-CLP-000-002-2570',5,NULL,N'ครุภัณฑ์การแพทย์','2026-10-19',NULL,N'PR25691000259'),
(N'05-CLP-000-001-2570',5,NULL,N'ครุภัณฑ์การแพทย์','2026-10-19',NULL,N'PR25691000258'),
(N'05-ESA-000-007-2570',5,NULL,N'ครุภัณฑ์การศึกษา',NULL,NULL,N'PR25691000412');

IF OBJECT_ID('dbo.bak_plan05_sheetfill') IS NULL
    SELECT * INTO dbo.bak_plan05_sheetfill FROM dbo.sp_plan_budget WHERE i_year = 2570 AND plan_code LIKE N'05-%';

-- แผน 05 ที่มีการจองเงินในระบบแล้ว
SELECT DISTINCT p.plan_code COLLATE DATABASE_DEFAULT AS plan_code
INTO #reserved
FROM dbo.sp_tor_plan p
JOIN dbo.sp_tor t ON t.tor_id = p.tor_id AND t.i_enabled = 1
JOIN NMU_EIS.dbo.bg_reserve_money r ON r.pr_id = t.tor_id AND r.i_sys = 1 AND r.i_enable = 1
     AND r.i_reserve = 1 AND r.i_year = 2027 AND ISNULL(r.i_last, 0) = 1
WHERE p.plan_code LIKE '05-%-2570' AND p.i_enabled = 1;

BEGIN TRAN;

UPDATE b SET
    b.dc_expense_budget_type_id = ISNULL(b.dc_expense_budget_type_id, s.fund_id),
    b.c_sheet_category = s.category,
    b.d_sheet_reserve_date = s.reserve_date,
    b.c_sheet_remark = NULLIF(STUFF(
          ISNULL(N' | ' + s.donate_note, N'')
        + CASE
            WHEN s.pr_code IS NULL THEN N' | ยังไม่มีเลข PR'
            WHEN r.plan_code IS NOT NULL THEN N''
            WHEN s.pr_code = N'PR25691000412' THEN N' | มีเลข PR (PR25691000412) แต่ระบบผูกใบนี้กับแผน 05-CLB-000-002-2570 จึงไม่จองในแผนนี้'
            ELSE N' | มีเลข PR (' + s.pr_code + N') แต่ยังไม่มีการจองเงิน'
          END
        + CASE WHEN r.plan_code IS NULL THEN ISNULL(N' | แหล่งเงิน (' + s.unknown_fund + N') ยังไม่มีในระบบ', N'') ELSE N'' END, 1, 3, N''), N'')
FROM dbo.sp_plan_budget b
JOIN #s s ON s.plan_code = b.plan_code
LEFT JOIN #reserved r ON r.plan_code = s.plan_code
WHERE b.i_year = 2570 AND b.i_enabled = 1;

SELECT @@ROWCOUNT AS updated_plans;
COMMIT;

SELECT dc_expense_budget_type_id AS fund_id, COUNT(*) AS plans, SUM(f_budget) AS budget,
       COUNT(c_sheet_remark) AS with_remark, COUNT(d_sheet_reserve_date) AS with_date, COUNT(c_sheet_category) AS with_category
FROM dbo.sp_plan_budget
WHERE i_year = 2570 AND i_enabled = 1 AND plan_code LIKE N'05-%'
GROUP BY dc_expense_budget_type_id
ORDER BY dc_expense_budget_type_id;
