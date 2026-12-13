ALTER TABLE visits
    ADD COLUMN reference_code CHAR(16) CHARACTER SET ascii COLLATE ascii_bin NULL,
    ADD COLUMN approved_at TIMESTAMP NULL DEFAULT NULL,
    ADD COLUMN qr_revoked_at TIMESTAMP NULL DEFAULT NULL,
    ADD UNIQUE KEY uq_visits_reference (reference_code);

ALTER TABLE admins ADD COLUMN is_active TINYINT UNSIGNED NOT NULL DEFAULT 1,
    ADD CONSTRAINT chk_admins_active CHECK (is_active IN (0, 1));
