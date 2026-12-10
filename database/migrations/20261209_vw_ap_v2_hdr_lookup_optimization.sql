-- Creates dbo.vw_ap_v2_hdr_demo; does not modify dbo.vw_ap_v2_hdr.
-- CREATE VIEW requires the demo view not to exist. Not executed automatically.
-- Unique keys use a shared lookup. Duplicate keys retain independent unordered
-- TOP 1 lookups as in the original. Original ambiguity is not resolved here.
-- TOP (2) bounds duplicate detection; measure actual IO/time before deployment.
USE [NMU_EIS];
GO
SET ANSI_NULLS ON;
SET QUOTED_IDENTIFIER ON;
SET XACT_ABORT ON;
BEGIN TRY
    BEGIN TRANSACTION;
    EXEC sys.sp_executesql N'CREATE VIEW [dbo].[vw_ap_v2_hdr_demo]
AS 
SELECT
		0 as i_ap_menu,''AP ตรวจรับ งวดปกติ (ค่าวัสดุ/ค่าใช้จ่าย/งานระหว่างดำเนินการ)'' as c_ap_menu,concat(''0'',a.sp_check_period_hdr_id) as panda_id
		,a.system_type
		,a.sub_system_type
		,a.f_net_total_price
		,a.c_contract
		,a.sp_check_period_hdr_id
		,a.sp_tor_hdr_period_id
		,a.sp_tor_contract_id
		,a.c_code
		,a.c_arrive_code
		,a.c_checking_code 
		,convert(VARCHAR(10), a.d_checking_date, 120) as d_checking_date
		,convert(VARCHAR(10), a.d_gen_date_ap, 120) as d_gen_date_ap
		,a.i_period
		,a.i_is_last
		,a.dc_cost_acc_id
		,a.cost_name as c_cost_sub_name	 /* ฝ่าย */
		,a.dc_cost_id
		,a.c_sub
		,a.c_acc_name AS cost_name	 /* คณะ */
		,a.po_expense_id
		,a.c_expense
		,a.dc_bg_budget_type_id
		,a.c_bg_budget
		,a.c_name
		,a.dc_creditor_id
		,a.c_creditor
		,a.i_purchase
		,a.c_purchase
		,a.po_working_hdr_id
		,a.po_code
		,a.c_code_tor
		
		,ISNULL((CASE WHEN map_ap.match_count > 1 THEN (SELECT TOP 1 qq.dc_map_send_ap_id FROM NMU_DATACENTER.dbo.dc_map_send_ap qq
    WHERE qq.sp_check_period_hdr_id = a.sp_check_period_hdr_id
      AND qq.i_enable = 1 AND qq.i_type_doc = 1 AND qq.i_sys = a.system_type
      AND (qq.i_type_doc_dtl = 0 OR qq.i_type_doc_dtl IS NULL) AND qq.dc_cost_acc_id = a.dc_cost_acc_id) ELSE map_ap.dc_map_send_ap_id END),0) as dc_map_send_ap_id
		,ISNULL((CASE WHEN map_ap.match_count > 1 THEN (SELECT TOP 1 qq.i_send_jv FROM NMU_DATACENTER.dbo.dc_map_send_ap qq
    WHERE qq.sp_check_period_hdr_id = a.sp_check_period_hdr_id
      AND qq.i_enable = 1 AND qq.i_type_doc = 1 AND qq.i_sys = a.system_type
      AND (qq.i_type_doc_dtl = 0 OR qq.i_type_doc_dtl IS NULL) AND qq.dc_cost_acc_id = a.dc_cost_acc_id) ELSE map_ap.i_send_jv END),1) as i_send_jv
		,(CASE WHEN map_ap.match_count > 1 THEN (SELECT TOP 1 qq.c_send_jv FROM NMU_DATACENTER.dbo.dc_map_send_ap qq
    WHERE qq.sp_check_period_hdr_id = a.sp_check_period_hdr_id
      AND qq.i_enable = 1 AND qq.i_type_doc = 1 AND qq.i_sys = a.system_type
      AND (qq.i_type_doc_dtl = 0 OR qq.i_type_doc_dtl IS NULL) AND qq.dc_cost_acc_id = a.dc_cost_acc_id) ELSE map_ap.c_send_jv END) as c_send_jv
		,ISNULL((CASE WHEN map_ap.match_count > 1 THEN (SELECT TOP 1 qq.gl_tran_hdr_id FROM NMU_DATACENTER.dbo.dc_map_send_ap qq
    WHERE qq.sp_check_period_hdr_id = a.sp_check_period_hdr_id
      AND qq.i_enable = 1 AND qq.i_type_doc = 1 AND qq.i_sys = a.system_type
      AND (qq.i_type_doc_dtl = 0 OR qq.i_type_doc_dtl IS NULL) AND qq.dc_cost_acc_id = a.dc_cost_acc_id) ELSE map_ap.gl_tran_hdr_id END),0) as gl_tran_hdr_id_no1
 		
 		,(SELECT TOP 1 tt.i_sub_status FROM NMU_EIS..po_working_hdr tt WHERE tt.po_working_hdr_id=a.po_working_hdr_id and tt.i_enable=1 and convert(decimal(18,2),tt.i_sub_status) >= ''0.30'') as i_sub_status_po
 		,a.check_pdf 
		,convert(VARCHAR(10), a.d_audit_date, 120)  as d_audit_date
		,a.c_code_pv
		,a.i_pdf_dtl_outside
		,a.i_sub_status
		,a.dc_user_create
		,a.c_acc_id_dr
		,a.c_acc_id_cr
		,a.i_err_type1_dr
		,a.i_err_type1_cr
		,a.i_err_type2
		,a.i_err_type3
		,0 as i_err_type4
		,a.i_err_type5_dr
		,a.i_err_type5_cr
		,a.c_expense_budget_type 
		,NULL as d_arrive 
		,0 as gl_tran_hdr_id_prm
		,0 as gl_tran_hdr_id_ir
		,NULL as inv_imp_supplies_hdr_id
		,NULL as c_code_inv
		,NULL as imp_assetall_supplies_hdr_id
		,0 AS f_money_asset
		,a.i_is_fm
		,NULL as i_send_jv_prm
		,NULL as i_send_jv_ir
		,NULL as i_err_type6_monthly
		,NULL as i_bg_many
		,NULL as i_type_asset
		,a.dc_map_send_ap_id_reverse
		,a.dc_map_send_ap_id_reverse2
		,a.dc_map_send_ap_id_reverse3
		,a.dc_map_send_ap_id_reverse4
		,a.dc_map_send_ap_id_reverse5 
		,NULL as i_register
		,NULL as i_is_register
		,a.gl_tran_hdr_id_no2
		,a.gl_tran_hdr_id_no3
		,a.gl_tran_hdr_id_no4
		,a.gl_tran_hdr_id_no5
		,case 
			when (a.system_type=1) then ISNULL((CASE WHEN cancel_acc.match_count > 1 THEN (SELECT TOP 1 jj.sp_check_period_disable_acc_id FROM NMU_ERP.dbo.sp_check_period_disable_acc jj
    WHERE a.system_type = 1 AND jj.sp_check_period_hdr_id = a.sp_check_period_hdr_id
      AND jj.i_enable = 1 AND jj.sp_check_period_disable_acc_id > 0) ELSE cancel_acc.sp_check_period_disable_acc_id END),0)
			when (a.system_type=3) then 0
			else 0
		end as sp_check_period_disable_acc_id

		,case 
			when (a.system_type=1) then (CASE WHEN cancel_acc.match_count > 1 THEN (SELECT TOP 1 jj.c_comment FROM NMU_ERP.dbo.sp_check_period_disable_acc jj
    WHERE a.system_type = 1 AND jj.sp_check_period_hdr_id = a.sp_check_period_hdr_id
      AND jj.i_enable = 1 AND jj.sp_check_period_disable_acc_id > 0) ELSE cancel_acc.c_comment END)
			when (a.system_type=3) then NULL
			else NULL
		end as c_comment_acc

		,case 
			when (a.system_type=1) then (CASE WHEN cancel_acc.match_count > 1 THEN (SELECT TOP 1 jj.i_status FROM NMU_ERP.dbo.sp_check_period_disable_acc jj
    WHERE a.system_type = 1 AND jj.sp_check_period_hdr_id = a.sp_check_period_hdr_id
      AND jj.i_enable = 1 AND jj.sp_check_period_disable_acc_id > 0) ELSE cancel_acc.i_status END)
			when (a.system_type=3) then NULL
			else 0
		end as i_status_request_cancel

		,case 
			when (a.system_type=1) then convert(VARCHAR(10), (CASE WHEN cancel_acc.match_count > 1 THEN (SELECT TOP 1 jj.d_create FROM NMU_ERP.dbo.sp_check_period_disable_acc jj
    WHERE a.system_type = 1 AND jj.sp_check_period_hdr_id = a.sp_check_period_hdr_id
      AND jj.i_enable = 1 AND jj.sp_check_period_disable_acc_id > 0) ELSE cancel_acc.d_create END), 120) 
			when (a.system_type=3) then NULL
			else NULL
		end as d_create_request_disable

		,a.gl_tran_hdr_id_reverse_no1
		,a.gl_tran_hdr_id_reverse_no2
		,a.gl_tran_hdr_id_reverse_no3
		,a.dc_expense_budget_type_id
		,case when (a.i_is_fm=1) then ISNULL((SELECT TOP 1 qq.gl_tran_hdr_id FROM NMU_DATACENTER.dbo.dc_map_send_ap qq WHERE qq.sp_check_period_hdr_id=a.sp_check_period_hdr_id and qq.i_enable=1 and qq.i_type_doc=1 and qq.i_sys=a.system_type and isnull(qq.i_type_doc_dtl,0)=0 and qq.dc_cost_acc_id=a.dc_cost_id_fm),0) else 0 end as gl_tran_hdr_id_no1_fm
		,a.c_bg_year_ap
		 
		,convert(VARCHAR(10), a.d_docss_at_pv, 120)  as d_docss_at_pv
		,a.c_bg_year_pv
		,isnull(a.dc_cost_id_fm,0) as dc_cost_id_fm
