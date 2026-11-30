-- แก้รายจ่ายย่อยในใบเบิก D0370001097 (ใช้เลข D เดิม) จาก 599 เป็น 1084
--   599  = 050100130001 ครุภัณฑ์วิทยาศาสตร์และการแพทย์ (ผิด)   1084 = 050100010271 ครุภัณฑ์ทางการแพทย์ (ตรงกับ PR25690900009 และใบกัน 67-20501-03-1-0042)
-- แก้ 2 แถว: NMU_EIS.po_working_dtl.bg_expense_id และ NMU_EIS.po_working_begin_dtl.bg_expense_id (ที่เดียวที่ใบเบิกเก็บรายจ่ายย่อย)
-- ไม่แก้บัญชีตั้งหนี้ (10205070101 เป็นบัญชีที่ถูกต้องของครุภัณฑ์ทางการแพทย์อยู่แล้ว) และไม่แก้สถานะ/ยอดเงินของใบเบิก
-- ต้องรัน fix_checking_expense_chk6990_599_to_1084.sql มาก่อน (รายการตรวจรับต้องเป็น 1084 แล้ว)
-- ไม่แก้ถ้า: ไม่พบใบเบิก / ใบเบิกถูกยกเลิก / สถานะ >= 6 (อนุมัติฎีกาแล้ว) / ค่าปัจจุบันไม่ใช่ 599 / รายการตรวจรับหรือ PR ยังไม่เป็น 1084
-- หลังแก้ ไฟล์ PDF ใบเบิกต้องกดเปิดใหม่ (รีเฟรช) จึงจะเห็นรหัสงบประมาณใหม่
-- สำรองแถวเดิมไว้ที่ NMU_EIS.dbo.bak_fix_wd_exp_<เลขใบเบิก>_<วันที่_เวลา>_dtl / _begin ; @apply: 0 = ดูตัวอย่าง / 1 = แก้จริง / 2 = ทดสอบแล้วย้อนกลับ
SET NOCOUNT ON; SET XACT_ABORT ON;
USE NMU_EIS;
DECLARE @apply INT = 0;
DECLARE @code VARCHAR(20) = 'D0370001097', @fromExp INT = 599, @toExp INT = 1084;

DECLARE @hid BIGINT, @enable INT, @status INT, @bh BIGINT, @chk BIGINT;
SELECT @hid = h.po_working_hdr_id, @enable = h.i_enable, @status = h.i_status_last FROM dbo.po_working_hdr h WHERE h.c_code_ref = @code;
SELECT @bh = b.po_working_begin_hdr_id, @chk = b.chk_id FROM dbo.po_working_begin_hdr b WHERE b.po_working_hdr_id = @hid;

PRINT N'--- ใบเบิก ---';
SELECT h.c_code_ref, h.i_enable, h.i_status_last, CONVERT(VARCHAR(8), h.i_sub_status) AS sub_status, d.bg_expense_id AS dtl_expense, bd.bg_expense_id AS begin_dtl_expense
FROM dbo.po_working_hdr h
LEFT JOIN dbo.po_working_dtl d ON d.po_working_hdr_id = h.po_working_hdr_id
LEFT JOIN dbo.po_working_begin_dtl bd ON bd.po_working_begin_hdr_id = @bh
WHERE h.c_code_ref = @code;
PRINT N'--- รายการตรวจรับ / PR ---';
SELECT k.sp_check_period_hdr_id, kd.po_expense_id AS check_dtl_expense, t.po_expense_id AS pr_expense
FROM NMU_ERP.dbo.sp_check_period_hdr k
LEFT JOIN NMU_ERP.dbo.sp_check_period_dtl kd ON kd.sp_check_period_hdr_id = k.sp_check_period_hdr_id
LEFT JOIN NMU_ERP.dbo.sp_tor_contract c ON c.sp_tor_contract_id = k.sp_tor_contract_id
LEFT JOIN NMU_ERP.dbo.sp_tor t ON t.tor_id = c.sp_tor_id
WHERE k.sp_check_period_hdr_id = @chk;

