/* ตรวจสถานะแผน 05 ปี 2570 บนฐาน NMU_ERP (อ่านอย่างเดียว ไม่แก้ข้อมูล รันได้หลายรอบ)
   รันใน SSMS แล้วส่งผลทุกตารางผลลัพธ์กลับมา
   ค่าที่ dev มี (หลังรันครบทุกขั้น) ใส่ไว้ในคอลัมน์ expect_dev ให้เทียบ */
SET NOCOUNT ON;
USE NMU_ERP;

-- 1) คอลัมน์ที่แดชบอร์ดชุดใหม่ต้องใช้ (ข้อ 1 migration 2026-12-03)
SELECT N'1 คอลัมน์' AS chk, c.col, CASE WHEN COL_LENGTH('dbo.sp_plan_budget', c.col) IS NULL THEN N'ไม่มี' ELSE N'มี' END AS server_state, N'มี' AS expect_dev
FROM (VALUES ('c_sheet_remark'),('d_sheet_reserve_date'),('c_sheet_category'),('i_seq'),('c_doc_ref'),('c_cur_status'),('d_import')) c(col);

-- 2) จำนวนแผน 05 และสถานะ (ข้อ 2 sync + ข้อ 3 fix 12-11)
SELECT N'2 สถานะแผน 05' AS chk, c_status, COUNT(*) AS n,
       CASE c_status WHEN N'ได้รับเรื่องแล้ว' THEN 40 WHEN N'ยังไม่ได้รับเรื่อง' THEN 12 WHEN N'อยู่ระหว่างดำเนินการ' THEN 16 END AS expect_dev
FROM dbo.sp_plan_budget WHERE plan_code LIKE '05-%' AND i_year = 2570
GROUP BY c_status;
SELECT N'2 รวมแผน 05' AS chk, COUNT(*) AS n, 68 AS expect_dev
FROM dbo.sp_plan_budget WHERE plan_code LIKE '05-%' AND i_year = 2570;

-- 3) ตารางสำรองที่สคริปต์เคยสร้าง (บอกว่าขั้นไหนเคยรันแล้ว)
SELECT N'3 ตารางสำรอง' AS chk, n.nm,
       CASE WHEN OBJECT_ID('dbo.' + n.nm) IS NULL THEN N'ไม่มี (ยังไม่เคยรัน)' ELSE N'มี (เคยรันแล้ว)' END AS server_state
FROM (VALUES ('bak_sp_plan_budget_05_sync_20261202'),('bak_plan05_fix_20261211'),('bak_plan05_sheetfill')) n(nm);

-- 4) PR 2 ใบที่ต้องแก้รหัสแผน (ข้อ 3) ต้องเป็น CLP-000-005 และ SUR-CVT-001
SELECT N'4 PR แก้รหัสแผน' AS chk, t.c_code AS pr, t.plan_code AS tor_plan_code,
       (SELECT STRING_AGG(p.plan_code, ',') FROM dbo.sp_tor_plan p WHERE p.tor_id = t.tor_id) AS tor_plan_rows,
       CASE t.c_code WHEN 'PR25691000262' THEN '05-CLP-000-005-2570' WHEN 'PR25691000270' THEN '05-SUR-CVT-001-2570' END AS expect_dev
FROM dbo.sp_tor t WHERE t.c_code IN ('PR25691000262','PR25691000270') AND t.i_enabled = 1;

-- 5) แผน 05 ที่มีข้อมูลเสริมจากชีต (ข้อ 4) มีกี่แผน
-- ใช้ dynamic SQL เพราะถ้า server ยังไม่มีคอลัมน์ใหม่ การอ้างตรงๆ จะทำให้ทั้งชุดคอมไพล์ไม่ผ่าน
DECLARE @sql nvarchar(max) = N'SELECT N''5 ข้อมูลเสริมจากชีต'' AS chk, '
  + CASE WHEN COL_LENGTH('dbo.sp_plan_budget','c_sheet_remark') IS NULL THEN N'NULL' ELSE N'SUM(CASE WHEN c_sheet_remark IS NOT NULL THEN 1 ELSE 0 END)' END + N' AS has_remark, '
  + CASE WHEN COL_LENGTH('dbo.sp_plan_budget','d_sheet_reserve_date') IS NULL THEN N'NULL' ELSE N'SUM(CASE WHEN d_sheet_reserve_date IS NOT NULL THEN 1 ELSE 0 END)' END + N' AS has_reserve_date, '
  + CASE WHEN COL_LENGTH('dbo.sp_plan_budget','c_sheet_category') IS NULL THEN N'NULL' ELSE N'SUM(CASE WHEN c_sheet_category IS NOT NULL THEN 1 ELSE 0 END)' END + N' AS has_category, '
  + CASE WHEN COL_LENGTH('dbo.sp_plan_budget','c_pr_code') IS NULL THEN N'NULL' ELSE N'SUM(CASE WHEN c_pr_code IS NOT NULL AND c_pr_code <> '''' THEN 1 ELSE 0 END)' END + N' AS has_pr_code, '
  + CASE WHEN COL_LENGTH('dbo.sp_plan_budget','dc_expense_budget_type_id') IS NULL THEN N'NULL' ELSE N'SUM(CASE WHEN dc_expense_budget_type_id IS NOT NULL THEN 1 ELSE 0 END)' END + N' AS has_fund '
  + N'FROM dbo.sp_plan_budget WHERE plan_code LIKE ''05-%'' AND i_year = 2570;';
EXEC sys.sp_executesql @sql;
-- (NULL = ไม่มีคอลัมน์นั้นบน server)

-- 6) การผูก PR กับแผน 05 (sp_tor_plan) และการจองเงิน ใช้ตัดสินว่าต้องเติมการผูกที่ขาดหรือไม่
SELECT N'6 การผูก PR-แผน 05' AS chk,
       COUNT(DISTINCT x.plan_code) AS plans_linked,
       COUNT(DISTINCT x.tor_id)    AS prs_linked,
       COUNT(DISTINCT CASE WHEN x.reserved = 1 THEN x.tor_id END) AS prs_reserved
FROM (
    SELECT p.plan_code, t.tor_id,
           CASE WHEN EXISTS (SELECT 1 FROM NMU_EIS..bg_reserve_money r WHERE r.pr_id = t.tor_id AND r.i_sys = 1 AND r.i_enable = 1 AND r.i_reserve = 1 AND ISNULL(r.i_last,0) = 1) THEN 1 ELSE 0 END AS reserved
    FROM dbo.sp_tor_plan p JOIN dbo.sp_tor t ON t.tor_id = p.tor_id AND t.i_enabled = 1
    WHERE p.plan_code LIKE '05-%-2570' AND p.i_enabled = 1
) x;
