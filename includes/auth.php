<?php
declare(strict_types=1);

require_once __DIR__ . '/web.php';

require_once __DIR__ . '/session.php';
require_once __DIR__ . '/../config/database.php';

// A fixed fallback hash keeps unknown-address password checks comparable to known accounts.
const UNKNOWN_ACCOUNT_HASH = '$2y$12$p8oMUL.ptA5ZggfccVfz..tub5GnQQcjoZMFnFNMJMuS/KD2ypp12';

function authError(int $status, string $message): never
{
    http_response_code($status);
    header('Content-Type: text/plain; charset=UTF-8');
    echo $message;
    exit;
}

function staffServiceUnavailable(): never
{
    error_log('SmartVisit: staff authentication or session storage unavailable.');
    authError(503, 'Staff access is temporarily unavailable. Please try again later.');
}

function beginStaffRequest(): void
{
    ini_set('display_errors', '0');
    header('Cache-Control: no-store, private');
    header('Pragma: no-cache');

    try {
        startStaffSession();
    } catch (RuntimeException) {
        staffServiceUnavailable();
    }
}

function recordAuthEvent(PDO $db, string $action, ?string $accountId = null): void
{
    $insert = $db->prepare('INSERT INTO activity_logs (admin_id, action) VALUES (?, ?)');
    $insert->execute([$accountId, $action]);
}

function recordSessionEnd(string $action, string $accountId): void
{
    try {
        recordAuthEvent(connectDatabase(), $action, $accountId);
    } catch (RuntimeException) {
        // Logout and expiration must still invalidate the session during a database outage.
        error_log('SmartVisit: unable to record staff session end.');
    }
}

function currentStaffId(): ?string
{
    if (!isset($_SESSION['account_id'], $_SESSION['last_activity'])) {
        return null;
    }
    $accountId = $_SESSION['account_id'];
    if (time() - ($_SESSION['authenticated_at'] ?? $_SESSION['last_activity']) >= 43200
        || time() - $_SESSION['last_activity'] >= authSetting('AUTH_IDLE_SECONDS', 1800, 1, 86400)) {
        clearStaffSession();
        recordSessionEnd('auth_session_expired', $accountId);
        return null;
    }
    return $accountId;
}

function currentStaff(): ?array
{
    $id = currentStaffId();
    if ($id === null) {
        return null;
    }

    $db = connectDatabase();
    $query = $db->prepare('SELECT id, display_name, role, session_version FROM admins WHERE id = ? AND is_active = 1');
    $query->execute([$id]);
    $account = $query->fetch();
    if ($account === false || (string) $account['session_version'] !== ($_SESSION['session_version'] ?? null)) {
        clearStaffSession();
        return null;
    }
    if (($_SESSION['mfa_verified'] ?? false) !== true
        && (staffMfaRequired() || staffMfaRecord($db, $id) !== null)
    ) {
        clearStaffSession();
        return null;
    }
    return $account;
}

function staffCan(array $account, string $permission): bool
{
    return match ($permission) {
        'operations' => in_array($account['role'], ['administrator', 'security_guard'], true),
        'accounts', 'reports', 'organization' => $account['role'] === 'administrator',
        default => false,
    };
}

function requireStaff(string $permission): array
{
    beginStaffRequest();

    try {
        $account = currentStaff();
    } catch (RuntimeException) {
        staffServiceUnavailable();
    }
    if ($account === null) {
        header('Location: login.php', true, 303);
        exit;
    }
    if (!staffCan($account, $permission)) {
        authError(403, 'You do not have permission to access this page.');
    }
    $_SESSION['authenticated_at'] ??= time();
    $_SESSION['last_activity'] = time();
    return $account;
}

/** Count attempts before checking passwords. The row lock serializes concurrent requests. */
function countLoginAttempt(PDO $db, string $scope = '', ?int $maximum = null, ?string $subject = null): array
{
    $limit = $maximum ?? authSetting('AUTH_LOGIN_LIMIT', 10, 1, 10000);
    $window = authSetting('AUTH_LOGIN_WINDOW_SECONDS', 900, 1, 86400);
    // Use the server's peer address, never a client-provided forwarding header.
    $packedAddress = inet_pton($_SERVER['REMOTE_ADDR'] ?? '') ?: '';
    $key = hash('sha256', $scope . ($subject ?? $packedAddress), true);

    // Discard a bounded batch of old records occasionally.
    if (random_int(1, 100) === 1) {
        $db->exec('DELETE FROM login_rate_limits WHERE expires_at <= UNIX_TIMESTAMP()
            ORDER BY expires_at LIMIT 100');
    }

    $db->beginTransaction();
    try {
        $increment = $db->prepare('INSERT INTO login_rate_limits (client_key, attempts, expires_at)
            VALUES (?, 1, UNIX_TIMESTAMP() + ?)
            ON DUPLICATE KEY UPDATE
                attempts = IF(expires_at <= UNIX_TIMESTAMP(), 1, LEAST(attempts + 1, 4294967295)),
                expires_at = IF(expires_at <= UNIX_TIMESTAMP(), UNIX_TIMESTAMP() + ?, expires_at)');
        $increment->execute([$key, $window, $window]);
        $query = $db->prepare('SELECT attempts, GREATEST(expires_at, UNIX_TIMESTAMP()) - UNIX_TIMESTAMP() AS retry_after
            FROM login_rate_limits WHERE client_key = ?');
        $query->execute([$key]);
        $row = $query->fetch();
        $db->commit();
    } catch (PDOException $exception) {
        if ($db->inTransaction()) {
            $db->rollBack();
        }
        throw $exception;
    }

    return [
        'blocked' => $row['attempts'] > $limit,
        'first_block' => $row['attempts'] === $limit + 1,
        'retry_after' => max(1, (int) $row['retry_after']),
    ];
}

function verifyStaffCredentials(PDO $db, mixed $email, mixed $password): ?array
{
    if (!is_string($email) || strlen($email) > 254 || !filter_var(trim($email), FILTER_VALIDATE_EMAIL)
        || !is_string($password) || strlen($password) < 1 || strlen($password) > 72
        || str_contains($password, "\0")
    ) {
        return null;
    }

    $query = $db->prepare('SELECT id, password_hash, role, session_version FROM admins WHERE email = ? AND is_active = 1');
    $query->execute([strtolower(trim($email))]);
    $account = $query->fetch() ?: null;
    if (!password_verify($password, $account['password_hash'] ?? UNKNOWN_ACCOUNT_HASH)
        || $account === null || !staffCan($account, 'operations')
    ) {
        return null;
    }
    return $account;
}

function signInStaff(PDO $db, string $accountId, string $sessionVersion, bool $mfaVerified = false): void
{
    if (!session_regenerate_id(true)) {
        throw new RuntimeException('Unable to regenerate session.');
    }
    recordAuthEvent($db, 'auth_login_success', $accountId);
    $_SESSION = ['account_id' => $accountId, 'session_version' => $sessionVersion, 'last_activity' => time(),
        'authenticated_at' => time(), 'mfa_verified' => $mfaVerified];
}

require_once __DIR__ . '/mfa.php';

function redirectStaffHome(array $account): never
{
    header('Location: ' . ($account['role'] === 'security_guard' ? 'scanner.php' : 'dashboard.php'), true, 303);
    exit;
}