FROM NMU_EIS..vw_ap_type0_hdr a

OUTER APPLY (
    SELECT TOP (1) candidate.*, COUNT_BIG(*) OVER () AS match_count
    FROM (
        SELECT TOP (2) qq.dc_map_send_ap_id, qq.i_send_jv, qq.c_send_jv, qq.gl_tran_hdr_id
        FROM NMU_DATACENTER.dbo.dc_map_send_ap qq
    WHERE qq.sp_check_period_hdr_id = a.sp_check_period_hdr_id
      AND qq.i_enable = 1 AND qq.i_type_doc = 1 AND qq.i_sys = a.system_type
      AND (qq.i_type_doc_dtl = 0 OR qq.i_type_doc_dtl IS NULL) AND qq.dc_cost_acc_id = a.dc_cost_acc_id
    ) candidate
) map_ap
OUTER APPLY (
    SELECT TOP (1) candidate.*, COUNT_BIG(*) OVER () AS match_count
    FROM (
        SELECT TOP (2) jj.sp_check_period_disable_acc_id, jj.c_comment, jj.i_status, jj.d_create
        FROM NMU_ERP.dbo.sp_check_period_disable_acc jj
    WHERE a.system_type = 1 AND jj.sp_check_period_hdr_id = a.sp_check_period_hdr_id
      AND jj.i_enable = 1 AND jj.sp_check_period_disable_acc_id > 0
    ) candidate
) cancel_acc
WHERE  NOT EXISTS (SELECT 1 FROM (VALUES (''AP'') , (''CH'')  ) AS patterns(p) WHERE left(a.c_code,2) = p )
	
UNION ALL 
SELECT  1 as i_ap_menu,''AP ตรวจรับ งวดพิเศษ#1 : บันทึกครุภัณฑ์ที่ขึ้นทะเบียนสินทรัพย์แล้ว (AP)'' as c_ap_menu,concat(''1'',b.sp_check_period_hdr_id) as panda_id
		,b.system_type
		,b.sub_system_type
		,b.f_net_total_price
		,b.c_contract
		,b.sp_check_period_hdr_id
		,b.sp_tor_hdr_period_id
		,b.sp_tor_contract_id
		,b.c_code
		,b.c_arrive_code
		,b.c_checking_code
		,convert(VARCHAR(10), b.d_checking_date, 120) as d_checking_date
		,convert(VARCHAR(10), b.d_gen_date_ap, 120) as d_gen_date_ap
		,b.i_period
		,b.i_is_last
		,b.dc_cost_acc_id
		,b.cost_name as c_cost_sub_name		/* ฝ่าย */	
		,b.dc_cost_id
		,b.c_sub
		,b.c_acc_name as cost_name			/* คณะ */
		,b.po_expense_id
		,b.c_expense
		,b.dc_bg_budget_type_id
		,b.c_bg_budget
		,b.c_name
		,b.dc_creditor_id
		,b.c_creditor
		,b.i_purchase
		,b.c_purchase
		,b.po_working_hdr_id
		,b.po_code 
		,b.c_code_tor

		,ISNULL((SELECT TOP 1 qq.dc_map_send_ap_id FROM NMU_DATACENTER.dbo.dc_map_send_ap qq WHERE qq.sp_check_period_hdr_id=b.sp_check_period_hdr_id and qq.i_enable=1 and qq.i_type_doc=1 and qq.i_sys=b.system_type and isnull(qq.i_type_doc_dtl,0)=1 and qq.dc_cost_acc_id=b.dc_cost_acc_id),0) as dc_map_send_ap_id
		,ISNULL((SELECT TOP 1 qq.i_send_jv FROM NMU_DATACENTER.dbo.dc_map_send_ap qq WHERE qq.sp_check_period_hdr_id=b.sp_check_period_hdr_id and qq.i_enable=1 and qq.i_type_doc=1 and qq.i_sys=b.system_type and isnull(qq.i_type_doc_dtl,0)=1 and qq.dc_cost_acc_id=b.dc_cost_acc_id),1) as i_send_jv
		,(SELECT TOP 1 qq.c_send_jv FROM NMU_DATACENTER.dbo.dc_map_send_ap qq WHERE qq.sp_check_period_hdr_id=b.sp_check_period_hdr_id and qq.i_enable=1 and qq.i_type_doc=1 and qq.i_sys=b.system_type and isnull(qq.i_type_doc_dtl,0)=1 and qq.dc_cost_acc_id=b.dc_cost_acc_id) as c_send_jv
		,ISNULL((SELECT TOP 1 qq.gl_tran_hdr_id FROM NMU_DATACENTER.dbo.dc_map_send_ap qq WHERE qq.sp_check_period_hdr_id=b.sp_check_period_hdr_id and qq.i_enable=1 and qq.i_type_doc=1 and qq.i_sys=b.system_type and isnull(qq.i_type_doc_dtl,0)=1 and qq.dc_cost_acc_id=b.dc_cost_acc_id),0) as gl_tran_hdr_id_no1
		
  		,(SELECT TOP 1 tt.i_sub_status FROM NMU_EIS..po_working_hdr tt WHERE tt.po_working_hdr_id=b.po_working_hdr_id and tt.i_enable=1 and convert(decimal(18,2),tt.i_sub_status) >= ''0.30'') as i_sub_status_po
 		,b.check_pdf 
		,convert(VARCHAR(10), b.d_audit_date, 120)  as d_audit_date
		,b.c_code_pv
		,b.i_pdf_dtl_outside
		,b.i_sub_status
		,b.dc_user_create
		,b.c_acc_id_dr
		,b.c_acc_id_cr
		,b.i_err_type1_dr
		,b.i_err_type1_cr
		,b.i_err_type2
		,0 as i_err_type3
		--,b.i_err_type3
		,0 as i_err_type4
		,b.i_err_type5_dr
		,b.i_err_type5_cr 
		,b.c_expense_budget_type
		,NULL as d_arrive
		,0 as gl_tran_hdr_id_prm
		,0 as gl_tran_hdr_id_ir
		,NULL as inv_imp_supplies_hdr_id
		,NULL as c_code_inv
		,b.imp_assetall_supplies_hdr_id
		,sum(b.f_unit_cost) as f_money_asset
		,b.i_is_fm
		,NULL as i_send_jv_prm
		,NULL as i_send_jv_ir
		,NULL as i_err_type6_monthly
		,b.i_bg_many		/*1=สัญญาที่มี 1 งวดและมีของ ,2=สัญญาที่มีหลายงวดและมีของ */
		,b.i_type_asset		/*1=งวดที่มีของ (ทุกAP),2=เฉพาะงวดสุดท้าย ที่เพิ่ม GX งานระหว่างดำเนินการของงวดสุดท้าย (บาง AP),3=มีครุภัณฑ์บริจาค แบบส่วนลดที่ไม่ต้องจ่ายเงิน ที่ผ่านใบตรวจรับ(AP)*/
		,b.dc_map_send_ap_id_reverse
		,b.dc_map_send_ap_id_reverse2
		,b.dc_map_send_ap_id_reverse3
		,b.dc_map_send_ap_id_reverse4
		,b.dc_map_send_ap_id_reverse5 
		,isnull(b.i_register,0) as i_register
		,isnull(b.i_is_register,0) as i_is_register  
		,isnull(b.gl_tran_hdr_id_no2,0) as gl_tran_hdr_id_no2
		,isnull(b.gl_tran_hdr_id_no3,0) as gl_tran_hdr_id_no3
		,isnull(b.gl_tran_hdr_id_no4,0) as gl_tran_hdr_id_no4
		,isnull(b.gl_tran_hdr_id_no5,0) as gl_tran_hdr_id_no5

		,case 
			when (b.system_type=1) then ISNULL((SELECT TOP 1 jj.sp_check_period_disable_acc_id FROM NMU_ERP.dbo.sp_check_period_disable_acc jj WHERE jj.sp_check_period_hdr_id = b.sp_check_period_hdr_id  and jj.i_enable=1 AND jj.sp_check_period_disable_acc_id>0),0)
			when (b.system_type=3) then 0
			else 0
		end as sp_check_period_disable_acc_id

		,case 
			when (b.system_type=1) then (SELECT TOP 1 jj.c_comment FROM NMU_ERP.dbo.sp_check_period_disable_acc jj WHERE jj.sp_check_period_hdr_id = b.sp_check_period_hdr_id  and jj.i_enable=1 AND jj.sp_check_period_disable_acc_id>0)
			when (b.system_type=3) then NULL
			else NULL
		end as c_comment_acc

		,case 
			when (b.system_type=1) then ISNULL((SELECT TOP 1 jj.i_status FROM NMU_ERP.dbo.sp_check_period_disable_acc jj WHERE jj.sp_check_period_hdr_id = b.sp_check_period_hdr_id  and jj.i_enable=1 AND jj.sp_check_period_disable_acc_id>0),0)
			when (b.system_type=3) then 0
			else 0
		end as i_status_request_cancel

		,case 
			when (b.system_type=1) then (SELECT TOP 1 convert(VARCHAR(10), jj.d_create, 120)  FROM NMU_ERP.dbo.sp_check_period_disable_acc jj WHERE jj.sp_check_period_hdr_id = b.sp_check_period_hdr_id  and jj.i_enable=1 AND jj.sp_check_period_disable_acc_id>0)
			when (b.system_type=3) then NULL
			else NULL
		end as d_create_request_disable

		,b.gl_tran_hdr_id_reverse_no1
		,b.gl_tran_hdr_id_reverse_no2
		,b.gl_tran_hdr_id_reverse_no3
		,b.dc_expense_budget_type_id
		,case when (b.i_is_fm=1) then ISNULL((SELECT TOP 1 qq.gl_tran_hdr_id FROM NMU_DATACENTER.dbo.dc_map_send_ap qq WHERE qq.sp_check_period_hdr_id=b.sp_check_period_hdr_id and qq.i_enable=1 and qq.i_type_doc=1 and qq.i_sys=b.system_type and isnull(qq.i_type_doc_dtl,0)=0 and qq.dc_cost_acc_id=b.dc_cost_id_fm),0) else 0 end as gl_tran_hdr_id_no1_fm
		,b.c_bg_year_ap 
		,convert(VARCHAR(10), b.d_docss_at_pv, 120)  as d_docss_at_pv
		,b.c_bg_year_pv
		,isnull(b.dc_cost_id_fm,0) as dc_cost_id_fm
