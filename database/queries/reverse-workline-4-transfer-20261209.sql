-- Run in the production supplies database. No employee ownership is changed.
-- First run with @Apply=0; review the PR list before setting @Apply=1.
SET NOCOUNT ON;
SET XACT_ABORT ON;
IF OBJECT_ID('tempdb..#Review') IS NOT NULL DROP TABLE #Review;
IF OBJECT_ID('tempdb..#OriginalTransfer') IS NOT NULL DROP TABLE #OriginalTransfer;

DECLARE @Apply bit = 0;
DECLARE @ExpectedCount int = 24; -- number of PRs shown in the supplied result
DECLARE @ActorUserId int = 1;    -- actual administrator executing this reversal
DECLARE @ActorCostId int = NULL; -- REQUIRED for apply: administrator's actual cost ID
DECLARE @ChangedAt datetime = GETDATE();

BEGIN TRY
    BEGIN TRANSACTION;

    SELECT l.row_id AS tor_id, MAX(l.date_create) AS original_moved_at
    INTO #OriginalTransfer
    FROM NMU_ERPLOG..sys_log_change l WITH (HOLDLOCK)
    WHERE l.table_name='sp_tor'
      AND l.field_name='dc_department_id'
      AND l.old_value='4' AND l.new_value='1'
      AND l.user_id=1
      AND l.remarks LIKE 'Workline transfer %'
      AND l.date_create >= '20261209' AND l.date_create < '20261210'
    GROUP BY l.row_id;

    SELECT s.tor_id,t.c_code AS pr_code,t.c_name AS pr_name,t.i_pr_year,
        s.original_moved_at,t.dc_department_id AS current_workline_id,
        t.sp_emp_id AS unchanged_owner_id,
        CASE WHEN t.tor_id IS NULL THEN 'PR_NOT_FOUND'
             WHEN ISNULL(t.dc_department_id,-1)<>1 THEN 'CURRENT_WORKLINE_CHANGED'
             WHEN EXISTS (
                 SELECT 1 FROM NMU_ERPLOG..sys_log_change later WITH (HOLDLOCK)
                 WHERE later.table_name='sp_tor' AND later.row_id=s.tor_id
                   AND later.field_name='dc_department_id'
                   AND later.date_create>s.original_moved_at
             ) THEN 'LATER_WORKLINE_HISTORY'
             ELSE 'READY' END AS reversal_status
    INTO #Review
    FROM #OriginalTransfer s
    LEFT JOIN dbo.sp_tor t WITH (UPDLOCK,HOLDLOCK) ON t.tor_id=s.tor_id;

    SELECT * FROM #Review ORDER BY tor_id;
    SELECT COUNT(*) AS matched_pr_count,@ExpectedCount AS expected_pr_count,
        SUM(CASE WHEN reversal_status='READY' THEN 1 ELSE 0 END) AS ready_pr_count
    FROM #Review;

    IF @Apply=0
    BEGIN
        ROLLBACK TRANSACTION;
        PRINT 'Preview only. No changes saved. Review the list, then set @Apply=1.';
    END
    ELSE
    BEGIN
        IF @ExpectedCount<=0 OR (SELECT COUNT(*) FROM #Review)<>@ExpectedCount
            THROW 50001,'PR count differs from the reviewed batch. Nothing changed.',1;
        IF EXISTS (SELECT 1 FROM #Review WHERE reversal_status<>'READY')
            THROW 50002,'Some PRs have moved again or are missing. Nothing changed.',1;
        IF @ActorCostId IS NULL OR @ActorCostId<=0
            THROW 50003,'Set the actual administrator cost ID before applying.',1;
        IF NOT EXISTS (SELECT 1 FROM dbo.dc_user WHERE dc_user_id=@ActorUserId)
            THROW 50004,'Administrator user does not exist.',1;
        IF NOT EXISTS (SELECT 1 FROM dbo.sp_department WITH (UPDLOCK,HOLDLOCK) WHERE dc_department_id=4)
            THROW 50005,'Workline 4 does not exist.',1;

        DECLARE @Changed TABLE (tor_id int,old_workline_id int,new_workline_id int);
        UPDATE t
        SET dc_department_id=4,dc_user_update_id=@ActorUserId,
            dc_user_update_cost_id=@ActorCostId,d_update=@ChangedAt
        OUTPUT inserted.tor_id,deleted.dc_department_id,inserted.dc_department_id
            INTO @Changed
        FROM dbo.sp_tor t
        JOIN #Review r ON r.tor_id=t.tor_id
        WHERE t.dc_department_id=1 AND r.reversal_status='READY';

        IF (SELECT COUNT(*) FROM @Changed)<>@ExpectedCount
            THROW 50006,'Updated row count differs from the reviewed batch.',1;

        INSERT INTO NMU_ERPLOG..sys_log_change
            (table_name,row_id,row_field,field_name,old_value,new_value,user_id,date_create,remarks)
        SELECT 'sp_tor',tor_id,'tor_id','dc_department_id',old_workline_id,new_workline_id,
            @ActorUserId,@ChangedAt,
            'Workline transfer 1 -> 4; reversal of admin transfer 4 -> 1 on 2026-12-09; employee ownership preserved'
        FROM @Changed;

        COMMIT TRANSACTION;
        SELECT t.tor_id,t.c_code,t.c_name,t.dc_department_id,t.sp_emp_id
        FROM dbo.sp_tor t JOIN @Changed c ON c.tor_id=t.tor_id ORDER BY t.tor_id;
    END
END TRY
BEGIN CATCH
    IF XACT_STATE()<>0 ROLLBACK TRANSACTION;
    THROW;
END CATCH;

IF OBJECT_ID('tempdb..#Review') IS NOT NULL DROP TABLE #Review;
IF OBJECT_ID('tempdb..#OriginalTransfer') IS NOT NULL DROP TABLE #OriginalTransfer;
