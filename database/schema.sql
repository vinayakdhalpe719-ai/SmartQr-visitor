-- SmartVisit Phase 2 baseline for MySQL 8.4 LTS.
CREATE DATABASE IF NOT EXISTS smartvisit
    CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE smartvisit;

CREATE TABLE IF NOT EXISTS admins (
    session_version BIGINT UNSIGNED NOT NULL DEFAULT 1,
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    display_name VARCHAR(100) NOT NULL,
    email VARCHAR(254) NOT NULL,
    password_hash VARCHAR(255) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    CONSTRAINT uq_admins_email UNIQUE (email)
) ENGINE = InnoDB DEFAULT CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS visitors (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    full_name VARCHAR(100) NOT NULL,
    organization VARCHAR(100) NULL,
    email VARCHAR(254) NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    CONSTRAINT uq_visitors_email UNIQUE (email)
) ENGINE = InnoDB DEFAULT CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS visits (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    visitor_id BIGINT UNSIGNED NOT NULL,
    host_name VARCHAR(100) NOT NULL,
    purpose VARCHAR(120) NOT NULL,
    custom_reason VARCHAR(160) NULL,
    contact_email VARCHAR(254) NULL,
    visit_date DATE NOT NULL,
    status VARCHAR(12) CHARACTER SET ascii COLLATE ascii_bin NOT NULL DEFAULT 'pending',
    checked_in_at TIMESTAMP NULL DEFAULT NULL,
    checked_out_at TIMESTAMP NULL DEFAULT NULL,
    qr_token_hash BINARY(32) NULL,
    qr_expires_at TIMESTAMP NULL DEFAULT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    CONSTRAINT fk_visits_visitor FOREIGN KEY (visitor_id) REFERENCES visitors (id)
        ON DELETE RESTRICT,
    CONSTRAINT uq_visits_qr_token_hash UNIQUE (qr_token_hash),
    INDEX idx_visits_visitor_date (visitor_id, visit_date),
    INDEX idx_visits_created_at (created_at),
    INDEX idx_visits_date_status (visit_date, status),
    CONSTRAINT chk_visits_status CHECK (
        BINARY status IN ('pending', 'checked_in', 'checked_out', 'rejected', 'cancelled')
    ),
    CONSTRAINT chk_visits_check_out_time CHECK (
        checked_out_at IS NULL OR (checked_in_at IS NOT NULL AND checked_out_at >= checked_in_at)
    ),
    CONSTRAINT chk_visits_qr_expiry CHECK (
        (qr_token_hash IS NULL AND qr_expires_at IS NULL)
        OR (qr_token_hash IS NOT NULL AND qr_expires_at IS NOT NULL)
    )
) ENGINE = InnoDB DEFAULT CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS activity_logs (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    admin_id BIGINT UNSIGNED NULL,
    visit_id BIGINT UNSIGNED NULL,
    action VARCHAR(64) NOT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    CONSTRAINT fk_activity_logs_admin FOREIGN KEY (admin_id) REFERENCES admins (id)
        ON DELETE SET NULL,
    CONSTRAINT fk_activity_logs_visit FOREIGN KEY (visit_id) REFERENCES visits (id)
        ON DELETE SET NULL,
    INDEX idx_activity_logs_admin_time (admin_id, created_at),
    INDEX idx_activity_logs_visit_time (visit_id, created_at)
) ENGINE = InnoDB DEFAULT CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
CREATE TABLE IF NOT EXISTS visit_pass_codes (
    code_digest BINARY(32) NOT NULL PRIMARY KEY,
    visit_id BIGINT UNSIGNED NOT NULL UNIQUE,
    sealed_code VARBINARY(36) NOT NULL,
    expires_at TIMESTAMP NOT NULL,
    INDEX idx_visit_pass_codes_expiry (expires_at),
    CONSTRAINT fk_visit_pass_codes_visit FOREIGN KEY (visit_id) REFERENCES visits(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS organization_settings (
    id TINYINT UNSIGNED PRIMARY KEY,
    name VARCHAR(100) NOT NULL,
    facility VARCHAR(100) NOT NULL,
    reception VARCHAR(180) NOT NULL,
    instructions VARCHAR(500) NOT NULL,
    privacy_contact VARCHAR(180) NOT NULL,
    approval_policy ENUM('manual','automatic') NOT NULL DEFAULT 'manual',
    logo MEDIUMTEXT NULL,
    CONSTRAINT chk_single_organization CHECK (id = 1)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS departments (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(100) NOT NULL UNIQUE,
    is_active TINYINT UNSIGNED NOT NULL DEFAULT 1
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS hosts (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    department_id BIGINT UNSIGNED NOT NULL,
    name VARCHAR(100) NOT NULL,
    is_active TINYINT UNSIGNED NOT NULL DEFAULT 1,
    UNIQUE KEY uq_host_department_name (department_id,name),
    CONSTRAINT fk_host_department FOREIGN KEY (department_id) REFERENCES departments(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS staff_invitations (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    token_hash BINARY(32) NOT NULL UNIQUE,
    kind ENUM('onboarding','reset') NOT NULL,
    email VARCHAR(254) NOT NULL,
    display_name VARCHAR(100) NOT NULL,
    role ENUM('administrator','security_guard') NOT NULL,
    account_id BIGINT UNSIGNED NULL,
    expires_at TIMESTAMP NOT NULL,
    accepted_at TIMESTAMP NULL DEFAULT NULL,
    revoked_at TIMESTAMP NULL DEFAULT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY idx_staff_invitation_email (email,kind),
    KEY idx_staff_invitation_account (account_id),
    CONSTRAINT fk_staff_invitation_account FOREIGN KEY (account_id) REFERENCES admins(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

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
CREATE TABLE IF NOT EXISTS staff_mfa (
    admin_id BIGINT UNSIGNED PRIMARY KEY,
    sealed_secret VARBINARY(80) NULL,
    last_step BIGINT UNSIGNED NULL,
    CONSTRAINT fk_mfa_staff FOREIGN KEY (admin_id) REFERENCES admins(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS staff_mfa_recovery (
    admin_id BIGINT UNSIGNED NOT NULL,
    digest BINARY(32) NOT NULL,
    PRIMARY KEY (admin_id, digest),
    CONSTRAINT fk_mfa_recovery_staff FOREIGN KEY (admin_id) REFERENCES staff_mfa(admin_id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
