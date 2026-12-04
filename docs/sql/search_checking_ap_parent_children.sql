/* Search AP mother and children as separate rows for display, not withdrawal eligibility.
   Only mothers with i_parent=1 and their direct children are included.
   Search contract, AP or IR; matching any member returns the entire family.
   Includes cancelled records with checking_enabled. Read only.
   Legacy budget/expense IDs describe the first detail when several exist;
   these descriptive fields must not be used as an accounting allocation. */
USE [NMU_ERP];
GO
DECLARE @keyword NVARCHAR(200) = N'พวช.จ.01059';
DECLARE @start INT = 0;
DECLARE @limit INT = 100;

;WITH family_members AS
(
    SELECT mother.sp_check_period_hdr_id AS family_id,
           mother.sp_check_period_hdr_id
    FROM NMU_ERP.dbo.sp_check_period_hdr mother
    WHERE mother.i_parent = 1

    UNION

    SELECT mother.sp_check_period_hdr_id AS family_id,
           child.sp_check_period_hdr_id
    FROM NMU_ERP.dbo.sp_check_period_hdr mother
    INNER JOIN NMU_ERP.dbo.sp_check_period_hdr child
        ON child.parent_id = mother.sp_check_period_hdr_id
    WHERE mother.i_parent = 1
), checking_source AS
(
    SELECT h.sp_check_period_hdr_id,
           member.family_id,
           COALESCE(ct.c_code,cm.c_code) AS contract_code,
           COALESCE(ct.c_name,cm.c_name) AS contract_name
    FROM NMU_ERP.dbo.sp_check_period_hdr h
    INNER JOIN family_members member
        ON member.sp_check_period_hdr_id=h.sp_check_period_hdr_id
    LEFT JOIN NMU_ERP.dbo.sp_tor_contract ct ON ct.sp_tor_contract_id=h.sp_tor_contract_id
    LEFT JOIN NMU_ERP.dbo.sp_mn_contract_hdr m ON m.sp_mn_contract_hdr_id=h.sp_mn_contract_hdr_id
    LEFT JOIN NMU_ERP.dbo.sp_tor_contract cm ON cm.sp_tor_contract_id=m.sp_contract_id
), matched_families AS
(
    SELECT DISTINCT s.family_id
    FROM checking_source s
    INNER JOIN NMU_ERP.dbo.sp_check_period_hdr h ON h.sp_check_period_hdr_id=s.sp_check_period_hdr_id
    WHERE NULLIF(LTRIM(RTRIM(@keyword)),N'') IS NOT NULL
      AND (s.contract_code LIKE N'%'+@keyword+N'%'
        OR h.c_code LIKE N'%'+@keyword+N'%'
        OR h.c_arrive_code LIKE N'%'+@keyword+N'%')
), search_rows AS
(
    SELECT ROW_NUMBER() OVER (ORDER BY s.family_id DESC,
               CASE WHEN s.sp_check_period_hdr_id=s.family_id THEN 0 ELSE 1 END,
               s.sp_check_period_hdr_id) AS row,
           s.*, fixed.i_fixed_dc_acc_id
    FROM checking_source s
    INNER JOIN matched_families f ON f.family_id=s.family_id
    OUTER APPLY (
        SELECT MAX(i.i_fixed_dc_acc_id) AS i_fixed_dc_acc_id
        FROM NMU_ERP.dbo.sp_tranf_item i
        WHERE i.sp_check_period_hdr_id=s.sp_check_period_hdr_id AND i.i_enabled=1
    ) fixed
)
 
  select DISTINCT
   temp.family_id AS parent_checking_id
   ,CASE WHEN a.sp_check_period_hdr_id=temp.family_id THEN N'แม่'
         ELSE N'ลูก' END AS ap_relation
   ,a.i_enabled AS checking_enabled
   ,a.i_status_billing
   ,a.i_parent
   ,a.parent_id
   ,budget.c_name AS budget_name
   ,temp.contract_code AS contract_code
   ,a.c_code AS ap_code
   ,a.c_arrive_code AS ir_code
   ,period.i_period
   ,a.f_total AS amount_including_vat
   ,temp.contract_name
   ,temp.row                   
   ,1 as i_sys
   ,temp.i_fixed_dc_acc_id
   ,c.tor_id as pr_id 
   ,b.sp_tor_contract_id as po_id 
   ,a.sp_tor_hdr_period_id as per_id 
   ,a.sp_check_period_hdr_id as chk_id
   ,a.dc_creditor_id
   ,(SELECT TOP 1 aa.c_name FROM NMU.dbo. dc_creditor aa WHERE aa.dc_creditor_id = a.dc_creditor_id) AS c_creditor_name
   , isnull((select top 1 c_name from NMU_ERP.dbo.sp_check_period_dtl where sp_check_period_hdr_id = a.sp_check_period_hdr_id ORDER BY sp_check_period_dtl_id),c.c_name) as c_title 
   , isnull((select top 1 c_name from NMU_ERP.dbo.sp_check_period_dtl where sp_check_period_hdr_id = a.sp_check_period_hdr_id ORDER BY sp_check_period_dtl_id),c.c_name) as c_comment 
   , c.dc_cost_id as dc_cost_pr_id 
   , (SELECT TOP 1 aa.c_name FROM NMU_DATACENTER.dbo. dc_cost aa WHERE aa.dc_cost_id = c.dc_cost_id) c_cost_name
   , case when c.i_type_bg in (6,7) then  c.dc_cost2_id   
    else c.dc_cost_id end as dc_cost_chk_id
   , b.c_code + '/' + (select CONVERT(varchar(2),i_period) from NMU_ERP.dbo.sp_tor_hdr_period where sp_tor_hdr_period_id  =  a.sp_tor_hdr_period_id )   as c_code_per
   , isnull(a.c_overlap,b.c_overlap) as c_booking
   , CONVERT(varchar(10),a.d_checking_date,120)  as d_chk_last_date
   , c.i_purchase  
   , case when c.i_type_bg = 5 then  1 
   else 2 end as i_working_type
   , a.f_inv_vat as f_inv_vat
   , a.f_other
   , a.f_pay
   , a.f_fine_amt as f_per_fine
   , a.f_tax_personal_rate
   , isnull(a.i_new_vat,0) as i_new_vat 
   , isnull((select SUM(f_net_total_price) from NMU_ERP.dbo.sp_check_period_dtl  where sp_check_period_hdr_id = a.sp_check_period_hdr_id),c.f_total_amt) as f_per_inv_vat
   , a.f_rate_vat as f_per_vat_rate
   , a.f_vat_amt as f_per_vat
   , a.f_per_other
   , a.f_per_warranty 
   , isnull(a.c_billing_code,(select top 1 c_doc_ref from NMU_ERP.dbo.sp_check_billing_items where sp_check_period_hdr_id  = a.sp_check_period_hdr_id  )) as c_code_invoice
   , a.bg_checking_money_id as  bg_reserve_money_id
   , isnull(a.i_yyyy,0) as i_budget_year
   , isnull(a.i_yyyy_overlap,0) as i_budget_year_overlap
   , CONVERT(date,a.d_checking_date)  as d_chk_date
   , isnull((select TOP 1 dc_bg_budget_type_id from NMU_ERP.dbo.sp_check_period_dtl where sp_check_period_hdr_id = a.sp_check_period_hdr_id ORDER BY sp_check_period_dtl_id),c.dc_expense_budget_type_id) as dc_expense_budget_type_id
   , (select TOP 1 po_expense_id from NMU_ERP.dbo.sp_check_period_dtl where sp_check_period_hdr_id = a.sp_check_period_hdr_id ORDER BY sp_check_period_dtl_id) as bg_expense_id
   ,(select top 1 aaa.c_code + ' : ' + aaa.c_name from NMU_EIS.dbo.bg_expense aaa where aaa.bg_expense_id = isnull((select TOP 1 po_expense_id from NMU_ERP.dbo.sp_check_period_dtl where sp_check_period_hdr_id = a.sp_check_period_hdr_id ORDER BY sp_check_period_dtl_id),c.po_expense_id)) as bg_expense_name 
   ,  '1 รายการ' as c_qty
   , a.f_total_add_vat_amt as f_per_inv
   --, a.gl_tran_hdr_id
   --, a.c_code_debt
   , null as gl_tran_hdr_id
   ,  case when c.i_type_bg in(5) then null  
   else  a.c_code end  as c_code_debt
   , a.f_warranty
   , a.i_rate
   , a.f_tax_personal
   , a.i_doc_duo
   , a.dc_bank_acc_creditor_id
   , a.i_tax_personal
   , a.dc_creditor_transfer_id
   , isnull(a.i_reserve_pay,0) as i_reserve_pay
   /*
   ,d.dc_acc_id1
   ,d.f_dr1
   ,d.dc_acc_id2
   ,d.f_dr2
   ,d.dc_acc_id3
   ,d.f_dr3
   ,d.dc_acc_id4
   ,d.f_dr4
   ,d.dc_acc_id5
   ,d.f_dr5
   ,d.dc_acc_id6
   ,d.f_dr6
   ,d.dc_acc_id7
   ,d.f_dr7
   ,d.dc_acc_id8
   ,d.f_dr8
   ,d.dc_acc_id9
   ,d.f_dr9
   ,d.dc_acc_id10
   ,d.f_dr10
   */
  FROM search_rows temp
  INNER JOIN NMU_ERP.dbo.sp_check_period_hdr a ON temp.sp_check_period_hdr_id = a.sp_check_period_hdr_id
  LEFT JOIN NMU_ERP.dbo.sp_tor_contract b on b.sp_tor_contract_id = a.sp_tor_contract_id
  --LEFT join NMU_DATACENTER.dbo.vw_sp_po_asset_acc d ON temp.sp_check_period_hdr_id =  d.chk_id  and d.i_sys = 1 AND d.dc_acc_id1 is not null
  --inner join NMU_ERP.dbo.sp_gl_monthly_hdr d ON d.sp_tor_hdr_period_id = a.sp_tor_hdr_period_id and d.i_enabled = 1 
  --inner join NMU_ERP.dbo.sp_gl_monthly_dtl dd ON d.sp_gl_monthly_hdr_id = dd.sp_gl_monthly_hdr_id and  dd.f_dr  > 0
  LEFT JOIN NMU_ERP.dbo.sp_tor c on c.tor_id = b.sp_tor_id
  LEFT JOIN NMU_ERP.dbo.sp_tor_hdr_period period ON period.sp_tor_hdr_period_id=a.sp_tor_hdr_period_id
  LEFT JOIN NMU_DATACENTER.dbo.dc_expense_budget_type budget ON budget.dc_expense_budget_type_id=period.dc_expense_budget_type_id
  where temp.row > @start and temp.row <= @start + @limit
  order by temp.row
