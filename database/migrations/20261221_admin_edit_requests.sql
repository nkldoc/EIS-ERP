/* Supplies application database only. Run separately after review. */
IF OBJECT_ID('dbo.sp_admin_edit_request', 'U') IS NULL
BEGIN
    CREATE TABLE dbo.sp_admin_edit_request (
        request_id INT IDENTITY(1,1) NOT NULL PRIMARY KEY,
        document_type VARCHAR(10) NOT NULL,
        document_code NVARCHAR(150) NOT NULL,
        reason NVARCHAR(2000) NOT NULL,
        requester_id INT NOT NULL,
        status VARCHAR(15) NOT NULL CONSTRAINT DF_admin_edit_status DEFAULT 'pending',
        created_at DATETIME2 NOT NULL CONSTRAINT DF_admin_edit_created DEFAULT SYSDATETIME(),
        result_note NVARCHAR(2000) NULL,
        resolved_by INT NULL,
        resolved_at DATETIME2 NULL,
        CONSTRAINT CK_admin_edit_type CHECK (document_type IN ('PR','PO','IR','AP','D','VAT','OTHER')),
        CONSTRAINT CK_admin_edit_status CHECK (status IN ('pending','completed','rejected'))
    );
    CREATE INDEX IX_admin_edit_pending ON dbo.sp_admin_edit_request(status, request_id DESC);
    CREATE INDEX IX_admin_edit_requester ON dbo.sp_admin_edit_request(requester_id, request_id DESC);
END;
GO