FROM  NMU_EIS..vw_ap_type1_hdr_asset_supplies b  
WHERE b.imp_assetall_supplies_hdr_id>0  and ( b.i_type_asset in (1,3) or b.i_bg_many=1 )  -- Add ( ) 29-4-69 Coz 03AP69110001/03 Gen2GX
GROUP BY  b.system_type
		,b.sub_system_type
		,b.f_net_total_price
		,b.c_contract
		,b.sp_check_period_hdr_id
		,b.sp_check_period_hdr_id
		,b.sp_tor_hdr_period_id
		,b.sp_tor_contract_id
		,b.c_code
		,b.c_arrive_code
		,b.c_checking_code
		,b.d_checking_date
		,b.i_period
		,b.i_is_last
		,b.dc_cost_acc_id
		,b.c_acc_name 
		,b.dc_cost_id
		,b.c_sub
		,b.cost_name
		,b.po_expense_id
		,b.c_expense
		,b.dc_bg_budget_type_id
		,b.c_bg_budget
		,b.c_name
		,b.dc_creditor_id
		,b.c_creditor
		,b.i_purchase
		,b.c_purchase
		,b.po_working_hdr_id
		,b.po_code 
		,b.c_code_tor
		,b.check_pdf 
		,b.d_audit_date
		,b.c_code_pv
		,b.i_pdf_dtl_outside
		,b.i_sub_status
		,b.dc_user_create
		,b.c_acc_id_dr
		,b.c_acc_id_cr
		,b.i_err_type1_dr
		,b.i_err_type1_cr
		,b.i_err_type2
		,b.i_err_type3 
		,b.i_err_type5_dr
		,b.i_err_type5_cr 
		,b.c_expense_budget_type 
		,b.imp_assetall_supplies_hdr_id  
		,b.i_is_fm
		,b.i_bg_many
		,b.i_type_asset
		,b.dc_map_send_ap_id_reverse
		,b.dc_map_send_ap_id_reverse2
		,b.dc_map_send_ap_id_reverse3
		,b.dc_map_send_ap_id_reverse4
		,b.dc_map_send_ap_id_reverse5 
		,isnull(b.i_register,0) 
		,isnull(b.i_is_register,0) 
		,isnull(b.gl_tran_hdr_id_no2,0)
		,isnull(b.gl_tran_hdr_id_no3,0)
		,isnull(b.gl_tran_hdr_id_no4,0)
		,isnull(b.gl_tran_hdr_id_no5,0)
		,b.gl_tran_hdr_id_reverse_no1
		,b.gl_tran_hdr_id_reverse_no2
		,b.gl_tran_hdr_id_reverse_no3
		,b.dc_expense_budget_type_id
		,b.dc_cost_id_fm
		,b.d_gen_date_ap
		,b.c_bg_year_ap

		,b.d_docss_at_pv 
		,b.c_bg_year_pv

		,isnull(b.dc_cost_id_fm,0)
UNION ALL

