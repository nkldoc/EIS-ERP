-- ตรวจแหล่งเงินไม่ตรงต้นทาง (อ่านอย่างเดียว ไม่แก้ข้อมูล) รันได้หลายรอบ
-- เทียบแหล่งเงินของใบตรวจรับ / งวด / ใบเบิก กับแหล่งเงินที่ PR มี (sp_tor, sp_tor_dtl, สัญญา 1-3, การจองเงิน)
-- "ไม่ตรง" = แหล่งเงินที่ใช้ ไม่อยู่ในชุดแหล่งเงินของ PR นั้นเลย (ไม่ใช่เทียบกับค่าเดียว จึงไม่นับ PR ที่มีหลายแหล่ง)
-- แก้ @since ถ้าต้องการช่วงอื่น ผลหลายตาราง: 1 สรุป, 2 ใบตรวจรับ, 3 ใบเบิก
SET NOCOUNT ON;
DECLARE @since DATE = '2025-10-01';

IF OBJECT_ID('tempdb..#allowed') IS NOT NULL DROP TABLE #allowed;
SELECT x.tor_id, x.fund INTO #allowed FROM (
    SELECT tor_id, dc_expense_budget_type_id AS fund FROM NMU_ERP.dbo.sp_tor WHERE dc_expense_budget_type_id IS NOT NULL
    UNION SELECT tor_id, dc_expense_budget_type2_id FROM NMU_ERP.dbo.sp_tor WHERE dc_expense_budget_type2_id IS NOT NULL
    UNION SELECT tor_id, dc_expense_budget_type3_id FROM NMU_ERP.dbo.sp_tor WHERE dc_expense_budget_type3_id IS NOT NULL
    UNION SELECT sp_tor_id, dc_bg_budget_type_id FROM NMU_ERP.dbo.sp_tor_dtl WHERE dc_bg_budget_type_id IS NOT NULL
    UNION SELECT sp_tor_id, dc_expense_budget_type_id FROM NMU_ERP.dbo.sp_tor_contract WHERE dc_expense_budget_type_id IS NOT NULL
    UNION SELECT sp_tor_id, dc_expense_budget_type2_id FROM NMU_ERP.dbo.sp_tor_contract WHERE dc_expense_budget_type2_id IS NOT NULL
    UNION SELECT sp_tor_id, dc_expense_budget_type3_id FROM NMU_ERP.dbo.sp_tor_contract WHERE dc_expense_budget_type3_id IS NOT NULL
    UNION SELECT pr_id, dc_budget_type_id FROM NMU_EIS.dbo.bg_reserve_money WHERE i_sys = 1 AND i_enable = 1 AND dc_budget_type_id IS NOT NULL
) x;
CREATE CLUSTERED INDEX ix ON #allowed(tor_id, fund);

-- ใบตรวจรับ: แหล่งเงินในใบตรวจรับ vs ชุดแหล่งเงินของ PR
IF OBJECT_ID('tempdb..#chk') IS NOT NULL DROP TABLE #chk;
SELECT h.sp_check_period_hdr_id, h.c_code AS chk_code, h.po_working_hdr_id, c.c_code AS contract_code, t.tor_id, t.c_code AS pr,
       d.dc_bg_budget_type_id AS chk_fund, p.dc_expense_budget_type_id AS period_fund,
       (SELECT STRING_AGG(CAST(a.fund AS VARCHAR(10)), ',') FROM #allowed a WHERE a.tor_id = t.tor_id) AS pr_funds
INTO #chk
FROM NMU_ERP.dbo.sp_check_period_dtl d
JOIN NMU_ERP.dbo.sp_check_period_hdr h ON h.sp_check_period_hdr_id = d.sp_check_period_hdr_id
JOIN NMU_ERP.dbo.sp_tor_hdr_period p ON p.sp_tor_hdr_period_id = d.sp_tor_hdr_period_id
JOIN NMU_ERP.dbo.sp_tor_contract c ON c.sp_tor_contract_id = p.sp_tor_contract_id
JOIN NMU_ERP.dbo.sp_tor t ON t.tor_id = c.sp_tor_id
WHERE h.c_code IS NOT NULL AND ISNULL(h.i_enabled,1) = 1 AND CAST(h.d_create AS DATE) >= @since;

-- 1) สรุป
SELECT N'1 สรุป' AS chk,
       (SELECT COUNT(*) FROM #chk) AS chk_rows,
       (SELECT COUNT(*) FROM #chk k WHERE k.chk_fund IS NOT NULL AND NOT EXISTS (SELECT 1 FROM #allowed a WHERE a.tor_id = k.tor_id AND a.fund = k.chk_fund)) AS chk_not_in_pr,
       (SELECT COUNT(*) FROM #chk k WHERE k.period_fund IS NOT NULL AND NOT EXISTS (SELECT 1 FROM #allowed a WHERE a.tor_id = k.tor_id AND a.fund = k.period_fund)) AS period_not_in_pr;

-- 2) ใบตรวจรับที่แหล่งเงิน (ใบตรวจรับหรืองวด) ไม่อยู่ในชุดแหล่งเงินของ PR
SELECT N'2 ใบตรวจรับไม่ตรง' AS chk, k.chk_code, k.pr, k.contract_code, k.chk_fund, k.period_fund, k.pr_funds, k.po_working_hdr_id
FROM #chk k
WHERE (k.chk_fund IS NOT NULL AND NOT EXISTS (SELECT 1 FROM #allowed a WHERE a.tor_id = k.tor_id AND a.fund = k.chk_fund))
   OR (k.period_fund IS NOT NULL AND NOT EXISTS (SELECT 1 FROM #allowed a WHERE a.tor_id = k.tor_id AND a.fund = k.period_fund))
ORDER BY k.chk_code;

-- 3) ใบเบิกที่แหล่งเงินต่างจากใบตรวจรับ (ใบเบิกเป็น snapshot ตอนสร้าง) เฉพาะใบเบิกที่ยังใช้งาน
SELECT N'3 ใบเบิกต่างจากใบตรวจรับ' AS chk, k.chk_code, k.pr, wh.c_code_ref AS wd_code, wh.i_status_last, wd.dc_expense_budget_type_id AS wd_fund, k.chk_fund
FROM #chk k
JOIN NMU_EIS.dbo.po_working_hdr wh ON wh.po_working_hdr_id = k.po_working_hdr_id
JOIN NMU_EIS.dbo.po_working_dtl wd ON wd.po_working_hdr_id = wh.po_working_hdr_id
WHERE k.chk_fund IS NOT NULL AND wd.dc_expense_budget_type_id IS NOT NULL AND wd.dc_expense_budget_type_id <> k.chk_fund
ORDER BY k.chk_code;
