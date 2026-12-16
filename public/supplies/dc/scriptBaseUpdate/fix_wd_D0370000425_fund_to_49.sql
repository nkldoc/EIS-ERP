-- แก้แหล่งเงินของใบเบิก D0370000425 (po_working_hdr_id 134849, สัญญา (ตรวจจากสัญญาของใบตรวจรับนี้), ใบตรวจรับ 03AP70100107/03)
-- จาก เงินรายได้คณะแพทย์ฯ-โรงพยาบาล (id 2) -> เงินรายได้ส่วนงาน (id 49) ให้ตรงกับใบกัน 69-102-03-1-0044 
-- หน้า poRequestEIS.php (ใบขอเบิก) อ่านแหล่งเงินจาก po_working_dtl.dc_expense_budget_type_id (และสำเนา po_working_begin_dtl)
-- ก่อนหน้านี้แก้ฝั่ง ERP (sp_check_period_dtl / sp_tor_dtl_period) ไปแล้ว แต่ตัวใบเบิกใน EIS ยังเป็นแหล่งเดิม
-- ใบเบิกอยู่ขั้น 4 (ยกเลิก) ไม่มีผลกับยอดงบ - แก้ให้ข้อมูล/หน้าจอตรงกัน ไม่แตะการจอง
-- รันซ้ำได้ @apply = 0 = ดูตัวอย่างอย่างเดียว / 1 = แก้จริง (สำรองแถวเดิมไว้ที่ NMU_EIS.dbo.bak_wd425_fund_<วันที่_เวลา>_dtl / _begin)
SET NOCOUNT ON; SET XACT_ABORT ON;
DECLARE @apply INT = 0;
DECLARE @hdrId BIGINT = 134849, @code NVARCHAR(30) = N'D0370000425', @oldFund INT = 2, @newFund INT = 49;

PRINT N'--- ก่อนแก้ ---';
SELECT 'po_working_dtl' AS k, d.po_working_dtl_id AS id, d.dc_expense_budget_type_id AS fund, h.i_status_last
FROM NMU_EIS.dbo.po_working_dtl d JOIN NMU_EIS.dbo.po_working_hdr h ON h.po_working_hdr_id = d.po_working_hdr_id
WHERE d.po_working_hdr_id = @hdrId AND h.c_code_ref = @code
UNION ALL
SELECT 'po_working_begin_dtl', bd.po_working_begin_dtl_id, bd.dc_expense_budget_type_id, NULL
FROM NMU_EIS.dbo.po_working_begin_dtl bd JOIN NMU_EIS.dbo.po_working_begin_hdr bh ON bh.po_working_begin_hdr_id = bd.po_working_begin_hdr_id
WHERE bh.po_working_hdr_id = @hdrId;

IF NOT EXISTS (SELECT 1 FROM NMU_EIS.dbo.po_working_hdr WHERE po_working_hdr_id = @hdrId AND c_code_ref = @code)
BEGIN PRINT N'ไม่พบใบเบิกตามเลข - ไม่ทำอะไร'; RETURN; END
IF NOT EXISTS (SELECT 1 FROM NMU_EIS.dbo.po_working_dtl WHERE po_working_hdr_id = @hdrId AND dc_expense_budget_type_id = @oldFund)
BEGIN PRINT N'ไม่พบแถวที่เป็นแหล่งเดิม (อาจแก้ไปแล้ว) - ไม่ทำอะไร'; RETURN; END
-- ป้องกัน: ใบเบิกที่ยังเดินอยู่ (ไม่ใช่ขั้น 4 = ยกเลิก) ห้ามแก้แหล่งเงินด้วยสคริปต์นี้
IF EXISTS (SELECT 1 FROM NMU_EIS.dbo.po_working_hdr WHERE po_working_hdr_id = @hdrId AND i_status_last <> 4)
BEGIN PRINT N'ใบเบิกยังไม่ถูกยกเลิก (i_status_last <> 4) - ไม่แก้'; RETURN; END

IF @apply = 1
BEGIN
    DECLARE @sfx VARCHAR(20) = CONVERT(VARCHAR(8), GETDATE(), 112) + '_' + REPLACE(CONVERT(VARCHAR(8), GETDATE(), 108), ':', '');
    DECLARE @s1 NVARCHAR(MAX) = N'SELECT * INTO NMU_EIS.dbo.' + QUOTENAME('bak_wd425_fund_' + @sfx + '_dtl') + N' FROM NMU_EIS.dbo.po_working_dtl WHERE po_working_hdr_id = ' + CAST(@hdrId AS NVARCHAR(20));
    DECLARE @s2 NVARCHAR(MAX) = N'SELECT bd.* INTO NMU_EIS.dbo.' + QUOTENAME('bak_wd425_fund_' + @sfx + '_begin') + N' FROM NMU_EIS.dbo.po_working_begin_dtl bd JOIN NMU_EIS.dbo.po_working_begin_hdr bh ON bh.po_working_begin_hdr_id = bd.po_working_begin_hdr_id WHERE bh.po_working_hdr_id = ' + CAST(@hdrId AS NVARCHAR(20));
    BEGIN TRAN;
    EXEC (@s1); EXEC (@s2);
    UPDATE NMU_EIS.dbo.po_working_dtl SET dc_expense_budget_type_id = @newFund
    WHERE po_working_hdr_id = @hdrId AND dc_expense_budget_type_id = @oldFund;
    IF @@ROWCOUNT <> 1 BEGIN ROLLBACK; PRINT N'จำนวนแถว po_working_dtl ไม่ตรง - ย้อนกลับ'; RETURN; END
    UPDATE bd SET bd.dc_expense_budget_type_id = @newFund
    FROM NMU_EIS.dbo.po_working_begin_dtl bd JOIN NMU_EIS.dbo.po_working_begin_hdr bh ON bh.po_working_begin_hdr_id = bd.po_working_begin_hdr_id
    WHERE bh.po_working_hdr_id = @hdrId AND bd.dc_expense_budget_type_id = @oldFund;
    COMMIT;
    PRINT N'สำรองไว้ที่ NMU_EIS.dbo.bak_wd425_fund_' + @sfx + N'_dtl / _begin';
    PRINT N'--- หลังแก้ ---';
    SELECT 'po_working_dtl' AS k, d.po_working_dtl_id AS id, d.dc_expense_budget_type_id AS fund FROM NMU_EIS.dbo.po_working_dtl d WHERE d.po_working_hdr_id = @hdrId
    UNION ALL
    SELECT 'po_working_begin_dtl', bd.po_working_begin_dtl_id, bd.dc_expense_budget_type_id FROM NMU_EIS.dbo.po_working_begin_dtl bd JOIN NMU_EIS.dbo.po_working_begin_hdr bh ON bh.po_working_begin_hdr_id = bd.po_working_begin_hdr_id WHERE bh.po_working_hdr_id = @hdrId;
END
