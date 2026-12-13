CREATE TABLE IF NOT EXISTS returning_devices (
    token_hash BINARY(32) PRIMARY KEY,
    visitor_id BIGINT UNSIGNED NOT NULL,
    contact_email VARCHAR(254) NULL,
    expires_at DATETIME NOT NULL,
    KEY idx_returning_expiry (expires_at),
    CONSTRAINT fk_returning_visitor FOREIGN KEY (visitor_id) REFERENCES visitors(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS recurring_credentials (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    token_hash BINARY(32) NOT NULL UNIQUE,
    full_name VARCHAR(100) NOT NULL,
    organization VARCHAR(100) NULL,
    host_name VARCHAR(100) NOT NULL,
    department_name VARCHAR(100) NULL,
    directory_target VARCHAR(22) NULL,
    purpose VARCHAR(50) NOT NULL,
    custom_reason VARCHAR(160) NULL,
    notes VARCHAR(500) NULL,
    expires_at DATETIME NOT NULL,
    revoked_at DATETIME NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS visitor_groups (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    submission_hash BINARY(32) NOT NULL UNIQUE,
    name VARCHAR(100) NOT NULL,
    created_by BIGINT UNSIGNED NOT NULL,
    scheduled_at DATETIME NOT NULL,
    CONSTRAINT fk_visitor_group_actor FOREIGN KEY (created_by) REFERENCES admins(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS visitor_invitations (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    token_hash BINARY(32) NOT NULL UNIQUE,
    full_name VARCHAR(100) NOT NULL,
    contact_email VARCHAR(254) NULL,
    host_name VARCHAR(100) NOT NULL,
    department_name VARCHAR(100) NULL,
    directory_target VARCHAR(22) NULL,
    purpose VARCHAR(50) NOT NULL,
    custom_reason VARCHAR(160) NULL,
    instructions VARCHAR(500) NULL,
    scheduled_at DATETIME NOT NULL,
    expected_departure_at DATETIME NOT NULL,
    expires_at DATETIME NOT NULL,
    preapproved TINYINT UNSIGNED NOT NULL DEFAULT 0,
    accepted_visit_id BIGINT UNSIGNED NULL UNIQUE,
    cancelled_at DATETIME NULL,
    KEY idx_visitor_invitation_schedule (scheduled_at),
    CONSTRAINT fk_visitor_invite_visit FOREIGN KEY (accepted_visit_id) REFERENCES visits(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

ALTER TABLE visits
    ADD COLUMN scheduled_at DATETIME NULL,
    ADD COLUMN expected_departure_at DATETIME NULL,
    ADD COLUMN department_name VARCHAR(100) NULL,
    ADD COLUMN is_returning TINYINT UNSIGNED NOT NULL DEFAULT 0,
    ADD COLUMN recurring_id BIGINT UNSIGNED NULL,
    ADD COLUMN recurring_slot BIGINT UNSIGNED NULL UNIQUE,
    ADD COLUMN group_id BIGINT UNSIGNED NULL,
    ADD KEY idx_visits_schedule (scheduled_at),
    ADD CONSTRAINT fk_visit_recurring FOREIGN KEY (recurring_id) REFERENCES recurring_credentials(id),
    ADD CONSTRAINT fk_visit_recurring_slot FOREIGN KEY (recurring_slot) REFERENCES recurring_credentials(id),
    ADD CONSTRAINT fk_visit_group FOREIGN KEY (group_id) REFERENCES visitor_groups(id);

ALTER TABLE organization_settings ADD COLUMN overstay_minutes SMALLINT UNSIGNED NOT NULL DEFAULT 0;

ALTER TABLE organization_settings ADD COLUMN retention_days SMALLINT UNSIGNED NOT NULL DEFAULT 0;

ALTER TABLE visitors ADD COLUMN anonymized_at DATETIME NULL;
