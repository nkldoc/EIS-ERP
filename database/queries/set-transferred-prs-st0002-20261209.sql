-- Run in NMU_ERP. This script SAVES changes (@Apply=1).
-- Sets ST0002 and clears the assigned workline.
-- Preserves employee ownership and existing workflow history.
SET NOCOUNT ON;
SET XACT_ABORT ON;
IF OBJECT_ID('tempdb..#St0002Batch') IS NOT NULL DROP TABLE #St0002Batch;

DECLARE @Apply bit = 1; -- 0 = preview, 1 = save
DECLARE @ExpectedCount int = 24;
DECLARE @ActorUserId int = 1;
DECLARE @ActorCostId int; -- resolved from the administrator account
DECLARE @StatusId int;
DECLARE @ChangedAt datetime = GETDATE();

BEGIN TRY
    IF DB_NAME()<>'NMU_ERP'
        THROW 50000,'Run this script in NMU_ERP.',1;
    BEGIN TRANSACTION;
    SELECT @ActorCostId=dc_cost_id FROM dbo.dc_user WHERE dc_user_id=@ActorUserId;
    IF (SELECT COUNT(*) FROM dbo.sp_status_hdr WITH (HOLDLOCK) WHERE c_code='ST0002')<>1
        THROW 50001,'ST0002 must resolve to exactly one status.',1;
    SELECT @StatusId=sp_status_hdr_id FROM dbo.sp_status_hdr WHERE c_code='ST0002';

    SELECT l.row_id AS tor_id
    INTO #St0002Batch
    FROM NMU_ERPLOG..sys_log_change l WITH (HOLDLOCK)
    WHERE l.table_name='sp_tor' AND l.field_name='dc_department_id'
      AND l.old_value='4' AND l.new_value='1' AND l.user_id=1
      AND l.remarks LIKE 'Workline transfer %'
      AND l.date_create>='20261209' AND l.date_create<'20261210'
    GROUP BY l.row_id;

    SELECT b.tor_id,t.c_code,t.c_name,t.i_pr_year,t.i_enabled,t.i_is_notor,
        t.dc_department_id AS old_workline_id,CAST(NULL AS int) AS new_workline_id,
        t.sp_emp_id,t.tor_status_id AS old_status_id,
        old.c_code AS old_menu_code,@StatusId AS new_status_id,'ST0002' AS new_menu_code
    FROM #St0002Batch b
    LEFT JOIN dbo.sp_tor t WITH (UPDLOCK,HOLDLOCK) ON t.tor_id=b.tor_id
    LEFT JOIN dbo.sp_status_hdr old ON old.sp_status_hdr_id=t.tor_status_id
    ORDER BY b.tor_id;

    IF @Apply=0
    BEGIN
        ROLLBACK TRANSACTION;
        PRINT 'Preview only. No changes saved.';
    END
    ELSE
    BEGIN
        IF @ExpectedCount<=0 OR (SELECT COUNT(*) FROM #St0002Batch)<>@ExpectedCount
            THROW 50002,'PR count differs from the reviewed batch.',1;
        IF @ActorCostId IS NULL OR @ActorCostId<=0
            THROW 50003,'Administrator account has no valid cost ID.',1;
        IF NOT EXISTS (SELECT 1 FROM dbo.dc_user WHERE dc_user_id=@ActorUserId)
            THROW 50004,'Administrator user does not exist.',1;
        IF EXISTS (SELECT 1 FROM #St0002Batch b LEFT JOIN dbo.sp_tor t ON t.tor_id=b.tor_id
            WHERE t.tor_id IS NULL OR ISNULL(t.i_enabled,0)<>1 OR ISNULL(t.i_is_notor,-1)<>0)
            THROW 50005,'Missing, disabled or non-TOR PRs require review before changing menu.',1;

        DECLARE @Changes TABLE (tor_id int,old_status_id int,new_status_id int,old_workline_id int);
        UPDATE t
        SET tor_status_id=@StatusId,dc_department_id=NULL,dc_user_update_id=@ActorUserId,
            dc_user_update_cost_id=@ActorCostId,d_update=@ChangedAt
        OUTPUT inserted.tor_id,deleted.tor_status_id,inserted.tor_status_id,deleted.dc_department_id INTO @Changes
        FROM dbo.sp_tor t JOIN #St0002Batch b ON b.tor_id=t.tor_id
        WHERE t.tor_status_id IS NULL OR t.tor_status_id<>@StatusId OR t.dc_department_id IS NOT NULL;

        INSERT INTO NMU_ERPLOG..sys_log_change
            (table_name,row_id,row_field,field_name,old_value,new_value,user_id,date_create,remarks)
        SELECT 'sp_tor',tor_id,'tor_id','tor_status_id',
            CONVERT(varchar(30),old_status_id),CONVERT(varchar(30),new_status_id),
            @ActorUserId,@ChangedAt,
            'Admin status correction to ST0002; PR batch transferred 4 -> 1 on 2026-12-09; employee ownership preserved'
        FROM @Changes
        WHERE old_status_id IS NULL OR old_status_id<>new_status_id;

        INSERT INTO NMU_ERPLOG..sys_log_change
            (table_name,row_id,row_field,field_name,old_value,new_value,user_id,date_create,remarks)
        SELECT 'sp_tor',tor_id,'tor_id','dc_department_id',
            CONVERT(varchar(30),old_workline_id),NULL,@ActorUserId,@ChangedAt,
            'Admin workline reset to NULL for ST0002; PR batch transferred 4 -> 1 on 2026-12-09; employee ownership preserved'
        FROM @Changes WHERE old_workline_id IS NOT NULL;

        COMMIT TRANSACTION;
        SELECT (SELECT COUNT(*) FROM #St0002Batch) AS matched_pr_count,
            (SELECT COUNT(*) FROM @Changes) AS updated_pr_count,'COMMITTED' AS result;
        SELECT t.tor_id,t.c_code,t.dc_department_id,t.sp_emp_id,t.tor_status_id,
            s.c_code AS menu_code,s.c_name AS menu_name
        FROM dbo.sp_tor t JOIN #St0002Batch b ON b.tor_id=t.tor_id
        LEFT JOIN dbo.sp_status_hdr s ON s.sp_status_hdr_id=t.tor_status_id
        ORDER BY t.tor_id;
    END
END TRY
BEGIN CATCH
    IF XACT_STATE()<>0 ROLLBACK TRANSACTION;
    THROW;
END CATCH;
IF OBJECT_ID('tempdb..#St0002Batch') IS NOT NULL DROP TABLE #St0002Batch;
