/* ============================================================================
   create_sp_tor_budget_edit_req.sql  (NMU_ERP)  รันได้ซ้ำ (ไม่ซ้ำตาราง)
   คำขอแก้ไข ประเภท PR / แหล่งเงิน ของ PR ที่ทำสัญญาแล้ว (ปุ่มที่หน้า ST0009)
   ผู้ส่งคำขอ = เจ้าของเรื่อง -> ผู้อนุมัติ = พี่เกด (prBudget) ตามที่ตกลงกัน
   i_status : 1 = รออนุมัติ, 2 = อนุมัติแล้ว, 3 = ไม่อนุมัติ
   c_fund_action : 'change' = เปลี่ยนแหล่งเงิน, 'cancel' = ยกเลิกแหล่งเงิน (คืนการจอง)
   ============================================================================ */
USE NMU_ERP;
IF OBJECT_ID('dbo.sp_tor_budget_edit_req') IS NULL
BEGIN
    CREATE TABLE dbo.sp_tor_budget_edit_req (
        sp_tor_budget_edit_req_id INT IDENTITY(1,1) PRIMARY KEY,
        sp_tor_id                 INT           NOT NULL,
        sp_tor_contract_id        INT           NULL,
        old_i_type_bg             INT           NULL,   -- ประเภท PR เดิม
        new_i_type_bg             INT           NULL,   -- ประเภท PR ที่ขอ
        old_dc_expense_budget_type_id INT       NULL,   -- แหล่งเงินเดิม
        new_dc_expense_budget_type_id INT       NULL,   -- แหล่งเงินที่ขอ (เมื่อเปลี่ยน)
        c_fund_action             NVARCHAR(20)  NOT NULL DEFAULT 'change',
        c_reason                  NVARCHAR(1000) NOT NULL,
        i_status                  TINYINT       NOT NULL DEFAULT 1,
        dc_user_req_id            INT           NULL,
        dc_user_req_cost_id       INT           NULL,
        d_req                     DATETIME      NOT NULL DEFAULT GETDATE(),
        c_result_comment          NVARCHAR(1000) NULL,
        dc_user_result_id         INT           NULL,
        d_result                  DATETIME      NULL
    );
    CREATE INDEX IX_sp_tor_budget_edit_req_tor ON dbo.sp_tor_budget_edit_req (sp_tor_id, i_status);
END

-- เพิ่มคอลัมน์ผลการอนุมัติจริง (ใช้แสดง ก่อนแก้ไข / หลังแก้ไข) - รันซ้ำได้
IF COL_LENGTH('dbo.sp_tor_budget_edit_req', 'approved_i_type_bg') IS NULL
    ALTER TABLE dbo.sp_tor_budget_edit_req ADD approved_i_type_bg INT NULL;
IF COL_LENGTH('dbo.sp_tor_budget_edit_req', 'approved_cancel') IS NULL
    ALTER TABLE dbo.sp_tor_budget_edit_req ADD approved_cancel TINYINT NULL;
