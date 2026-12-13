ALTER TABLE visits
    ADD COLUMN custom_reason VARCHAR(160) NULL,
    ADD COLUMN contact_email VARCHAR(254) NULL,
    ADD INDEX idx_visits_created_at (created_at);
