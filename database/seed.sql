-- Development fixtures for a fresh schema. Times are UTC.
USE smartvisit;
SET time_zone = '+00:00';
START TRANSACTION;

INSERT INTO visitors (full_name, organization, email) VALUES
    ('Maya Patel', 'Northstar Labs', 'maya@smartvisit.example'),
    ('Jordan Lee', 'Cedar Studio', 'jordan@smartvisit.example'),
    ('Sam Rivera', 'Brightline Co.', 'sam@smartvisit.example'),
    ('Noor Ahmed', 'Fieldwork Design', 'noor@smartvisit.example'),
    ('Alex Kim', 'Orbital Systems', 'alex@smartvisit.example');

INSERT INTO visits (visitor_id, host_name, purpose, visit_date, status, checked_in_at, checked_out_at)
SELECT visitor.id, fixture.host_name, fixture.purpose, '2026-06-15',
       fixture.status, fixture.checked_in_at, fixture.checked_out_at
FROM visitors AS visitor
JOIN (
    SELECT 'maya@smartvisit.example' AS email, 'Avery Morgan' AS host_name,
           'Meeting' AS purpose, 'checked_in' AS status,
           '2026-06-15 10:42:00' AS checked_in_at, NULL AS checked_out_at
    UNION ALL SELECT 'jordan@smartvisit.example', 'Riley Chen', 'Interview', 'pending', NULL, NULL
    UNION ALL SELECT 'sam@smartvisit.example', 'Taylor Brooks', 'Delivery', 'checked_out',
                     '2026-06-15 09:48:00', '2026-06-15 10:02:00'
    UNION ALL SELECT 'noor@smartvisit.example', 'Avery Morgan', 'Meeting', 'rejected', NULL, NULL
    UNION ALL SELECT 'alex@smartvisit.example', 'Riley Chen', 'Site visit', 'cancelled', NULL, NULL
) AS fixture ON visitor.email = fixture.email;

COMMIT;
