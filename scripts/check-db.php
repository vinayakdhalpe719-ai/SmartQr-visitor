<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require_once __DIR__ . '/../config/database.php';

try {
    $connection = connectDatabase();
    $query = $connection->prepare('SELECT TABLE_NAME FROM information_schema.TABLES
        WHERE TABLE_SCHEMA = DATABASE() AND TABLE_TYPE = ?');
    $query->execute(['BASE TABLE']);
    $missing = array_diff(['admins', 'visitors', 'visits', 'activity_logs', 'login_rate_limits', 'visit_pass_codes',
        'organization_settings', 'departments', 'hosts', 'staff_invitations', 'returning_devices',
        'recurring_credentials', 'visitor_groups', 'visitor_invitations', 'staff_mfa', 'staff_mfa_recovery'], $query->fetchAll(PDO::FETCH_COLUMN));
    if ($missing !== []) {
        fwrite(STDERR, 'Missing tables: ' . implode(', ', $missing) . ". Apply the baseline and versioned migrations.\n");
        exit(1);
    }

    $query = $connection->prepare('SELECT COUNT(*) FROM information_schema.COLUMNS
        WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?');
    $query->execute(['admins', 'role']);
    if ((int) $query->fetchColumn() !== 1) {
        fwrite(STDERR, "Missing admins.role. Apply the Phase 3 migration.\n");
        exit(1);
    }

    $connection->query('SELECT is_active, session_version FROM admins LIMIT 1')->closeCursor();
    $connection->query('SELECT reference_code, approved_at, qr_revoked_at, custom_reason, contact_email, scheduled_at, recurring_slot FROM visits LIMIT 1')->closeCursor();

    fwrite(STDOUT, "MySQL connection and SmartVisit schema verified.\n");
} catch (PDOException $exception) {
    fwrite(STDERR, "Unable to query the SmartVisit database. Check the database account permissions.\n");
    exit(1);
} catch (RuntimeException $exception) {
    fwrite(STDERR, $exception->getMessage() . PHP_EOL);
    exit(1);
}