SELECT 2 as i_ap_menu,''AP ตรวจรับ งวดพิเศษ#2 : ล้างค่าใช้จ่ายรายเดือนค้างจ่าย(PRM) เป็นเจ้าหนี้ค่าสินค้า&บริการ''  as c_ap_menu,concat(''2'',c.sp_check_period_hdr_id) as panda_id
	,c.system_type
	,c.sub_system_type
	,c.f_net_total_price
	,c.c_contract
	,c.sp_check_period_hdr_id
	,c.sp_tor_hdr_period_id
	,c.sp_tor_contract_id
	,c.c_checking_code as c_code
	,c.c_arrive_code
	,c.c_checking_code 
	,convert(VARCHAR(10), c.d_checking_date, 120) as d_checking_date
	,convert(VARCHAR(10), c.d_gen_date_ap, 120) as d_gen_date_ap
	,c.i_period
	,c.i_is_last
	,c.dc_cost_acc_id
	,c.cost_name as c_cost_sub_name /* ฝ่าย */
	,c.dc_cost_id
	,c.c_sub
	,c.c_acc_name as cost_name /* คณะ */
	,c.po_expense_id
	,c.c_expense
	,c.dc_bg_budget_type_id
	,c.c_bg_budget
	,c.c_name
	,c.dc_creditor_id
	,c.c_creditor
	,c.i_purchase
	,c.c_purchase
	,c.po_working_hdr_id
	,c.po_code 
	,c.c_code_tor
	,ISNULL((CASE WHEN map_ap.match_count > 1 THEN (SELECT TOP 1 qq.dc_map_send_ap_id FROM NMU_DATACENTER.dbo.dc_map_send_ap qq
    WHERE qq.sp_check_period_hdr_id = c.sp_check_period_hdr_id
      AND qq.i_enable = 1 AND qq.i_type_doc = 1 AND qq.i_sys = c.system_type
      AND qq.i_type_doc_dtl = 2 AND qq.dc_cost_acc_id = c.dc_cost_acc_id) ELSE map_ap.dc_map_send_ap_id END),0) as dc_map_send_ap_id
	,ISNULL((CASE WHEN map_ap.match_count > 1 THEN (SELECT TOP 1 qq.i_send_jv FROM NMU_DATACENTER.dbo.dc_map_send_ap qq
    WHERE qq.sp_check_period_hdr_id = c.sp_check_period_hdr_id
      AND qq.i_enable = 1 AND qq.i_type_doc = 1 AND qq.i_sys = c.system_type
      AND qq.i_type_doc_dtl = 2 AND qq.dc_cost_acc_id = c.dc_cost_acc_id) ELSE map_ap.i_send_jv END),1) as i_send_jv
	,(CASE WHEN map_ap.match_count > 1 THEN (SELECT TOP 1 qq.c_send_jv FROM NMU_DATACENTER.dbo.dc_map_send_ap qq
    WHERE qq.sp_check_period_hdr_id = c.sp_check_period_hdr_id
      AND qq.i_enable = 1 AND qq.i_type_doc = 1 AND qq.i_sys = c.system_type
      AND qq.i_type_doc_dtl = 2 AND qq.dc_cost_acc_id = c.dc_cost_acc_id) ELSE map_ap.c_send_jv END) as c_send_jv
	,ISNULL((CASE WHEN map_ap.match_count > 1 THEN (SELECT TOP 1 qq.gl_tran_hdr_id FROM NMU_DATACENTER.dbo.dc_map_send_ap qq
    WHERE qq.sp_check_period_hdr_id = c.sp_check_period_hdr_id
      AND qq.i_enable = 1 AND qq.i_type_doc = 1 AND qq.i_sys = c.system_type
      AND qq.i_type_doc_dtl = 2 AND qq.dc_cost_acc_id = c.dc_cost_acc_id) ELSE map_ap.gl_tran_hdr_id END),0) as gl_tran_hdr_id_no1

	,(SELECT TOP 1 tt.i_sub_status FROM NMU_EIS..po_working_hdr tt WHERE tt.po_working_hdr_id=c.po_working_hdr_id and tt.i_enable=1 and convert(decimal(18,2),tt.i_sub_status) >= ''0.30'') as i_sub_status_po
 	,c.check_pdf 
	,convert(VARCHAR(10), c.d_audit_date, 120)  as d_audit_date
	,c.c_code_pv
	,c.i_pdf_dtl_outside
	,c.i_sub_status
	,c.dc_user_create
	,c.c_acc_id_dr
	,c.c_acc_id_cr
	,c.i_err_type1_dr
	,c.i_err_type1_cr
	,c.i_err_type2
	,c.i_err_type3
	,0 as i_err_type4
	,c.i_err_type5_dr
	,c.i_err_type5_cr
	,c.c_expense_budget_type 
	,NULL as d_arrive
	
	,ISNULL((SELECT TOP 1 ggg.gl_tran_hdr_id_prm FROM NMU_EIS..vw_ap_prm_dtl ggg where ggg.sp_check_period_hdr_id=c.sp_check_period_hdr_id),0) as gl_tran_hdr_id_prm
	,0 as gl_tran_hdr_id_ir
	,NULL as inv_imp_supplies_hdr_id
	,NULL as c_code_inv
	,NULL as imp_assetall_supplies_hdr_id
	,0 AS f_money_asset
	,c.i_is_fm
	,ISNULL((SELECT TOP 1 ggg.i_send_jv_prm FROM NMU_EIS..vw_ap_prm_dtl ggg where ggg.sp_check_period_hdr_id=c.sp_check_period_hdr_id),1) as i_send_jv_prm
	,NULL as i_send_jv_ir 
	,CASE 
		when (ISNULL(c.f_net_total_price,0)) != ((select sum(jj.f_dr) from NMU_EIS..vw_ap_prm_dtl jj where jj.sp_check_period_hdr_id=c.sp_check_period_hdr_id and  jj.system_type=c.system_type  ) ) THEN 1 
		else 0 
	END  as i_err_type6_monthly 
	,NULL as i_bg_many
	,NULL as i_type_asset
	,c.dc_map_send_ap_id_reverse
	,c.dc_map_send_ap_id_reverse2
	,c.dc_map_send_ap_id_reverse3
	,c.dc_map_send_ap_id_reverse4
	,c.dc_map_send_ap_id_reverse5 
	,NULL as i_register
	,NULL as i_is_register 
	,c.gl_tran_hdr_id_no2 
	,c.gl_tran_hdr_id_no3
	,c.gl_tran_hdr_id_no4
	,c.gl_tran_hdr_id_no5
	,case 
		when (c.system_type=1) then ISNULL((CASE WHEN cancel_acc.match_count > 1 THEN (SELECT TOP 1 jj.sp_check_period_disable_acc_id FROM NMU_ERP.dbo.sp_check_period_disable_acc jj
    WHERE c.system_type = 1 AND jj.sp_check_period_hdr_id = c.sp_check_period_hdr_id
      AND jj.i_enable = 1 AND jj.sp_check_period_disable_acc_id > 0) ELSE cancel_acc.sp_check_period_disable_acc_id END),0)
		when (c.system_type=3) then 0
		else 0
	end as sp_check_period_disable_acc_id

	,case 
		when (c.system_type=1) then (CASE WHEN cancel_acc.match_count > 1 THEN (SELECT TOP 1 jj.c_comment FROM NMU_ERP.dbo.sp_check_period_disable_acc jj
    WHERE c.system_type = 1 AND jj.sp_check_period_hdr_id = c.sp_check_period_hdr_id
      AND jj.i_enable = 1 AND jj.sp_check_period_disable_acc_id > 0) ELSE cancel_acc.c_comment END)
		when (c.system_type=3) then NULL
		else NULL
	end as c_comment_acc

	,case 
		when (c.system_type=1) then ISNULL((CASE WHEN cancel_acc.match_count > 1 THEN (SELECT TOP 1 jj.i_status FROM NMU_ERP.dbo.sp_check_period_disable_acc jj
    WHERE c.system_type = 1 AND jj.sp_check_period_hdr_id = c.sp_check_period_hdr_id
      AND jj.i_enable = 1 AND jj.sp_check_period_disable_acc_id > 0) ELSE cancel_acc.i_status END),0)
		when (c.system_type=3) then 0
		else 0
	end as i_status_request_cancel

	,case 
		when (c.system_type=1) then convert(VARCHAR(10), (CASE WHEN cancel_acc.match_count > 1 THEN (SELECT TOP 1 jj.d_create FROM NMU_ERP.dbo.sp_check_period_disable_acc jj
    WHERE c.system_type = 1 AND jj.sp_check_period_hdr_id = c.sp_check_period_hdr_id
      AND jj.i_enable = 1 AND jj.sp_check_period_disable_acc_id > 0) ELSE cancel_acc.d_create END), 120)
		when (c.system_type=3) then NULL
		else NULL
	end as d_create_request_disable
	

	,c.gl_tran_hdr_id_reverse_no1
	,c.gl_tran_hdr_id_reverse_no2
	,c.gl_tran_hdr_id_reverse_no3
	,c.dc_expense_budget_type_id 
	,case when (c.i_is_fm=1) then ISNULL((SELECT TOP 1 qq.gl_tran_hdr_id FROM NMU_DATACENTER.dbo.dc_map_send_ap qq WHERE qq.sp_check_period_hdr_id=c.sp_check_period_hdr_id and qq.i_enable=1 and qq.i_type_doc=1 and qq.i_sys=c.system_type and isnull(qq.i_type_doc_dtl,0)=0 and qq.dc_cost_acc_id=c.dc_cost_id_fm),0) else 0 end as gl_tran_hdr_id_no1_fm
	,c.c_bg_year_ap

	,c.d_docss_at_pv 
	,c.c_bg_year_pv
	,isnull(c.dc_cost_id_fm,0)
FROM NMU_EIS..vw_ap_prm_hdr c

