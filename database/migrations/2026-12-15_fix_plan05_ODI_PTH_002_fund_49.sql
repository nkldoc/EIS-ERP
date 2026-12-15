-- แผน 05-ODI-PTH-002-2570 (เครื่องปั่นเหวี่ยงเซลล์): ชีตเดิมระบุ "05 เงิน สปสช." ซึ่งไม่มีในระบบ
-- ปัจจุบันย้ายไปเป็นเงินรายได้ส่วนงาน (49) แล้ว แต่ชีตยังไม่ได้อัปเดต -> ตั้งแหล่งเงินในระบบเป็น 49
-- (ถ้ามีการนำเข้า Excel/ชีตซ้ำก่อนแก้ชีต ค่านี้อาจถูกเขียนทับ ให้แก้ชีตเป็นเงินรายได้ส่วนงานด้วย)
USE NMU_ERP;
SET NOCOUNT ON;

SELECT sp_plan_budget_id, plan_code, dc_expense_budget_type_id, c_sheet_remark
FROM sp_plan_budget WHERE plan_code = '05-ODI-PTH-002-2570' AND i_enabled = 1;

UPDATE sp_plan_budget
SET dc_expense_budget_type_id = 49,
    c_sheet_remark = CASE WHEN c_pr_code IS NULL OR LTRIM(RTRIM(c_pr_code)) = '' THEN N'ยังไม่มีเลข PR' ELSE NULL END
WHERE plan_code = '05-ODI-PTH-002-2570' AND i_enabled = 1 AND dc_expense_budget_type_id IS NULL;

SELECT sp_plan_budget_id, plan_code, dc_expense_budget_type_id, c_sheet_remark
FROM sp_plan_budget WHERE plan_code = '05-ODI-PTH-002-2570' AND i_enabled = 1;
