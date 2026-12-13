CREATE TABLE IF NOT EXISTS visit_pass_codes (
    code_digest BINARY(32) NOT NULL PRIMARY KEY,
    visit_id BIGINT UNSIGNED NOT NULL UNIQUE,
    sealed_code VARBINARY(36) NOT NULL,
    expires_at TIMESTAMP NOT NULL,
    INDEX idx_visit_pass_codes_expiry (expires_at),
    CONSTRAINT fk_visit_pass_codes_visit FOREIGN KEY (visit_id) REFERENCES visits(id) ON DELETE CASCADE
) ENGINE=InnoDB;
