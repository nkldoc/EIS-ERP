/* แผน 05 ปี 2570 ปรับให้ตรง Google Sheet (11/12/2569)
   1) 16 แผนเงินบริจาค: สถานะ "ได้รับเรื่องแล้ว" -> "อยู่ระหว่างดำเนินการ" (ตารางแดชบอร์ด sp_plan_budget)
   2) PR 2 ใบลงรหัสแผนผิด (แก้ที่ตัว PR: sp_tor.plan_code และ sp_tor_plan.plan_code ไม่แตะยอดเงิน/การจองเงิน)
      PR25691000262 : 05-ODI-PT-001-2570  -> 05-CLP-000-005-2570
      PR25691000270 : 05-SUR-VAS-001-2570 -> 05-SUR-CVT-001-2570
   ฐาน NMU_ERP รันซ้ำได้
   - @commit = 0 : ทดลอง แสดงผลแล้วย้อนกลับ
   - @commit = 1 : บันทึกจริง (ค่าเดิมเก็บที่ bak_plan05_fix_20261211)
   ถ้ารัน sp_plan_budget_05_2570_sync_20261202.sql ซ้ำ ต้องรันไฟล์นี้ตามอีกครั้ง */
SET NOCOUNT ON;
SET XACT_ABORT ON;
USE NMU_ERP;

-- ตารางชั่วคราวสร้างก่อน BEGIN TRAN: ROLLBACK ไม่ลบให้ จึงต้องล้างก่อนรันซ้ำในหน้าต่างเดิม
IF OBJECT_ID('tempdb..#st') IS NOT NULL DROP TABLE #st;
IF OBJECT_ID('tempdb..#map') IS NOT NULL DROP TABLE #map;

DECLARE @commit bit = 0;

CREATE TABLE #st (plan_code NVARCHAR(60) COLLATE DATABASE_DEFAULT PRIMARY KEY);
INSERT INTO #st VALUES
(N'05-ANE-000-001-2570'), (N'05-ANE-000-003-2570'), (N'05-DEN-000-001-2570'), (N'05-DEN-000-002-2570'),
(N'05-MED-HRT-001-2570'), (N'05-MED-NEP-001-2570'), (N'05-ODI-RAD-001-2570'), (N'05-OPH-000-002-2570'),
(N'05-OTO-000-001-2570'), (N'05-OTO-000-002-2570'), (N'05-OTO-000-003-2570'), (N'05-OTO-000-004-2570'),
(N'05-OTO-000-005-2570'), (N'05-PMR-000-001-2570'), (N'05-PMR-000-002-2570'), (N'05-SUR-COL-001-2570');

CREATE TABLE #map (pr varchar(30) COLLATE DATABASE_DEFAULT PRIMARY KEY,
                   old_code varchar(100) COLLATE DATABASE_DEFAULT NOT NULL,
                   new_code varchar(100) COLLATE DATABASE_DEFAULT NOT NULL);
INSERT INTO #map VALUES
('PR25691000262', '05-ODI-PT-001-2570',  '05-CLP-000-005-2570'),
('PR25691000270', '05-SUR-VAS-001-2570', '05-SUR-CVT-001-2570');

IF EXISTS (SELECT 1 FROM #map m WHERE (SELECT COUNT(*) FROM dbo.sp_tor t
           WHERE t.c_code = m.pr AND t.i_enabled = 1 AND LTRIM(RTRIM(t.plan_code)) IN (m.old_code, m.new_code)) <> 1)
    THROW 50001, N'รหัสแผนปัจจุบันของ PR ไม่ตรงกับที่ตรวจไว้ ไม่ได้แก้อะไร', 1;

BEGIN TRAN;

IF OBJECT_ID('dbo.bak_plan05_fix_20261211') IS NULL
    CREATE TABLE dbo.bak_plan05_fix_20261211 (src varchar(20), row_id bigint, old_value nvarchar(max), d_backup datetime DEFAULT GETDATE());

INSERT INTO dbo.bak_plan05_fix_20261211 (src, row_id, old_value)
SELECT 'status', b.sp_plan_budget_id, b.c_status
FROM dbo.sp_plan_budget b JOIN #st s ON s.plan_code = b.plan_code
WHERE b.i_year = 2570 AND b.i_enabled = 1 AND b.c_status = N'ได้รับเรื่องแล้ว';

UPDATE b SET b.c_status = N'อยู่ระหว่างดำเนินการ'
FROM dbo.sp_plan_budget b JOIN #st s ON s.plan_code = b.plan_code
WHERE b.i_year = 2570 AND b.i_enabled = 1 AND b.c_status = N'ได้รับเรื่องแล้ว';
DECLARE @nStatus int = @@ROWCOUNT;

INSERT INTO dbo.bak_plan05_fix_20261211 (src, row_id, old_value)
SELECT 'sp_tor_plan', p.sp_tor_plan_id, p.plan_code
FROM dbo.sp_tor_plan p JOIN dbo.sp_tor t ON t.tor_id = p.tor_id AND t.i_enabled = 1
JOIN #map m ON m.pr = t.c_code
WHERE p.plan_code = m.old_code;

INSERT INTO dbo.bak_plan05_fix_20261211 (src, row_id, old_value)
SELECT 'sp_tor', t.tor_id, t.plan_code
FROM dbo.sp_tor t JOIN #map m ON m.pr = t.c_code
WHERE t.i_enabled = 1 AND LTRIM(RTRIM(t.plan_code)) = m.old_code;

UPDATE p SET p.plan_code = m.new_code
FROM dbo.sp_tor_plan p JOIN dbo.sp_tor t ON t.tor_id = p.tor_id AND t.i_enabled = 1
JOIN #map m ON m.pr = t.c_code
WHERE p.plan_code = m.old_code;
DECLARE @nLink int = @@ROWCOUNT;

UPDATE t SET t.plan_code = m.new_code
FROM dbo.sp_tor t JOIN #map m ON m.pr = t.c_code
WHERE t.i_enabled = 1 AND LTRIM(RTRIM(t.plan_code)) = m.old_code;
DECLARE @nTor int = @@ROWCOUNT;

SELECT CASE WHEN @commit = 1 THEN N'บันทึกจริง' ELSE N'ทดลอง (ย้อนกลับแล้ว)' END AS mode,
       @nStatus AS status_updated, @nTor AS pr_updated, @nLink AS link_rows_updated;

SELECT t.c_code AS pr, t.plan_code, t.f_total_amt
FROM dbo.sp_tor t JOIN #map m ON m.pr = t.c_code
WHERE t.i_enabled = 1;

IF @commit = 1 COMMIT ELSE ROLLBACK;
