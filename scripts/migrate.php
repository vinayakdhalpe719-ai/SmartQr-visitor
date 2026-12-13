<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
require_once __DIR__ . '/../config/database.php';

try {
    $db = connectDatabase();
    if ((int) $db->query("SELECT GET_LOCK(CONCAT('smartvisit-migrate:', DATABASE()), 10)")->fetchColumn() !== 1) {
        throw new RuntimeException('Migration lock unavailable.');
    }
    $column = $db->prepare('SELECT COUNT(*) FROM information_schema.columns
        WHERE table_schema = DATABASE() AND table_name = ? AND column_name = ?');
    $migrations = [
        '003_authentication.sql' => [['login_rate_limits', 'client_key'], ['admins', 'role']],
        '004_operations.sql' => [['visits', 'reference_code'], ['admins', 'is_active']],
        '005_smart_registration.sql' => [['visits', 'custom_reason']],
        '006_pass_codes.sql' => [['visit_pass_codes', 'code_digest']],
        '007_staff_organization.sql' => [['admins', 'session_version'], ['organization_settings', 'id'],
            ['departments', 'id'], ['hosts', 'id'], ['staff_invitations', 'id']],
        '008_smart_visitor_operations.sql' => [['returning_devices', 'token_hash'], ['recurring_credentials', 'id'],
            ['visitor_groups', 'id'], ['visitor_invitations', 'id'], ['visits', 'scheduled_at'], ['organization_settings', 'overstay_minutes'],
            ['organization_settings', 'retention_days'], ['visitors', 'anonymized_at']],
        '009_staff_mfa.sql' => [['staff_mfa', 'sealed_secret'], ['staff_mfa_recovery', 'digest']],
    ];
    foreach ($migrations as $file => $checks) {
        $statements = explode(';', file_get_contents(__DIR__ . '/../database/migrations/' . $file));
        foreach ($checks as $index => $check) {
            $column->execute($check);
            $exists = (int) $column->fetchColumn() === 1;
            $column->closeCursor();
            if (!$exists) {
                $db->exec($statements[$index]);
            }
        }
        echo "$file ready\n";
    }
    $db->query("SELECT RELEASE_LOCK(CONCAT('smartvisit-migrate:', DATABASE()))")->closeCursor();
} catch (RuntimeException) {
    fwrite(STDERR, "Migration failed. Check the baseline schema and migration account privileges.\n");
    exit(1);
}