OUTER APPLY (
    SELECT TOP (1) candidate.*, COUNT_BIG(*) OVER () AS match_count
    FROM (
        SELECT TOP (2) qq.dc_map_send_ap_id, qq.i_send_jv, qq.c_send_jv, qq.gl_tran_hdr_id
        FROM NMU_DATACENTER.dbo.dc_map_send_ap qq
    WHERE qq.sp_check_period_hdr_id = c.sp_check_period_hdr_id
      AND qq.i_enable = 1 AND qq.i_type_doc = 1 AND qq.i_sys = c.system_type
      AND qq.i_type_doc_dtl = 2 AND qq.dc_cost_acc_id = c.dc_cost_acc_id
    ) candidate
) map_ap
OUTER APPLY (
    SELECT TOP (1) candidate.*, COUNT_BIG(*) OVER () AS match_count
    FROM (
        SELECT TOP (2) jj.sp_check_period_disable_acc_id, jj.c_comment, jj.i_status, jj.d_create
        FROM NMU_ERP.dbo.sp_check_period_disable_acc jj
    WHERE c.system_type = 1 AND jj.sp_check_period_hdr_id = c.sp_check_period_hdr_id
      AND jj.i_enable = 1 AND jj.sp_check_period_disable_acc_id > 0
    ) candidate
) cancel_acc
WHERE NOT EXISTS (SELECT 1 FROM (VALUES (''AP'') , (''CH'')  ) AS patterns(p) WHERE left(c.c_checking_code,2) = p )
	and c.i_is_monthly=1
	and ISNULL((SELECT TOP 1 ggg.gl_tran_hdr_id_prm FROM NMU_EIS..vw_ap_prm_dtl ggg where ggg.sp_check_period_hdr_id=c.sp_check_period_hdr_id),0) >0
UNION ALL 
 
SELECT 3 as i_ap_menu,''AP ตรวจรับ งวดพิเศษ#3 : โอนยอดรับสินค้า/ใบสำคัญ(IR) เป็นเจ้าหนี้ค่าสินค้า&บริการ'' as c_ap_menu,concat(''3'',d.sp_check_period_hdr_id) as panda_id
		,d.system_type
		,d.sub_system_type
		,d.f_net_total_price
		,d.c_contract
		,d.sp_check_period_hdr_id
		,d.sp_tor_hdr_period_id
		,d.sp_tor_contract_id
		,d.c_checking_code as c_code
		,d.c_arrive_code
		,d.c_checking_code 
		,convert(VARCHAR(10), d.d_checking_date, 120) as d_checking_date
		,convert(VARCHAR(10), d.d_gen_date_ap, 120) as d_gen_date_ap
		,d.i_period
		,d.i_is_last
		,d.dc_cost_acc_id
		,d.cost_name as c_cost_sub_name			/* ฝ่าย */	
		,d.dc_cost_id
		,d.c_sub
		,d.c_acc_name as cost_name				/* คณะ */
		,d.po_expense_id
		,d.c_expense
		,d.dc_bg_budget_type_id
		,d.c_bg_budget
		,d.c_name
		,d.dc_creditor_id
		,d.c_creditor
		,d.i_purchase
		,d.c_purchase
		,d.po_working_hdr_id
		,d.po_code 
		,d.c_code_tor
		,ISNULL((CASE WHEN map_ap.match_count > 1 THEN (SELECT TOP 1 qq.dc_map_send_ap_id FROM NMU_DATACENTER.dbo.dc_map_send_ap qq
    WHERE qq.sp_check_period_hdr_id = d.sp_check_period_hdr_id
      AND qq.i_enable = 1 AND qq.i_type_doc = 1 AND qq.i_sys = d.system_type
      AND qq.i_type_doc_dtl = 3 AND qq.dc_cost_acc_id = d.dc_cost_acc_id) ELSE map_ap.dc_map_send_ap_id END),0) as dc_map_send_ap_id
		,ISNULL((CASE WHEN map_ap.match_count > 1 THEN (SELECT TOP 1 qq.i_send_jv FROM NMU_DATACENTER.dbo.dc_map_send_ap qq
    WHERE qq.sp_check_period_hdr_id = d.sp_check_period_hdr_id
      AND qq.i_enable = 1 AND qq.i_type_doc = 1 AND qq.i_sys = d.system_type
      AND qq.i_type_doc_dtl = 3 AND qq.dc_cost_acc_id = d.dc_cost_acc_id) ELSE map_ap.i_send_jv END),1) as i_send_jv
		,(CASE WHEN map_ap.match_count > 1 THEN (SELECT TOP 1 qq.c_send_jv FROM NMU_DATACENTER.dbo.dc_map_send_ap qq
    WHERE qq.sp_check_period_hdr_id = d.sp_check_period_hdr_id
      AND qq.i_enable = 1 AND qq.i_type_doc = 1 AND qq.i_sys = d.system_type
      AND qq.i_type_doc_dtl = 3 AND qq.dc_cost_acc_id = d.dc_cost_acc_id) ELSE map_ap.c_send_jv END) as c_send_jv
		,ISNULL((CASE WHEN map_ap.match_count > 1 THEN (SELECT TOP 1 qq.gl_tran_hdr_id FROM NMU_DATACENTER.dbo.dc_map_send_ap qq
    WHERE qq.sp_check_period_hdr_id = d.sp_check_period_hdr_id
      AND qq.i_enable = 1 AND qq.i_type_doc = 1 AND qq.i_sys = d.system_type
      AND qq.i_type_doc_dtl = 3 AND qq.dc_cost_acc_id = d.dc_cost_acc_id) ELSE map_ap.gl_tran_hdr_id END),0) as gl_tran_hdr_id_no1
		
 		,(SELECT TOP 1 tt.i_sub_status FROM NMU_EIS..po_working_hdr tt WHERE tt.po_working_hdr_id=d.po_working_hdr_id and tt.i_enable=1 and convert(decimal(18,2),tt.i_sub_status) >= ''0.30'') as i_sub_status_po
 		,d.check_pdf 
		,convert(VARCHAR(10), d.d_audit_date, 120)  as d_audit_date
		,d.c_code_pv
		,d.i_pdf_dtl_outside
		,d.i_sub_status
		,d.dc_user_create
		,d.c_acc_id_dr
		,d.c_acc_id_cr
		,d.i_err_type1_dr
		,d.i_err_type1_cr
		,d.i_err_type2
		,d.i_err_type3
		,0 as i_err_type4
		,d.i_err_type5_dr
		,d.i_err_type5_cr
		,d.c_expense_budget_type
		,convert(VARCHAR(10), d.d_arrive_date, 120) as d_arrive

		,0 as gl_tran_hdr_id_prm
		,ISNULL((SELECT TOP 1 qq.gl_tran_hdr_id FROM NMU_DATACENTER.dbo.dc_map_send_ap qq WHERE qq.sp_check_period_hdr_id=d.sp_check_period_hdr_id and qq.i_enable=1 and qq.i_type_doc=3 and qq.i_sys=d.system_type),0) as gl_tran_hdr_id_ir
		,NULL as inv_imp_supplies_hdr_id
		,NULL as c_code_inv
		,NULL as imp_assetall_supplies_hdr_id
		,0 AS f_money_asset
		,d.i_is_fm

		,NULL as i_send_jv_prm 
		,d.i_send_jv_ir
 		,NULL as i_err_type6_monthly
		,NULL as i_bg_many
		,NULL as i_type_asset
		,d.dc_map_send_ap_id_reverse
		,d.dc_map_send_ap_id_reverse2
		,d.dc_map_send_ap_id_reverse3
		,d.dc_map_send_ap_id_reverse4
		,d.dc_map_send_ap_id_reverse5 
		,NULL as i_register
		,NULL as i_is_register 
		,d.gl_tran_hdr_id_no2 
		,d.gl_tran_hdr_id_no3 
		,d.gl_tran_hdr_id_no4
		,d.gl_tran_hdr_id_no5 
		,case 
			when (d.system_type=1) then ISNULL((CASE WHEN cancel_acc.match_count > 1 THEN (SELECT TOP 1 jj.sp_check_period_disable_acc_id FROM NMU_ERP.dbo.sp_check_period_disable_acc jj
    WHERE d.system_type = 1 AND jj.sp_check_period_hdr_id = d.sp_check_period_hdr_id
      AND jj.i_enable = 1 AND jj.sp_check_period_disable_acc_id > 0) ELSE cancel_acc.sp_check_period_disable_acc_id END),0)
			when (d.system_type=3) then 0
			else 0
		end as sp_check_period_disable_acc_id

		,case 
			when (d.system_type=1) then (CASE WHEN cancel_acc.match_count > 1 THEN (SELECT TOP 1 jj.c_comment FROM NMU_ERP.dbo.sp_check_period_disable_acc jj
    WHERE d.system_type = 1 AND jj.sp_check_period_hdr_id = d.sp_check_period_hdr_id
      AND jj.i_enable = 1 AND jj.sp_check_period_disable_acc_id > 0) ELSE cancel_acc.c_comment END)
			when (d.system_type=3) then NULL
			else NULL
		end as c_comment_acc

		,case 
			when (d.system_type=1) then ISNULL((CASE WHEN cancel_acc.match_count > 1 THEN (SELECT TOP 1 jj.i_status FROM NMU_ERP.dbo.sp_check_period_disable_acc jj
    WHERE d.system_type = 1 AND jj.sp_check_period_hdr_id = d.sp_check_period_hdr_id
      AND jj.i_enable = 1 AND jj.sp_check_period_disable_acc_id > 0) ELSE cancel_acc.i_status END),0)
			when (d.system_type=3) then 0
			else 0
		end as i_status_request_cancel

		,case 
			when (d.system_type=1) then convert(VARCHAR(10), (CASE WHEN cancel_acc.match_count > 1 THEN (SELECT TOP 1 jj.d_create FROM NMU_ERP.dbo.sp_check_period_disable_acc jj
    WHERE d.system_type = 1 AND jj.sp_check_period_hdr_id = d.sp_check_period_hdr_id
      AND jj.i_enable = 1 AND jj.sp_check_period_disable_acc_id > 0) ELSE cancel_acc.d_create END), 120)
			when (d.system_type=3) then NULL
			else NULL
		end as d_create_request_disable
		

		,d.gl_tran_hdr_id_reverse_no1
		,d.gl_tran_hdr_id_reverse_no2
		,d.gl_tran_hdr_id_reverse_no3
		,d.dc_expense_budget_type_id
		,case when (d.i_is_fm=1) then ISNULL((SELECT TOP 1 qq.gl_tran_hdr_id FROM NMU_DATACENTER.dbo.dc_map_send_ap qq WHERE qq.sp_check_period_hdr_id=d.sp_check_period_hdr_id and qq.i_enable=1 and qq.i_type_doc=1 and qq.i_sys=d.system_type and isnull(qq.i_type_doc_dtl,0)=0 and qq.dc_cost_acc_id=d.dc_cost_id_fm),0) else 0 end as gl_tran_hdr_id_no1_fm
		,d.c_bg_year_ap

		,d.d_docss_at_pv 
		,d.c_bg_year_pv

		,isnull(d.dc_cost_id_fm,0)
