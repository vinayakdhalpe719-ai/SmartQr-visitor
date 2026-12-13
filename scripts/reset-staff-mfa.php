<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
require_once __DIR__ . '/../includes/staff.php';
require_once __DIR__ . '/../includes/auth.php';

$email = strtolower(trim($argv[1] ?? ''));
if ($argc !== 2 || !filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 254 || stream_isatty(STDIN)) {
    fwrite(STDERR, "Usage: pipe a new password from a hidden prompt into php scripts/reset-staff-mfa.php <email>.\n");
    exit(1);
}

try {
    $password = rtrim(fgets(STDIN, 76) ?: '', "\r\n");
    $hash = staffPasswordHash($password);
    unset($password);
    $db = connectDatabase();
    operationTransaction($db, function () use ($db, $email, $hash): void {
        $id = operationQuery($db, 'SELECT id FROM admins WHERE email = ? AND is_active = 1 FOR UPDATE', [$email])->fetchColumn();
        if ($id === false) {
            throw new DomainException('No active staff account matches that email.');
        }
        operationQuery($db, 'INSERT INTO staff_mfa (admin_id) VALUES (?)
            ON DUPLICATE KEY UPDATE sealed_secret = NULL, last_step = NULL', [$id]);
        operationQuery($db, 'DELETE FROM staff_mfa_recovery WHERE admin_id = ?', [$id]);
        operationQuery($db, 'UPDATE admins SET password_hash = ?, session_version = session_version + 1 WHERE id = ?', [$hash, $id]);
        recordAuthEvent($db, 'auth_mfa_operator_reset', (string) $id);
    });
    fwrite(STDOUT, "Recovery complete. The account must enroll a new authenticator. Existing sessions were revoked.\n");
} catch (DomainException $exception) {
    fwrite(STDERR, $exception->getMessage() . PHP_EOL);
    exit(1);
} catch (RuntimeException) {
    fwrite(STDERR, "MFA recovery failed. Check schema and recovery operator permissions.\n");
    exit(1);
}
