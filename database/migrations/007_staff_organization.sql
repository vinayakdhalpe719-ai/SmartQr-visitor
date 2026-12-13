ALTER TABLE admins ADD COLUMN session_version BIGINT UNSIGNED NOT NULL DEFAULT 1;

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