FROM NMU_EIS..vw_ir_hdr d

OUTER APPLY (
    SELECT TOP (1) candidate.*, COUNT_BIG(*) OVER () AS match_count
    FROM (
        SELECT TOP (2) qq.dc_map_send_ap_id, qq.i_send_jv, qq.c_send_jv, qq.gl_tran_hdr_id
        FROM NMU_DATACENTER.dbo.dc_map_send_ap qq
    WHERE qq.sp_check_period_hdr_id = d.sp_check_period_hdr_id
      AND qq.i_enable = 1 AND qq.i_type_doc = 1 AND qq.i_sys = d.system_type
      AND qq.i_type_doc_dtl = 3 AND qq.dc_cost_acc_id = d.dc_cost_acc_id
    ) candidate
) map_ap
OUTER APPLY (
    SELECT TOP (1) candidate.*, COUNT_BIG(*) OVER () AS match_count
    FROM (
        SELECT TOP (2) jj.sp_check_period_disable_acc_id, jj.c_comment, jj.i_status, jj.d_create
        FROM NMU_ERP.dbo.sp_check_period_disable_acc jj
    WHERE d.system_type = 1 AND jj.sp_check_period_hdr_id = d.sp_check_period_hdr_id
      AND jj.i_enable = 1 AND jj.sp_check_period_disable_acc_id > 0
    ) candidate
) cancel_acc
WHERE  NOT EXISTS (SELECT 1 FROM (VALUES (''AP'') , (''CH'')  ) AS patterns(p) WHERE left(d.c_checking_code,2) = p )
 		and 
		(
			--AP ที่เคยลง gx reverse รับสินค้าเอง ปีงบ 68 เท่านั้น
				d.sp_check_period_hdr_id in (SELECT TOP 1 w.sp_check_period_hdr_id FROM NMU_DATACENTER..dc_map_send_ap w WHERE w.sp_check_period_hdr_id=d.sp_check_period_hdr_id and w.i_type_doc=1  and w.i_type_doc_dtl=3 and w.i_enable=1  and w.i_send_jv in (4,5,6,9) and w.i_sys=d.system_type and isnull(w.gl_tran_hdr_id,0)>0 )
			or	
			--IR ที่เคยลงบัญชีแล้วที่ Menu ส่งของ ปีงบ 69++
				d.sp_check_period_hdr_id in (SELECT TOP 1 w.sp_check_period_hdr_id FROM NMU_DATACENTER..dc_map_send_ap w WHERE w.sp_check_period_hdr_id=d.sp_check_period_hdr_id and w.i_type_doc=3 and w.i_enable=1  and w.i_send_jv in (3,4,5,6) and w.i_sys=d.system_type )
		
		)
UNION ALL  