IF @hid IS NULL BEGIN PRINT N'ไม่พบใบเบิกเลขที่นี้ - ไม่ทำอะไร'; RETURN; END
IF @enable <> 1 BEGIN PRINT N'ใบเบิกนี้ถูกยกเลิก/ปิดใช้งานแล้ว - ไม่ทำอะไร'; RETURN; END
IF @status >= 6 BEGIN PRINT N'ใบเบิกเลยขั้นอนุมัติฎีกาแล้ว (สถานะ ' + CONVERT(NVARCHAR(5), @status) + N') - ไม่แก้ (ต้องให้ผู้ดูแลย้อนก่อน)'; RETURN; END
IF @bh IS NULL OR @chk IS NULL BEGIN PRINT N'ไม่พบข้อมูลต้นทางของใบเบิก (po_working_begin_hdr) - ไม่ทำอะไร'; RETURN; END
IF (SELECT COUNT(*) FROM dbo.po_working_dtl WHERE po_working_hdr_id = @hid AND bg_expense_id = @fromExp) <> 1
   OR (SELECT COUNT(*) FROM dbo.po_working_begin_dtl WHERE po_working_begin_hdr_id = @bh AND bg_expense_id = @fromExp AND ISNULL(i_enable, 1) = 1 AND ISNULL(i_delete, 2) = 2) <> 1
BEGIN PRINT N'รายจ่ายย่อยในใบเบิกไม่ใช่ ' + CONVERT(NVARCHAR(10), @fromExp) + N' (หรือพบแถวไม่ตรง 1 แถว) - ไม่ทำอะไร'; RETURN; END
IF NOT EXISTS (SELECT 1 FROM NMU_ERP.dbo.sp_check_period_dtl WHERE sp_check_period_hdr_id = @chk AND po_expense_id = @toExp)
BEGIN PRINT N'รายการตรวจรับยังไม่เป็น ' + CONVERT(NVARCHAR(10), @toExp) + N' - ให้รัน fix_checking_expense_chk6990_599_to_1084.sql ก่อน'; RETURN; END
IF NOT EXISTS (SELECT 1 FROM NMU_ERP.dbo.sp_check_period_hdr k JOIN NMU_ERP.dbo.sp_tor_contract c ON c.sp_tor_contract_id = k.sp_tor_contract_id JOIN NMU_ERP.dbo.sp_tor t ON t.tor_id = c.sp_tor_id
               WHERE k.sp_check_period_hdr_id = @chk AND t.po_expense_id = @toExp)
BEGIN PRINT N'รายจ่ายย่อยของ PR ไม่ใช่ ' + CONVERT(NVARCHAR(10), @toExp) + N' - ไม่ทำอะไร'; RETURN; END

IF @apply IN (1, 2)
BEGIN
    DECLARE @tag VARCHAR(40) = @code + '_' + CONVERT(VARCHAR(8), GETDATE(), 112) + '_' + REPLACE(CONVERT(VARCHAR(8), GETDATE(), 108), ':', '');
    DECLARE @s NVARCHAR(MAX);
    BEGIN TRAN;
    SET @s = N'SELECT * INTO dbo.' + QUOTENAME('bak_fix_wd_exp_' + @tag + '_dtl') + N' FROM dbo.po_working_dtl WHERE po_working_hdr_id = ' + CONVERT(NVARCHAR(20), @hid);
    EXEC (@s);
    SET @s = N'SELECT * INTO dbo.' + QUOTENAME('bak_fix_wd_exp_' + @tag + '_begin') + N' FROM dbo.po_working_begin_dtl WHERE po_working_begin_hdr_id = ' + CONVERT(NVARCHAR(20), @bh);
    EXEC (@s);
    UPDATE dbo.po_working_dtl SET bg_expense_id = @toExp WHERE po_working_hdr_id = @hid AND bg_expense_id = @fromExp;
    PRINT N'po_working_dtl แก้แล้ว ' + CONVERT(NVARCHAR(10), @@ROWCOUNT) + N' แถว';
    UPDATE dbo.po_working_begin_dtl SET bg_expense_id = @toExp WHERE po_working_begin_hdr_id = @bh AND bg_expense_id = @fromExp AND ISNULL(i_enable, 1) = 1 AND ISNULL(i_delete, 2) = 2;
    PRINT N'po_working_begin_dtl แก้แล้ว ' + CONVERT(NVARCHAR(10), @@ROWCOUNT) + N' แถว';
    PRINT N'--- หลังแก้ ---';
    SELECT d.bg_expense_id AS dtl_expense, bd.bg_expense_id AS begin_dtl_expense FROM dbo.po_working_dtl d CROSS JOIN dbo.po_working_begin_dtl bd WHERE d.po_working_hdr_id = @hid AND bd.po_working_begin_hdr_id = @bh AND ISNULL(bd.i_enable, 1) = 1 AND ISNULL(bd.i_delete, 2) = 2;
    IF @apply = 2 BEGIN ROLLBACK; PRINT N'(@apply = 2: ทดสอบแล้วย้อนกลับทั้งหมด ไม่มีการแก้จริง)'; END
    ELSE BEGIN COMMIT; PRINT N'สำรองไว้ที่ NMU_EIS.dbo.bak_fix_wd_exp_' + @tag + N'_dtl / _begin'; END
END
