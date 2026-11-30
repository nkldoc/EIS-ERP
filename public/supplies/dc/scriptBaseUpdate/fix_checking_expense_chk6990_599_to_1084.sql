-- แก้รายจ่ายย่อยของรายการตรวจรับ IR20261100050 (sp_check_period_hdr_id 6990) จาก 599 เป็น 1084 ให้ตรงกับ PR และใบกัน 67-20501-03-1-0042
--   599  = 050100130001 ครุภัณฑ์วิทยาศาสตร์และการแพทย์ (ผิด)   1084 = 050100010271 ครุภัณฑ์ทางการแพทย์ (ตรงกับ PR25690900009)
-- สคริปต์นี้แก้เฉพาะรายการตรวจรับ (ต้นทางของใบเบิก) ส่วนใบเบิก D0370001097 ที่ออกไปแล้ว ให้รัน fix_wd_D0370001097_expense_599_to_1084.sql ต่อ
-- ไม่แก้ถ้า: ไม่พบแถว / ค่าไม่ใช่ 599 / PR ไม่ใช่ 1084
-- สำรองแถวเดิมไว้ที่ NMU_ERP.dbo.bak_fix_chk_expense_<chk>_<วันที่_เวลา>  @apply: 0 = ดูตัวอย่าง / 1 = แก้จริง / 2 = ทดสอบแล้วย้อนกลับ
SET NOCOUNT ON; SET XACT_ABORT ON;
USE NMU_ERP;
DECLARE @apply INT = 0;
DECLARE @chk BIGINT = 6990, @fromExp INT = 599, @toExp INT = 1084, @wd VARCHAR(20) = 'D0370001097';

PRINT N'--- รายละเอียดตรวจรับ (sp_check_period_dtl) ---';
SELECT d.sp_check_period_dtl_id, d.sp_check_period_hdr_id, d.po_expense_id, d.d_update FROM dbo.sp_check_period_dtl d WHERE d.sp_check_period_hdr_id = @chk;
PRINT N'--- PR/สัญญา ---';
SELECT t.tor_id, t.c_code AS pr_code, t.po_expense_id AS pr_expense_id, c.c_code AS contract_code, c.c_overlap
FROM dbo.sp_check_period_hdr k JOIN dbo.sp_tor_contract c ON c.sp_tor_contract_id = k.sp_tor_contract_id JOIN dbo.sp_tor t ON t.tor_id = c.sp_tor_id WHERE k.sp_check_period_hdr_id = @chk;
PRINT N'--- ใบเบิก ---';
SELECT h.c_code_ref, h.i_enable, h.i_status_last, CONVERT(VARCHAR(8), h.i_sub_status) AS sub_status FROM NMU_EIS.dbo.po_working_hdr h WHERE h.c_code_ref = @wd;

DECLARE @n INT = (SELECT COUNT(*) FROM dbo.sp_check_period_dtl WHERE sp_check_period_hdr_id = @chk);
IF @n <> 1 BEGIN PRINT N'พบแถวรายละเอียดตรวจรับ ' + CONVERT(NVARCHAR(5), @n) + N' แถว (ต้องเป็น 1) - ไม่ทำอะไร'; RETURN; END
IF NOT EXISTS (SELECT 1 FROM dbo.sp_check_period_dtl WHERE sp_check_period_hdr_id = @chk AND po_expense_id = @fromExp) BEGIN PRINT N'รายจ่ายย่อยในรายการตรวจรับไม่ใช่ ' + CONVERT(NVARCHAR(10), @fromExp) + N' - ไม่ทำอะไร'; RETURN; END
IF NOT EXISTS (SELECT 1 FROM dbo.sp_check_period_hdr k JOIN dbo.sp_tor_contract c ON c.sp_tor_contract_id = k.sp_tor_contract_id JOIN dbo.sp_tor t ON t.tor_id = c.sp_tor_id
               WHERE k.sp_check_period_hdr_id = @chk AND t.po_expense_id = @toExp) BEGIN PRINT N'รายจ่ายย่อยของ PR ไม่ใช่ ' + CONVERT(NVARCHAR(10), @toExp) + N' - ไม่ทำอะไร'; RETURN; END

IF @apply IN (1, 2)
BEGIN
    DECLARE @tag VARCHAR(40) = CONVERT(VARCHAR(20), @chk) + '_' + CONVERT(VARCHAR(8), GETDATE(), 112) + '_' + REPLACE(CONVERT(VARCHAR(8), GETDATE(), 108), ':', '');
    DECLARE @s NVARCHAR(MAX);
    BEGIN TRAN;
    SET @s = N'SELECT * INTO dbo.' + QUOTENAME('bak_fix_chk_expense_' + @tag) + N' FROM dbo.sp_check_period_dtl WHERE sp_check_period_hdr_id = ' + CONVERT(NVARCHAR(20), @chk);
    EXEC (@s);
    UPDATE dbo.sp_check_period_dtl SET po_expense_id = @toExp, d_update = GETDATE() WHERE sp_check_period_hdr_id = @chk AND po_expense_id = @fromExp;
    PRINT N'แก้แล้ว ' + CONVERT(NVARCHAR(10), @@ROWCOUNT) + N' แถว';
    SELECT d.sp_check_period_dtl_id, d.po_expense_id FROM dbo.sp_check_period_dtl d WHERE d.sp_check_period_hdr_id = @chk;
    IF @apply = 2 BEGIN ROLLBACK; PRINT N'(@apply = 2: ทดสอบแล้วย้อนกลับทั้งหมด ไม่มีการแก้จริง)'; END
    ELSE BEGIN COMMIT; PRINT N'สำรองไว้ที่ NMU_ERP.dbo.bak_fix_chk_expense_' + @tag; END
END
