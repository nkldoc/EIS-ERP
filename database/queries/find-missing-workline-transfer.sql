-- Read-only. Run in the same database used by the supplies production site.
SELECT DB_NAME() AS database_name, GETDATE() AS checked_at;

-- The UI displays c_name + i_seq, but submits dc_department_id.
SELECT dc_department_id, c_name, i_seq
FROM dbo.sp_department
ORDER BY i_seq, dc_department_id;

-- Recent transfers across ALL worklines, without assuming an internal ID.
SELECT TOP (100)
    CONVERT(varchar(19), l.date_create, 120) AS moved_at,
    l.old_value AS source_id, src.c_name AS source_name, src.i_seq AS source_seq,
    l.new_value AS target_id, dst.c_name AS target_name, dst.i_seq AS target_seq,
    l.table_name, l.user_id, u.c_full_name AS actor_name,
    l.remarks, COUNT(*) AS item_count
FROM NMU_ERPLOG..sys_log_change l
LEFT JOIN dbo.sp_department src ON CONVERT(varchar(30),src.dc_department_id)=l.old_value
LEFT JOIN dbo.sp_department dst ON CONVERT(varchar(30),dst.dc_department_id)=l.new_value
LEFT JOIN dbo.dc_user u ON u.dc_user_id=l.user_id
WHERE l.field_name='dc_department_id'
  AND l.table_name IN ('sp_tor','sp_emp')
GROUP BY l.date_create,l.old_value,src.c_name,src.i_seq,
    l.new_value,dst.c_name,dst.i_seq,l.table_name,l.user_id,u.c_full_name,l.remarks
ORDER BY l.date_create DESC;

-- PR details where workline 3 means either the displayed sequence or internal ID.
SELECT
    CONVERT(varchar(19),l.date_create,120) AS moved_at,
    l.row_id AS tor_id, t.c_code, t.c_name,
    l.old_value AS source_id, src.c_name AS source_name, src.i_seq AS source_seq,
    l.new_value AS target_id, dst.c_name AS target_name, dst.i_seq AS target_seq,
    t.dc_department_id AS current_workline_id,
    cur.c_name AS current_workline_name, cur.i_seq AS current_workline_seq,
    t.sp_emp_id AS current_owner_id, t.i_pr_year, t.i_enabled,
    l.user_id, u.c_full_name AS actor_name, l.remarks
FROM NMU_ERPLOG..sys_log_change l
LEFT JOIN dbo.sp_tor t ON t.tor_id=l.row_id
LEFT JOIN dbo.sp_department src ON CONVERT(varchar(30),src.dc_department_id)=l.old_value
LEFT JOIN dbo.sp_department dst ON CONVERT(varchar(30),dst.dc_department_id)=l.new_value
LEFT JOIN dbo.sp_department cur ON cur.dc_department_id=t.dc_department_id
LEFT JOIN dbo.dc_user u ON u.dc_user_id=l.user_id
WHERE l.table_name='sp_tor' AND l.field_name='dc_department_id'
  AND (l.old_value='3' OR l.new_value='3'
       OR CONVERT(varchar(30),src.i_seq)='3' OR CONVERT(varchar(30),dst.i_seq)='3')
ORDER BY l.date_create DESC,l.row_id;

-- Current location of unassigned PRs, including disabled/cancelled PRs and all years.
-- This is current state only, NOT proof of a historical transfer.
SELECT t.dc_department_id, d.c_name, d.i_seq, t.i_pr_year, t.i_enabled,
    COUNT(*) AS unassigned_pr_count, MAX(t.d_update) AS last_updated_at
FROM dbo.sp_tor t
LEFT JOIN dbo.sp_department d ON d.dc_department_id=t.dc_department_id
WHERE ISNULL(t.sp_emp_id,0)=0
GROUP BY t.dc_department_id,d.c_name,d.i_seq,t.i_pr_year,t.i_enabled
ORDER BY MAX(t.d_update) DESC;
