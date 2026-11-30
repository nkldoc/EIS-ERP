-- แก้รายจ่ายย่อย "ต้นทาง" ของ PR25690900009 (tor_id 5306, สัญญา จ.073001/2570) จาก 599 เป็น 1084 ให้ตรงกับ PR
--   599  = 050100130001 ครุภัณฑ์วิทยาศาสตร์และการแพทย์ (ผิด)   1084 = 050100010271 ครุภัณฑ์ทางการแพทย์ (ตรงกับ PR และใบกัน 67-20501-03-1-0042)
-- สาเหตุที่ใบเบิก D0370001097 ขึ้น 599: รายการตรวจรับดึงรายจ่ายย่อยมาจากงวด (sp_tor_dtl_period) และรายการของ PR (sp_tor_dtl) ซึ่งเป็น 599 ตั้งแต่ตอนแตกงวด
-- แก้ 3 ส่วน (เฉพาะแถวที่เป็น 599 และ PR เป็น 1084):
--   1) sp_tor_dtl            รายการของ PR
--   2) sp_tor_dtl_period     งวดของรายการตรวจรับที่ผิด (id 8229) และงวดอื่นของ PR เดียวกันที่ยังไม่มีรายการตรวจรับ (กันงวดถัดไปผิดซ้ำ)
-- ไม่แก้: งวดที่มีรายการตรวจรับแล้ว (เป็นประวัติ) และ sp_tor (PR) ซึ่งถูกต้องอยู่แล้ว
-- ไม่ทำถ้า: PR ไม่ใช่ 1084 / ไม่พบแถวที่เป็น 599
-- ควรรัน fix_checking_expense_chk6990_599_to_1084.sql และ fix_wd_D0370001097_expense_599_to_1084.sql มาก่อน (รันแล้วบน server)
-- สำรองแถวเดิมไว้ที่ NMU_ERP.dbo.bak_fix_chain_pr5306_<วันที่_เวลา>_tordtl / _period ; @apply: 0 = ดูตัวอย่าง / 1 = แก้จริง / 2 = ทดสอบแล้วย้อนกลับ
SET NOCOUNT ON; SET XACT_ABORT ON; SET QUOTED_IDENTIFIER ON; SET ANSI_NULLS ON; SET ANSI_WARNINGS ON;
USE NMU_ERP;
DECLARE @apply INT = 0;
DECLARE @tor INT = 5306, @fromExp INT = 599, @toExp INT = 1084, @mainPeriod INT = 8229;

PRINT N'--- PR ---';
SELECT t.tor_id, t.c_code AS pr_code, t.po_expense_id AS pr_expense FROM dbo.sp_tor t WHERE t.tor_id = @tor;
PRINT N'--- รายการของ PR (sp_tor_dtl) ---';
SELECT d.sp_tor_dtl_id, d.po_expense_id AS dtl_expense FROM dbo.sp_tor_dtl d WHERE d.sp_tor_id = @tor;
PRINT N'--- งวดของ PR (sp_tor_dtl_period) และรายการตรวจรับ ---';
SELECT p.sp_tor_dtl_period_id, p.sp_tor_hdr_period_id, p.po_expense_id AS period_expense,
       (SELECT COUNT(*) FROM dbo.sp_check_period_dtl kd WHERE kd.sp_tor_dtl_period_id = p.sp_tor_dtl_period_id) AS n_checking,
       CASE WHEN p.sp_tor_dtl_period_id = @mainPeriod OR NOT EXISTS (SELECT 1 FROM dbo.sp_check_period_dtl kd WHERE kd.sp_tor_dtl_period_id = p.sp_tor_dtl_period_id) THEN N'จะแก้' ELSE N'ไม่แตะ (มีรายการตรวจรับแล้ว)' END AS action_plan
FROM dbo.sp_tor_dtl_period p WHERE p.sp_tor_id = @tor ORDER BY p.sp_tor_dtl_period_id;

IF NOT EXISTS (SELECT 1 FROM dbo.sp_tor WHERE tor_id = @tor AND po_expense_id = @toExp)
BEGIN PRINT N'รายจ่ายย่อยของ PR ไม่ใช่ ' + CONVERT(NVARCHAR(10), @toExp) + N' - ไม่ทำอะไร'; RETURN; END
IF NOT EXISTS (SELECT 1 FROM dbo.sp_tor_dtl WHERE sp_tor_id = @tor AND po_expense_id = @fromExp)
   AND NOT EXISTS (SELECT 1 FROM dbo.sp_tor_dtl_period WHERE sp_tor_id = @tor AND po_expense_id = @fromExp)
BEGIN PRINT N'ไม่พบแถวที่เป็น ' + CONVERT(NVARCHAR(10), @fromExp) + N' ในรายการ/งวดของ PR (แก้ไปแล้วหรือเป็นค่าอื่น) - ไม่ทำอะไร'; RETURN; END

IF @apply IN (1, 2)
BEGIN
    DECLARE @tag VARCHAR(40) = CONVERT(VARCHAR(8), GETDATE(), 112) + '_' + REPLACE(CONVERT(VARCHAR(8), GETDATE(), 108), ':', '');
    DECLARE @s NVARCHAR(MAX);
    BEGIN TRAN;
    SET @s = N'SELECT * INTO dbo.' + QUOTENAME('bak_fix_chain_pr5306_' + @tag + '_tordtl') + N' FROM dbo.sp_tor_dtl WHERE sp_tor_id = ' + CONVERT(NVARCHAR(20), @tor); EXEC (@s);
    SET @s = N'SELECT * INTO dbo.' + QUOTENAME('bak_fix_chain_pr5306_' + @tag + '_period') + N' FROM dbo.sp_tor_dtl_period WHERE sp_tor_id = ' + CONVERT(NVARCHAR(20), @tor); EXEC (@s);
    UPDATE dbo.sp_tor_dtl SET po_expense_id = @toExp, d_update = GETDATE() WHERE sp_tor_id = @tor AND po_expense_id = @fromExp;
    PRINT N'sp_tor_dtl แก้แล้ว ' + CONVERT(NVARCHAR(10), @@ROWCOUNT) + N' แถว';
    UPDATE p SET p.po_expense_id = @toExp, p.d_update = GETDATE() FROM dbo.sp_tor_dtl_period p
     WHERE p.sp_tor_id = @tor AND p.po_expense_id = @fromExp
       AND (p.sp_tor_dtl_period_id = @mainPeriod OR NOT EXISTS (SELECT 1 FROM dbo.sp_check_period_dtl kd WHERE kd.sp_tor_dtl_period_id = p.sp_tor_dtl_period_id));
    PRINT N'sp_tor_dtl_period แก้แล้ว ' + CONVERT(NVARCHAR(10), @@ROWCOUNT) + N' แถว';
    PRINT N'--- หลังแก้ ---';
    SELECT 'sp_tor_dtl' AS tbl, d.sp_tor_dtl_id AS id, d.po_expense_id FROM dbo.sp_tor_dtl d WHERE d.sp_tor_id = @tor
    UNION ALL SELECT 'sp_tor_dtl_period', p.sp_tor_dtl_period_id, p.po_expense_id FROM dbo.sp_tor_dtl_period p WHERE p.sp_tor_id = @tor;
    IF @apply = 2 BEGIN ROLLBACK; PRINT N'(@apply = 2: ทดสอบแล้วย้อนกลับทั้งหมด ไม่มีการแก้จริง)'; END
    ELSE BEGIN COMMIT; PRINT N'สำรองไว้ที่ NMU_ERP.dbo.bak_fix_chain_pr5306_' + @tag + N'_tordtl / _period'; END
END
