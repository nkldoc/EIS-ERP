/* ============================================================================
   sp_plan_budget_excel_import.sql  (NMU_ERP)  รันได้ซ้ำ
   รองรับหน้า "นำเข้าไฟล์แผน" (bi/Budget_Plan_Import.php) ที่อ่าน Excel ทะเบียนคุมการใช้จ่ายงปม.
   เพื่อให้แดชบอร์ด (Budget_Procurement_Summary) ตรงกับ Excel

   คอลัมน์ Excel -> sp_plan_budget
     A ลำดับรวม                -> i_seq            (ใหม่)
     B รหัสแผน                 -> plan_code
     C รายการ                  -> c_name
     D งบประมาณ                -> f_budget
     J สถานะการดำเนินงาน        -> c_status
     K เลขที่หนังสือ(2)         -> c_doc_ref
     L จำนวนเงิน(3) ขออนุมัติ    -> f_approve_amt
     M คงเหลือหลังขออนุมัติ      -> f_remain
     N คงเหลืออยู่ระหว่างดำเนินการ -> f_remain_wip     (ใหม่)
     O คงเหลือยังไม่ดำเนินการ     -> f_remain_notstart (ใหม่)
     P ยกเลิกไม่ดำเนินการ        -> f_cancel_amt     (ใหม่)
     Q เลข PR(5)               -> c_pr_code
     R ทีมซื้อจ้าง / S เจ้าหน้าที่  -> c_team / c_officer (ใหม่)
     T สถานะปัจจุบัน            -> c_cur_status     (ใหม่)
   ============================================================================ */
USE NMU_ERP;

IF COL_LENGTH('dbo.sp_plan_budget', 'i_seq')             IS NULL ALTER TABLE dbo.sp_plan_budget ADD i_seq INT NULL;
IF COL_LENGTH('dbo.sp_plan_budget', 'f_remain_wip')      IS NULL ALTER TABLE dbo.sp_plan_budget ADD f_remain_wip DECIMAL(18,2) NULL;
IF COL_LENGTH('dbo.sp_plan_budget', 'f_remain_notstart') IS NULL ALTER TABLE dbo.sp_plan_budget ADD f_remain_notstart DECIMAL(18,2) NULL;
IF COL_LENGTH('dbo.sp_plan_budget', 'f_cancel_amt')      IS NULL ALTER TABLE dbo.sp_plan_budget ADD f_cancel_amt DECIMAL(18,2) NULL;
IF COL_LENGTH('dbo.sp_plan_budget', 'c_team')            IS NULL ALTER TABLE dbo.sp_plan_budget ADD c_team NVARCHAR(100) NULL;
IF COL_LENGTH('dbo.sp_plan_budget', 'c_officer')         IS NULL ALTER TABLE dbo.sp_plan_budget ADD c_officer NVARCHAR(200) NULL;
IF COL_LENGTH('dbo.sp_plan_budget', 'c_cur_status')      IS NULL ALTER TABLE dbo.sp_plan_budget ADD c_cur_status NVARCHAR(200) NULL;
IF COL_LENGTH('dbo.sp_plan_budget', 'd_import')          IS NULL ALTER TABLE dbo.sp_plan_budget ADD d_import DATETIME NULL;
/* ยอดแยกตามแหล่งเงินของแผนที่แถวย่อยใน Excel ใช้ตั้งแต่ 2 แหล่ง (JSON) */
IF COL_LENGTH('dbo.sp_plan_budget', 'c_fund_split')      IS NULL ALTER TABLE dbo.sp_plan_budget ADD c_fund_split NVARCHAR(MAX) NULL;
/* ชื่อรายการของแถวย่อยใน Excel แยกตามเลข PR (JSON) */
IF COL_LENGTH('dbo.sp_plan_budget', 'c_sub_items')       IS NULL ALTER TABLE dbo.sp_plan_budget ADD c_sub_items NVARCHAR(MAX) NULL;
/* แผนที่ซื้อหลาย PR เก็บเลข PR / เลขหนังสือรวมกันในช่องเดียว ต้องกว้างขึ้น */
IF COL_LENGTH('dbo.sp_plan_budget', 'c_pr_code') BETWEEN 0 AND 3999 ALTER TABLE dbo.sp_plan_budget ALTER COLUMN c_pr_code NVARCHAR(2000) NULL;
IF COL_LENGTH('dbo.sp_plan_budget', 'c_doc_ref') BETWEEN 0 AND 3999 ALTER TABLE dbo.sp_plan_budget ALTER COLUMN c_doc_ref NVARCHAR(2000) NULL;

IF OBJECT_ID('dbo.sp_plan_budget_import_log') IS NULL
BEGIN
    CREATE TABLE dbo.sp_plan_budget_import_log (
        sp_plan_budget_import_log_id INT IDENTITY(1,1) PRIMARY KEY,
        i_year          INT           NOT NULL,
        c_file_name     NVARCHAR(300) NULL,
        c_sheet_name    NVARCHAR(200) NULL,
        n_rows          INT           NULL,     -- จำนวนรหัสแผนในไฟล์
        n_seq_max       INT           NULL,     -- ลำดับรวมสูงสุด (เช่น 730)
        n_updated       INT           NULL,
        n_inserted      INT           NULL,
        f_budget_total  DECIMAL(18,2) NULL,
        f_approve_total DECIMAL(18,2) NULL,
        dc_user_id      INT           NULL,
        d_import        DATETIME      NOT NULL DEFAULT GETDATE(),
        c_remark        NVARCHAR(500) NULL
    );
END

/* ยอด "รวมทั้งสิ้น" ของ Excel (คอลัมน์ D, L-P ตามแถวรวมท้ายชีต) เก็บไว้ที่ประวัติการนำเข้า
   แดชบอร์ดกล่อง 1-5 ใช้ยอดนี้ (รวมแถวที่มียอดแต่ไม่มีรหัสแผนด้วย) ให้ตรงกับ Excel */
IF COL_LENGTH('dbo.sp_plan_budget_import_log', 'f_total_d') IS NULL ALTER TABLE dbo.sp_plan_budget_import_log ADD f_total_d DECIMAL(18,2) NULL;
IF COL_LENGTH('dbo.sp_plan_budget_import_log', 'f_total_l') IS NULL ALTER TABLE dbo.sp_plan_budget_import_log ADD f_total_l DECIMAL(18,2) NULL;
IF COL_LENGTH('dbo.sp_plan_budget_import_log', 'f_total_m') IS NULL ALTER TABLE dbo.sp_plan_budget_import_log ADD f_total_m DECIMAL(18,2) NULL;
IF COL_LENGTH('dbo.sp_plan_budget_import_log', 'f_total_n') IS NULL ALTER TABLE dbo.sp_plan_budget_import_log ADD f_total_n DECIMAL(18,2) NULL;
IF COL_LENGTH('dbo.sp_plan_budget_import_log', 'f_total_o') IS NULL ALTER TABLE dbo.sp_plan_budget_import_log ADD f_total_o DECIMAL(18,2) NULL;
IF COL_LENGTH('dbo.sp_plan_budget_import_log', 'f_total_p') IS NULL ALTER TABLE dbo.sp_plan_budget_import_log ADD f_total_p DECIMAL(18,2) NULL;

/* ยอดงบประมาณที่ได้รับจัดสรร (คอลัมน์ I ของ Excel) - กล่องที่ 1 ของแดชบอร์ด */
IF COL_LENGTH('dbo.sp_plan_budget_import_log', 'f_total_i') IS NULL ALTER TABLE dbo.sp_plan_budget_import_log ADD f_total_i DECIMAL(18,2) NULL;
