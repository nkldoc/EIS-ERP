-- Run against the database configured for Supplies. Do not run against Procure.
IF OBJECT_ID('dbo.supplies_user_note', 'U') IS NULL
BEGIN
    CREATE TABLE dbo.supplies_user_note (
        note_id bigint IDENTITY(1,1) NOT NULL PRIMARY KEY,
        user_id int NOT NULL,
        title nvarchar(200) NOT NULL,
        note_date date NOT NULL,
        body nvarchar(max) NOT NULL,
        created_at datetime2 NOT NULL DEFAULT SYSDATETIME(),
        updated_at datetime2 NOT NULL DEFAULT SYSDATETIME()
    );
    CREATE INDEX IX_supplies_user_note_user ON dbo.supplies_user_note(user_id, note_date DESC, note_id DESC);
END;
IF OBJECT_ID('dbo.supplies_user_favorite', 'U') IS NULL
BEGIN
    CREATE TABLE dbo.supplies_user_favorite (
        user_id int NOT NULL,
        parent_id int NOT NULL,
        menu_id varchar(400) NOT NULL,
        created_at datetime2 NOT NULL DEFAULT SYSDATETIME(),
        CONSTRAINT PK_supplies_user_favorite PRIMARY KEY(user_id, parent_id, menu_id)
    );
END;
