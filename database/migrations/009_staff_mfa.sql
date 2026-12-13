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
