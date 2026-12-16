-- ตรวจแหล่งเงินของใบตรวจรับ 03AP70100107/03 (อ่านอย่างเดียว ไม่แก้ข้อมูล) รันบน server แล้วส่งผลทุกตารางกลับมา
-- ร่างใบขอเบิก (PDF) อ่านแหล่งเงินจาก NMU_ERP.sp_check_period_dtl.dc_bg_budget_type_id (ถ้าว่างใช้ของ PR)
-- ที่ต้องเป็นเงินรายได้ส่วนงาน = id 49 ; id 2 = เงินรายได้คณะแพทย์ฯ-โรงพยาบาล (เก่า)
SET NOCOUNT ON;
DECLARE @code NVARCHAR(50) = N'03AP70100107/03';
DECLARE @hdr BIGINT = (SELECT TOP 1 sp_check_period_hdr_id FROM NMU_ERP.dbo.sp_check_period_hdr WHERE c_code = @code);
SELECT N'0 ใบตรวจรับ (ERP)' AS chk, h.sp_check_period_hdr_id, h.c_code, h.c_overlap, h.po_working_hdr_id, h.sp_tor_contract_id
FROM NMU_ERP.dbo.sp_check_period_hdr h WHERE h.sp_check_period_hdr_id = @hdr;

-- 1) ที่ PDF ร่างอ่านโดยตรง
SELECT N'1 sp_check_period_dtl' AS chk, d.sp_check_period_dtl_id, d.dc_bg_budget_type_id AS fund, t.c_name AS fund_name
FROM NMU_ERP.dbo.sp_check_period_dtl d LEFT JOIN NMU_DATACENTER.dbo.dc_expense_budget_type t ON t.dc_expense_budget_type_id = d.dc_bg_budget_type_id
WHERE d.sp_check_period_hdr_id = @hdr;

-- 2) งวดและสัญญา (ต้นทางของค่าในข้อ 1)
SELECT N'2 งวด/สัญญา' AS chk, p.sp_tor_hdr_period_id, p.i_period, p.dc_expense_budget_type_id AS period_fund,
       c.sp_tor_contract_id, c.dc_expense_budget_type_id AS contract_fund
FROM NMU_ERP.dbo.sp_check_period_dtl d
JOIN NMU_ERP.dbo.sp_tor_hdr_period p ON p.sp_tor_hdr_period_id = d.sp_tor_hdr_period_id
JOIN NMU_ERP.dbo.sp_tor_contract c ON c.sp_tor_contract_id = p.sp_tor_contract_id
WHERE d.sp_check_period_hdr_id = @hdr;
SELECT N'2 sp_tor_dtl_period' AS chk, tp.sp_tor_dtl_period_id, tp.dc_bg_budget_type_id AS fund
FROM NMU_ERP.dbo.sp_tor_dtl_period tp
WHERE tp.sp_tor_hdr_period_id IN (SELECT sp_tor_hdr_period_id FROM NMU_ERP.dbo.sp_check_period_dtl WHERE sp_check_period_hdr_id = @hdr);

-- 3) ใบกัน 69-102-03-1-0044 และการจองเงิน (ฝั่ง NMU_EIS)
SELECT N'3 ใบกัน' AS chk, o.bg_overlap_hdr_id, o.c_code, o.dc_expense_budget_type_id AS fund
FROM NMU_EIS.dbo.bg_overlap_hdr o WHERE o.c_code = (SELECT c_overlap FROM NMU_ERP.dbo.sp_check_period_hdr WHERE sp_check_period_hdr_id = @hdr);
SELECT N'3 การจองเงิน' AS chk, r.bg_reserve_money_id, r.dc_budget_type_id AS fund, r.i_enable, r.i_last, r.i_reserve
FROM NMU_EIS.dbo.bg_reserve_money r WHERE r.chk_id = @hdr AND r.i_sys = 1;

-- 4) ใบเบิก (ถ้ามี)
SELECT N'4 ใบเบิก' AS chk, h.po_working_hdr_id, h.c_code_ref, h.i_status_last, d.dc_expense_budget_type_id AS dtl_fund
FROM NMU_EIS.dbo.po_working_hdr h LEFT JOIN NMU_EIS.dbo.po_working_dtl d ON d.po_working_hdr_id = h.po_working_hdr_id
WHERE h.po_working_hdr_id = (SELECT po_working_hdr_id FROM NMU_ERP.dbo.sp_check_period_hdr WHERE sp_check_period_hdr_id = @hdr);
