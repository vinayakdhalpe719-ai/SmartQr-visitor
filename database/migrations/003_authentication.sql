-- Apply once after database/schema.sql. Existing staff accounts become administrators.
CREATE TABLE IF NOT EXISTS login_rate_limits (
    client_key BINARY(32) NOT NULL,
    attempts INT UNSIGNED NOT NULL,
    expires_at BIGINT UNSIGNED NOT NULL,
    PRIMARY KEY (client_key),
    INDEX idx_login_rate_limits_expiry (expires_at)
) ENGINE = InnoDB;

ALTER TABLE admins ADD COLUMN role ENUM('administrator', 'security_guard')
    CHARACTER SET ascii COLLATE ascii_bin NOT NULL DEFAULT 'administrator' AFTER password_hash;