SELECT 4 as i_ap_menu,''AP ตรวจรับ งวดพิเศษ#4 : หลังวัสดุเข้าคลังแล้ว  (หลังทำ INVI แล้ว)'' as c_ap_menu,concat(''4'',e.sp_check_period_hdr_id) as panda_id
		,e.system_type
		,e.sub_system_type
		,e.f_net_total_price
		,e.c_contract
		,e.sp_check_period_hdr_id
		,e.sp_tor_hdr_period_id
		,e.sp_tor_contract_id
		,e.c_code
		,e.c_arrive_code
		,e.c_checking_code 
		,convert(VARCHAR(10), e.d_checking_date, 120) as d_checking_date
		,convert(VARCHAR(10), e.d_gen_date_ap, 120) as d_gen_date_ap
		,e.i_period
		,e.i_is_last
		,e.dc_cost_acc_id
		,e.cost_name as c_cost_sub_name		 /* ฝ่าย */
		,e.dc_cost_id
		,e.c_sub
		,e.c_acc_name  as  cost_name		/* คณะ */
		,e.po_expense_id
		,e.c_expense
		,e.dc_bg_budget_type_id
		,e.c_bg_budget
		,e.c_name
		,e.dc_creditor_id
		,e.c_creditor
		,e.i_purchase
		,e.c_purchase
		,e.po_working_hdr_id
		,e.po_code 
		,e.c_code_tor
		,ISNULL((CASE WHEN map_ap.match_count > 1 THEN (SELECT TOP 1 qq.dc_map_send_ap_id FROM NMU_DATACENTER.dbo.dc_map_send_ap qq
    WHERE qq.sp_check_period_hdr_id = e.sp_check_period_hdr_id
      AND qq.i_enable = 1 AND qq.i_type_doc = 1 AND qq.i_sys = e.system_type
      AND qq.i_type_doc_dtl = 4 AND qq.dc_cost_acc_id = e.dc_cost_acc_id) ELSE map_ap.dc_map_send_ap_id END),0) as dc_map_send_ap_id
		,ISNULL((CASE WHEN map_ap.match_count > 1 THEN (SELECT TOP 1 qq.i_send_jv FROM NMU_DATACENTER.dbo.dc_map_send_ap qq
    WHERE qq.sp_check_period_hdr_id = e.sp_check_period_hdr_id
      AND qq.i_enable = 1 AND qq.i_type_doc = 1 AND qq.i_sys = e.system_type
      AND qq.i_type_doc_dtl = 4 AND qq.dc_cost_acc_id = e.dc_cost_acc_id) ELSE map_ap.i_send_jv END),1) as i_send_jv
		,(CASE WHEN map_ap.match_count > 1 THEN (SELECT TOP 1 qq.c_send_jv FROM NMU_DATACENTER.dbo.dc_map_send_ap qq
    WHERE qq.sp_check_period_hdr_id = e.sp_check_period_hdr_id
      AND qq.i_enable = 1 AND qq.i_type_doc = 1 AND qq.i_sys = e.system_type
      AND qq.i_type_doc_dtl = 4 AND qq.dc_cost_acc_id = e.dc_cost_acc_id) ELSE map_ap.c_send_jv END) as c_send_jv
		,ISNULL((CASE WHEN map_ap.match_count > 1 THEN (SELECT TOP 1 qq.gl_tran_hdr_id FROM NMU_DATACENTER.dbo.dc_map_send_ap qq
    WHERE qq.sp_check_period_hdr_id = e.sp_check_period_hdr_id
      AND qq.i_enable = 1 AND qq.i_type_doc = 1 AND qq.i_sys = e.system_type
      AND qq.i_type_doc_dtl = 4 AND qq.dc_cost_acc_id = e.dc_cost_acc_id) ELSE map_ap.gl_tran_hdr_id END),0) as gl_tran_hdr_id_no1
		
 		,(SELECT TOP 1 tt.i_sub_status FROM NMU_EIS..po_working_hdr tt WHERE tt.po_working_hdr_id=e.po_working_hdr_id and tt.i_enable=1 and convert(decimal(18,2),tt.i_sub_status) >= ''0.30'') as i_sub_status_po
 		,e.check_pdf 
		,convert(VARCHAR(10), e.d_audit_date, 120)  as d_audit_date
		,e.c_code_pv
		,e.i_pdf_dtl_outside
		,e.i_sub_status
		,e.dc_user_create
		,e.c_acc_id_dr
		,e.c_acc_id_cr
		,e.i_err_type1_dr
		,e.i_err_type1_cr
		,e.i_err_type2
		,e.i_err_type3
		,0 as i_err_type4
		,e.i_err_type5_dr
		,e.i_err_type5_cr
		,e.c_expense_budget_type
		,NULL as d_arrive
		,0 as gl_tran_hdr_id_prm
		,0 as gl_tran_hdr_id_ir
		,e.inv_imp_supplies_hdr_id
		,e.c_code_inv
		,NULL as imp_assetall_supplies_hdr_id
		,0 AS f_money_asset
		,e.i_is_fm
		,NULL as i_send_jv_prm
		,NULL as i_send_jv_ir
		,NULL as i_err_type6_monthly
		,NULL as i_bg_many
		,NULL as i_type_asset
		,e.dc_map_send_ap_id_reverse
		,e.dc_map_send_ap_id_reverse2
		,e.dc_map_send_ap_id_reverse3
		,e.dc_map_send_ap_id_reverse4
		,e.dc_map_send_ap_id_reverse5 
		,NULL as i_register
		,NULL as i_is_register 
		,e.gl_tran_hdr_id_no2 
		,e.gl_tran_hdr_id_no3
		,e.gl_tran_hdr_id_no4
		,e.gl_tran_hdr_id_no5

		,case 
			when (e.system_type=1) then ISNULL((CASE WHEN cancel_acc.match_count > 1 THEN (SELECT TOP 1 jj.sp_check_period_disable_acc_id FROM NMU_ERP.dbo.sp_check_period_disable_acc jj
    WHERE e.system_type = 1 AND jj.sp_check_period_hdr_id = e.sp_check_period_hdr_id
      AND jj.i_enable = 1 AND jj.sp_check_period_disable_acc_id > 0) ELSE cancel_acc.sp_check_period_disable_acc_id END),0)
			when (e.system_type=3) then 0
			else 0
		end as sp_check_period_disable_acc_id

		,case 
			when (e.system_type=1) then (CASE WHEN cancel_acc.match_count > 1 THEN (SELECT TOP 1 jj.c_comment FROM NMU_ERP.dbo.sp_check_period_disable_acc jj
    WHERE e.system_type = 1 AND jj.sp_check_period_hdr_id = e.sp_check_period_hdr_id
      AND jj.i_enable = 1 AND jj.sp_check_period_disable_acc_id > 0) ELSE cancel_acc.c_comment END)
			when (e.system_type=3) then NULL
			else NULL
		end as c_comment_acc

		,case 
			when (e.system_type=1) then ISNULL((CASE WHEN cancel_acc.match_count > 1 THEN (SELECT TOP 1 jj.i_status FROM NMU_ERP.dbo.sp_check_period_disable_acc jj
    WHERE e.system_type = 1 AND jj.sp_check_period_hdr_id = e.sp_check_period_hdr_id
      AND jj.i_enable = 1 AND jj.sp_check_period_disable_acc_id > 0) ELSE cancel_acc.i_status END),0)
			when (e.system_type=3) then 0
			else 0
		end as i_status_request_cancel

		,case 
			when (e.system_type=1) then convert(VARCHAR(10), (CASE WHEN cancel_acc.match_count > 1 THEN (SELECT TOP 1 jj.d_create FROM NMU_ERP.dbo.sp_check_period_disable_acc jj
    WHERE e.system_type = 1 AND jj.sp_check_period_hdr_id = e.sp_check_period_hdr_id
      AND jj.i_enable = 1 AND jj.sp_check_period_disable_acc_id > 0) ELSE cancel_acc.d_create END), 120)
			when (e.system_type=3) then NULL
			else NULL
		end  as d_create_request_disable

		,e.gl_tran_hdr_id_reverse_no1
		,e.gl_tran_hdr_id_reverse_no2
		,e.gl_tran_hdr_id_reverse_no3
		,e.dc_expense_budget_type_id
		,case when (e.i_is_fm=1) then ISNULL((SELECT TOP 1 qq.gl_tran_hdr_id FROM NMU_DATACENTER.dbo.dc_map_send_ap qq WHERE qq.sp_check_period_hdr_id=e.sp_check_period_hdr_id and qq.i_enable=1 and qq.i_type_doc=1 and qq.i_sys=e.system_type and isnull(qq.i_type_doc_dtl,0)=0 and qq.dc_cost_acc_id=e.dc_cost_id_fm),0) else 0 end as gl_tran_hdr_id_no1_fm
		,e.c_bg_year_ap

		,e.d_docss_at_pv 
		,e.c_bg_year_pv

		,isnull(e.dc_cost_id_fm,0)
FROM NMU_EIS..vw_ap_type4_hdr e

OUTER APPLY (
    SELECT TOP (1) candidate.*, COUNT_BIG(*) OVER () AS match_count
    FROM (
        SELECT TOP (2) qq.dc_map_send_ap_id, qq.i_send_jv, qq.c_send_jv, qq.gl_tran_hdr_id
        FROM NMU_DATACENTER.dbo.dc_map_send_ap qq
    WHERE qq.sp_check_period_hdr_id = e.sp_check_period_hdr_id
      AND qq.i_enable = 1 AND qq.i_type_doc = 1 AND qq.i_sys = e.system_type
      AND qq.i_type_doc_dtl = 4 AND qq.dc_cost_acc_id = e.dc_cost_acc_id
    ) candidate
) map_ap
OUTER APPLY (
    SELECT TOP (1) candidate.*, COUNT_BIG(*) OVER () AS match_count
    FROM (
        SELECT TOP (2) jj.sp_check_period_disable_acc_id, jj.c_comment, jj.i_status, jj.d_create
        FROM NMU_ERP.dbo.sp_check_period_disable_acc jj
    WHERE e.system_type = 1 AND jj.sp_check_period_hdr_id = e.sp_check_period_hdr_id
      AND jj.i_enable = 1 AND jj.sp_check_period_disable_acc_id > 0
    ) candidate
) cancel_acc
WHERE  NOT EXISTS (SELECT 1 FROM (VALUES (''AP'') , (''CH'')  ) AS patterns(p) WHERE left(e.c_code,2) = p )

