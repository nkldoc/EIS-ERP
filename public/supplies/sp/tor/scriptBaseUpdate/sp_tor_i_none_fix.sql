USE [NMU_ERP];
GO
IF COL_LENGTH('dbo.sp_tor', 'i_none_fix') IS NULL
BEGIN
    ALTER TABLE dbo.sp_tor ADD i_none_fix BIT NULL
        CONSTRAINT DF_sp_tor_i_none_fix DEFAULT (0);
END;
GO
IF EXISTS (SELECT 1 FROM sys.extended_properties
           WHERE major_id=OBJECT_ID('dbo.sp_tor')
             AND minor_id=COLUMNPROPERTY(OBJECT_ID('dbo.sp_tor'),'i_none_fix','ColumnId')
             AND name=N'MS_Description')
    EXEC sys.sp_updateextendedproperty @name=N'MS_Description',
        @value=N'สัญญาเบิกจ่ายตามจริง (งวดงาน/เงินเพิ่มลด): 1=เลือกสำหรับโครงการต่อเนื่อง (i_type_bg=2,3) หรือจะซื้อจะขาย (i_type_contract=3 หรือสัญญา i_is_po=1) และส่งต่อ PR ลูกตามสัญญาแม่; 0 หรือ NULL=ไม่เลือก',
        @level0type=N'SCHEMA',@level0name=N'dbo',@level1type=N'TABLE',@level1name=N'sp_tor',@level2type=N'COLUMN',@level2name=N'i_none_fix';
ELSE
    EXEC sys.sp_addextendedproperty @name=N'MS_Description',
        @value=N'สัญญาเบิกจ่ายตามจริง (งวดงาน/เงินเพิ่มลด): 1=เลือกสำหรับโครงการต่อเนื่อง (i_type_bg=2,3) หรือจะซื้อจะขาย (i_type_contract=3 หรือสัญญา i_is_po=1) และส่งต่อ PR ลูกตามสัญญาแม่; 0 หรือ NULL=ไม่เลือก',
        @level0type=N'SCHEMA',@level0name=N'dbo',@level1type=N'TABLE',@level1name=N'sp_tor',@level2type=N'COLUMN',@level2name=N'i_none_fix';
GO
UPDATE t SET i_none_fix=0 FROM dbo.sp_tor t
WHERE t.i_none_fix=1 AND ISNULL(t.i_type_bg,0) NOT IN (2,3)
AND ISNULL(t.i_type_contract,0)<>3
AND NOT EXISTS (SELECT 1 FROM dbo.sp_tor_contract sale WHERE sale.sp_tor_id=t.tor_id AND sale.i_enabled=1 AND sale.i_is_po=1)
AND NOT EXISTS (SELECT 1 FROM dbo.sp_tor_contract c
                INNER JOIN dbo.sp_tor_contract mother ON mother.sp_tor_contract_id=c.parent_id
                WHERE c.sp_tor_id=t.tor_id);
GO
