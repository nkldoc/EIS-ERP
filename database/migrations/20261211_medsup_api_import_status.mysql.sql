-- MySQL: run against the API database used by spMysqlConnect(), not SQL Server.
-- Status belongs to a Request + responsible email; other owners in the Request are unaffected.
CREATE TABLE IF NOT EXISTS sp_erp_api_import_status (
    request_id CHAR(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    owner_email VARCHAR(254) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    is_active TINYINT NOT NULL DEFAULT 1,
    reason VARCHAR(1000) NOT NULL,
    changed_by INT NOT NULL,
    changed_name VARCHAR(200) NOT NULL,
    changed_at DATETIME NOT NULL,
    PRIMARY KEY (request_id, owner_email)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS sp_erp_api_import_status_audit (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    request_id CHAR(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    owner_email VARCHAR(254) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    old_is_active TINYINT NOT NULL,
    new_is_active TINYINT NOT NULL,
    reason VARCHAR(1000) NOT NULL,
    changed_by INT NOT NULL,
    changed_name VARCHAR(200) NOT NULL,
    changed_at DATETIME NOT NULL,
    KEY request_owner (request_id, owner_email)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