UNION ALL
SELECT 9 as i_ap_menu,''ใบตรวจรับ ฝ่ายเวชภัณฑ์การแพทย์ (APMSD)/ฝ่ายเภสัชกรรม (APF) : [นำเข้า Excel]'' as c_ap_menu,concat(''9'',f.sp_tor_period_bill_receive_id) as panda_id
		,f.system_type
		,f.sub_system_type
		,f.f_net_total_price
		,f.c_contract
		,f.sp_check_period_hdr_id
		,f.sp_tor_hdr_period_id
		,f.sp_tor_contract_id
		,f.c_code
		,f.c_arrive_code
		,f.c_checking_code 
		,convert(VARCHAR(10), f.d_checking_date, 120) as d_checking_date
		,convert(VARCHAR(10), f.d_gen_date_ap, 120) as d_gen_date_ap
		,f.i_period
		,f.i_is_last
		,f.dc_cost_acc_id
		,f.cost_name as c_cost_sub_name		 /* ฝ่าย */
		,f.dc_cost_id
		,f.c_sub
		,f.c_acc_name  as  cost_name		/* คณะ */
		,f.po_expense_id
		,f.c_expense
		,f.dc_bg_budget_type_id
		,f.c_bg_budget
		,f.c_name
		,f.dc_creditor_id
		,f.c_creditor
		,f.i_purchase
		,f.c_purchase
		,f.po_working_hdr_id
		,f.po_code 
		,f.c_code_tor

		,ISNULL((CASE WHEN map_ap.match_count > 1 THEN (SELECT TOP 1 qq.dc_map_send_ap_id FROM NMU_DATACENTER.dbo.dc_map_send_ap qq
    WHERE qq.sp_check_period_hdr_id = f.sp_check_period_hdr_id
      AND qq.i_enable = 1 AND qq.i_type_doc = 1 AND qq.i_sys = f.system_type
      AND qq.i_type_doc_dtl = 4 AND qq.dc_cost_acc_id = f.dc_cost_acc_id) ELSE map_ap.dc_map_send_ap_id END),0) as dc_map_send_ap_id
		,ISNULL((CASE WHEN map_ap.match_count > 1 THEN (SELECT TOP 1 qq.i_send_jv FROM NMU_DATACENTER.dbo.dc_map_send_ap qq
    WHERE qq.sp_check_period_hdr_id = f.sp_check_period_hdr_id
      AND qq.i_enable = 1 AND qq.i_type_doc = 1 AND qq.i_sys = f.system_type
      AND qq.i_type_doc_dtl = 4 AND qq.dc_cost_acc_id = f.dc_cost_acc_id) ELSE map_ap.i_send_jv END),1) as i_send_jv
		,(CASE WHEN map_ap.match_count > 1 THEN (SELECT TOP 1 qq.c_send_jv FROM NMU_DATACENTER.dbo.dc_map_send_ap qq
    WHERE qq.sp_check_period_hdr_id = f.sp_check_period_hdr_id
      AND qq.i_enable = 1 AND qq.i_type_doc = 1 AND qq.i_sys = f.system_type
      AND qq.i_type_doc_dtl = 4 AND qq.dc_cost_acc_id = f.dc_cost_acc_id) ELSE map_ap.c_send_jv END) as c_send_jv
		,ISNULL((CASE WHEN map_ap.match_count > 1 THEN (SELECT TOP 1 qq.gl_tran_hdr_id FROM NMU_DATACENTER.dbo.dc_map_send_ap qq
    WHERE qq.sp_check_period_hdr_id = f.sp_check_period_hdr_id
      AND qq.i_enable = 1 AND qq.i_type_doc = 1 AND qq.i_sys = f.system_type
      AND qq.i_type_doc_dtl = 4 AND qq.dc_cost_acc_id = f.dc_cost_acc_id) ELSE map_ap.gl_tran_hdr_id END),0) as gl_tran_hdr_id_no1
		
 		,(SELECT TOP 1 tt.i_sub_status FROM NMU_EIS..po_working_hdr tt WHERE tt.po_working_hdr_id=f.po_working_hdr_id and tt.i_enable=1 and convert(decimal(18,2),tt.i_sub_status) >= ''0.30'') as i_sub_status_po
 		,f.check_pdf 
		,convert(VARCHAR(10), f.d_audit_date, 120)  as d_audit_date
		,f.c_code_pv
		,f.i_pdf_dtl_outside
		,f.i_sub_status
		,f.dc_user_create
		,f.c_acc_id_dr
		,f.c_acc_id_cr
		,f.i_err_type1_dr
		,f.i_err_type1_cr
		,f.i_err_type2
		,f.i_err_type3
		,0 as i_err_type4
		,f.i_err_type5_dr
		,f.i_err_type5_cr
		,f.c_expense_budget_type
		,NULL as d_arrive
		,0 as gl_tran_hdr_id_prm
		,0 as gl_tran_hdr_id_ir
		,0 as inv_imp_supplies_hdr_id
		,NULL as c_code_inv
		,NULL as imp_assetall_supplies_hdr_id
		,0 AS f_money_asset
		,f.i_is_fm
		,NULL as i_send_jv_prm
		,NULL as i_send_jv_ir
		,NULL as i_err_type6_monthly
		,NULL as i_bg_many
		,NULL as i_type_asset
		,f.dc_map_send_ap_id_reverse
		,f.dc_map_send_ap_id_reverse2
		,f.dc_map_send_ap_id_reverse3
		,f.dc_map_send_ap_id_reverse4
		,f.dc_map_send_ap_id_reverse5 
		,NULL as i_register
		,NULL as i_is_register 
		,f.gl_tran_hdr_id_no2 
		,f.gl_tran_hdr_id_no3
		,f.gl_tran_hdr_id_no4
		,f.gl_tran_hdr_id_no5

		,case 
			when (f.system_type=1) then ISNULL((CASE WHEN cancel_acc.match_count > 1 THEN (SELECT TOP 1 jj.sp_check_period_disable_acc_id FROM NMU_ERP.dbo.sp_check_period_disable_acc jj
    WHERE f.system_type = 1 AND jj.sp_check_period_hdr_id = f.sp_check_period_hdr_id
      AND jj.i_enable = 1 AND jj.sp_check_period_disable_acc_id > 0) ELSE cancel_acc.sp_check_period_disable_acc_id END),0)
			when (f.system_type=3) then 0
			else 0
		end as sp_check_period_disable_acc_id

		,case 
			when (f.system_type=1) then (CASE WHEN cancel_acc.match_count > 1 THEN (SELECT TOP 1 jj.c_comment FROM NMU_ERP.dbo.sp_check_period_disable_acc jj
    WHERE f.system_type = 1 AND jj.sp_check_period_hdr_id = f.sp_check_period_hdr_id
      AND jj.i_enable = 1 AND jj.sp_check_period_disable_acc_id > 0) ELSE cancel_acc.c_comment END)
			when (f.system_type=3) then NULL
			else NULL
		end as c_comment_acc

		,case 
			when (f.system_type=1) then ISNULL((CASE WHEN cancel_acc.match_count > 1 THEN (SELECT TOP 1 jj.i_status FROM NMU_ERP.dbo.sp_check_period_disable_acc jj
    WHERE f.system_type = 1 AND jj.sp_check_period_hdr_id = f.sp_check_period_hdr_id
      AND jj.i_enable = 1 AND jj.sp_check_period_disable_acc_id > 0) ELSE cancel_acc.i_status END),0)
			when (f.system_type=3) then 0
			else 0
		end as i_status_request_cancel

		,case 
			when (f.system_type=1) then convert(VARCHAR(10), (CASE WHEN cancel_acc.match_count > 1 THEN (SELECT TOP 1 jj.d_create FROM NMU_ERP.dbo.sp_check_period_disable_acc jj
    WHERE f.system_type = 1 AND jj.sp_check_period_hdr_id = f.sp_check_period_hdr_id
      AND jj.i_enable = 1 AND jj.sp_check_period_disable_acc_id > 0) ELSE cancel_acc.d_create END), 120)
			when (f.system_type=3) then NULL
			else NULL
		end  as d_create_request_disable

		,f.gl_tran_hdr_id_reverse_no1
		,f.gl_tran_hdr_id_reverse_no2
		,f.gl_tran_hdr_id_reverse_no3
		,f.dc_expense_budget_type_id
		,case when (f.i_is_fm=1) then ISNULL((SELECT TOP 1 qq.gl_tran_hdr_id FROM NMU_DATACENTER.dbo.dc_map_send_ap qq WHERE qq.sp_check_period_hdr_id=f.sp_check_period_hdr_id and qq.i_enable=1 and qq.i_type_doc=1 and qq.i_sys=f.system_type and isnull(qq.i_type_doc_dtl,0)=0 and qq.dc_cost_acc_id=f.dc_cost_id_fm),0) else 0 end as gl_tran_hdr_id_no1_fm
		,f.c_bg_year_ap

		,f.d_docss_at_pv 
		,f.c_bg_year_pv

		,isnull(f.dc_cost_id_fm,0)



FROM NMU_EIS..vw_ap_medsup_hdr f

OUTER APPLY (
    SELECT TOP (1) candidate.*, COUNT_BIG(*) OVER () AS match_count
    FROM (
        SELECT TOP (2) qq.dc_map_send_ap_id, qq.i_send_jv, qq.c_send_jv, qq.gl_tran_hdr_id
        FROM NMU_DATACENTER.dbo.dc_map_send_ap qq
    WHERE qq.sp_check_period_hdr_id = f.sp_check_period_hdr_id
      AND qq.i_enable = 1 AND qq.i_type_doc = 1 AND qq.i_sys = f.system_type
      AND qq.i_type_doc_dtl = 4 AND qq.dc_cost_acc_id = f.dc_cost_acc_id
    ) candidate
) map_ap
OUTER APPLY (
    SELECT TOP (1) candidate.*, COUNT_BIG(*) OVER () AS match_count
    FROM (
        SELECT TOP (2) jj.sp_check_period_disable_acc_id, jj.c_comment, jj.i_status, jj.d_create
        FROM NMU_ERP.dbo.sp_check_period_disable_acc jj
    WHERE f.system_type = 1 AND jj.sp_check_period_hdr_id = f.sp_check_period_hdr_id
      AND jj.i_enable = 1 AND jj.sp_check_period_disable_acc_id > 0
    ) candidate
) cancel_acc
';
    COMMIT TRANSACTION;
END TRY
BEGIN CATCH
    IF @@TRANCOUNT > 0 ROLLBACK TRANSACTION;
    THROW;
END CATCH;
GO
