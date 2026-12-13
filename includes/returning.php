<?php
declare(strict_types=1);

const RETURNING_COOKIE = 'SMARTVISIT_RETURNING';

function returningDeviceAllowed(): bool
{
    return appIsHttps() || in_array($_SERVER['SERVER_NAME'] ?? '', ['localhost', '127.0.0.1', '::1'], true);
}

function returningVisitor(PDO $db): array
{
    $token = $_COOKIE[RETURNING_COOKIE] ?? null;
    if (!returningDeviceAllowed() || !validVisitToken($token)) {
        return [];
    }
    return operationQuery($db, 'SELECT p.full_name AS name, p.organization AS company, d.contact_email AS email
        FROM returning_devices d JOIN visitors p ON p.id=d.visitor_id
        WHERE d.token_hash=? AND d.expires_at > UTC_TIMESTAMP()', [hash('sha256', $token, true)])->fetch() ?: [];
}

function setReturningCookie(string $token, int $expiry): void
{
    setcookie(RETURNING_COOKIE, $token, [
        'expires' => $expiry, 'path' => '/register.php', 'secure' => true, 'httponly' => true, 'samesite' => 'Lax',
    ]);
}

function forgetReturningDevice(PDO $db): void
{
    $token = $_COOKIE[RETURNING_COOKIE] ?? null;
    if (validVisitToken($token)) {
        operationQuery($db, 'DELETE FROM returning_devices WHERE token_hash=?', [hash('sha256', $token, true)]);
    }
    setReturningCookie('', time() - 3600);
}

function rememberReturningDevice(PDO $db, string $reference): void
{
    if (!returningDeviceAllowed()) {
        return;
    }
    $old = $_COOKIE[RETURNING_COOKIE] ?? null;
    $token = bin2hex(random_bytes(32));
    operationTransaction($db, function () use ($db, $old, $token, $reference): void {
        $db->exec('DELETE FROM returning_devices WHERE expires_at <= UTC_TIMESTAMP() ORDER BY expires_at LIMIT 100');
        if (validVisitToken($old)) {
            operationQuery($db, 'DELETE FROM returning_devices WHERE token_hash=?', [hash('sha256', $old, true)]);
        }
        operationQuery($db, 'INSERT INTO returning_devices (token_hash, visitor_id, contact_email, expires_at)
            SELECT ?, visitor_id, contact_email, UTC_TIMESTAMP() + INTERVAL 30 DAY FROM visits WHERE reference_code=?',
            [hash('sha256', $token, true), $reference]);
    });
    setReturningCookie($token, time() + 30 * 86400);
}
