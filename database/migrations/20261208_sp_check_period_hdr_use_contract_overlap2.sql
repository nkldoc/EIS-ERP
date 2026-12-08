/* Run in NMU_ERP. Persist which contract carryover document an inspection uses.
   1 = contract document 2; 0 = normal/document 1.
   NULL = legacy inspection: infer from its existing c_overlap until explicitly saved.
   No existing reservation amounts or document codes are changed by this migration. */
IF COL_LENGTH('dbo.sp_check_period_hdr', 'use_contract_overlap2') IS NULL
BEGIN
    ALTER TABLE dbo.sp_check_period_hdr ADD use_contract_overlap2 BIT NULL;
END;
GO
IF NOT EXISTS (
    SELECT 1 FROM sys.extended_properties
    WHERE major_id=OBJECT_ID('dbo.sp_check_period_hdr')
      AND minor_id=COLUMNPROPERTY(OBJECT_ID('dbo.sp_check_period_hdr'),'use_contract_overlap2','ColumnId')
      AND name=N'MS_Description'
)
BEGIN
    EXEC sys.sp_addextendedproperty @name=N'MS_Description',
        @value=N'ตัวเลือกใบกันของใบตรวจรับ: 1=ใช้ใบกันที่ 2 ของสัญญา, 0=ใช้ตามปกติ/ใบที่ 1, NULL=ข้อมูลเดิมให้ตรวจจากเลขใบกันที่บันทึกไว้',
        @level0type=N'SCHEMA', @level0name=N'dbo',
        @level1type=N'TABLE', @level1name=N'sp_check_period_hdr',
        @level2type=N'COLUMN', @level2name=N'use_contract_overlap2';
END;
GO
