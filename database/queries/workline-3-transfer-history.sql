-- Read-only. Run in the supplies application database.
-- Includes all recorded workline changes, including older entries without a mode.
-- The displayed name "จัดซื้อจัดจ้าง3" maps to internal ID 4.
DECLARE @WorklineId int = 4;
DECLARE @Direction varchar(10) = 'both'; -- out / in / both
DECLARE @FromDate datetime = NULL;      -- inclusive
DECLARE @ToDate datetime = NULL;        -- exclusive

SELECT
    l.date_create AS transferred_at,
    l.table_name,
    l.row_id,
    CASE WHEN l.table_name = 'sp_tor' THEN t.c_code ELSE e.emp_code END AS item_code,
    CASE WHEN l.table_name = 'sp_tor' THEN t.c_name ELSE e.c_name END AS item_name,
    t.i_pr_year AS pr_year,
    l.old_value AS source_workline_id,
    src.c_name AS source_workline_name,
    l.new_value AS target_workline_id,
    dst.c_name AS target_workline_name,
    l.user_id AS actor_user_id,
    u.c_full_name AS actor_name,
    l.remarks,
    CASE WHEN l.table_name = 'sp_tor' THEN t.dc_department_id ELSE e.dc_department_id END AS current_workline_id,
    cur.c_name AS current_workline_name,
    t.sp_emp_id AS current_pr_owner_id,
    owner.c_name AS current_pr_owner_name
FROM NMU_ERPLOG..sys_log_change l
LEFT JOIN dbo.sp_tor t ON l.table_name = 'sp_tor' AND t.tor_id = l.row_id
LEFT JOIN dbo.sp_emp e ON l.table_name = 'sp_emp' AND e.sp_emp_id = l.row_id
LEFT JOIN dbo.sp_emp owner ON owner.sp_emp_id = t.sp_emp_id
LEFT JOIN dbo.sp_department src ON CONVERT(varchar(30), src.dc_department_id) = l.old_value
LEFT JOIN dbo.sp_department dst ON CONVERT(varchar(30), dst.dc_department_id) = l.new_value
LEFT JOIN dbo.sp_department cur ON cur.dc_department_id = CASE WHEN l.table_name = 'sp_tor' THEN t.dc_department_id ELSE e.dc_department_id END
LEFT JOIN dbo.dc_user u ON u.dc_user_id = l.user_id
WHERE l.field_name = 'dc_department_id'
  AND l.table_name IN ('sp_tor', 'sp_emp')
  AND (
      (@Direction IN ('out', 'both') AND l.old_value = CONVERT(varchar(30), @WorklineId))
      OR (@Direction IN ('in', 'both') AND l.new_value = CONVERT(varchar(30), @WorklineId))
  )
  AND (@FromDate IS NULL OR l.date_create >= @FromDate)
  AND (@ToDate IS NULL OR l.date_create < @ToDate)
ORDER BY l.date_create DESC, l.table_name, l.row_id;

-- To list PRs only, replace the table_name IN condition with:
-- AND l.table_name = 'sp_tor'
-- Item names and current ownership come from current master data.
-- Historical owner status cannot be inferred from current_pr_owner_id.
-- Missing audit entries cannot be reconstructed by this query.
