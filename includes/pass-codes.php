<?php
declare(strict_types=1);

class PassCodeConfigurationError extends RuntimeException {}
class PassCodeIssuanceError extends RuntimeException {}

function passCodesEnabled(): bool
{
    $key = appSetting('APP_PASS_CODE_KEY');
    return $key !== false && $key !== '';
}

function passCodeKey(string $purpose): string
{
    $secret = appSetting('APP_PASS_CODE_KEY');
    if (!is_string($secret) || !preg_match('/\A[0-9a-f]{64}\z/i', $secret)) {
        throw new PassCodeConfigurationError('Pass code key unavailable.');
    }
    return hash_hmac('sha256', $purpose, hex2bin($secret), true);
}

function validatePassCodeConfiguration(): void
{
    passCodeKey('pass-code-lookup-v1');
    if (!function_exists('openssl_encrypt') || !function_exists('openssl_decrypt')
        || !function_exists('openssl_get_cipher_methods')
        || !in_array('aes-256-gcm', openssl_get_cipher_methods(), true)
    ) {
        throw new PassCodeConfigurationError('OpenSSL AES-256-GCM is required for pass codes.');
    }
}

function validPassCode(string $code): bool
{
    return preg_match('/\A[0-9]{8}\z/', $code) === 1;
}

function passCodeDigits(int $number): string
{
    return sprintf('%08d', $number);
}

function passCodeDigest(string $code): string
{
    return hash_hmac('sha256', $code, passCodeKey('pass-code-lookup-v1'), true);
}

function reservePassCode(PDO $db, string $visitId, string $expires, string $code): bool
{
    if (!function_exists('openssl_encrypt')) {
        throw new PassCodeConfigurationError('OpenSSL is required for pass codes.');
    }
    $iv = random_bytes(12);
    $encrypted = openssl_encrypt($code, 'aes-256-gcm', passCodeKey('pass-code-display-v1'),
        OPENSSL_RAW_DATA, $iv, $tag, $visitId, 16);
    if ($encrypted === false) {
        throw new PassCodeIssuanceError('Pass code encryption failed.');
    }

    try {
        operationQuery($db, 'INSERT INTO visit_pass_codes (code_digest, visit_id, sealed_code, expires_at)
            VALUES (?, ?, ?, ?)', [passCodeDigest($code), $visitId, $iv . $tag . $encrypted, $expires]);
        return true;
    } catch (PDOException $error) {
        if ((int) ($error->errorInfo[1] ?? 0) !== 1062) {
            throw $error;
        }
        return false;
    }
}

function issuePassCode(PDO $db, string $visitId, DateTimeImmutable $now, string $passExpiry): void
{
    $expires = min(utcSql($now->modify('+15 minutes')), $passExpiry);
    for ($attempt = 0; $attempt < 8; $attempt++) {
        if (reservePassCode($db, $visitId, $expires, passCodeDigits(random_int(0, 99999999)))) {
            return;
        }
    }
    throw new PassCodeIssuanceError('Could not reserve a pass code.');
}

// Retrieve short codes only using the original high-entropy capability.
function passCodeForCredential(PDO $db, string $token): ?string
{
    return passCodeDetails($db, $token)['value'] ?? null;
}

function passCodeDetails(PDO $db, string $token): ?array
{
    if (!passCodesEnabled() || !validVisitToken($token) || !function_exists('openssl_decrypt')) {
        return null;
    }
    $row = operationQuery($db, "SELECT c.sealed_code, c.visit_id, c.expires_at FROM visit_pass_codes c
        JOIN visits v ON v.id = c.visit_id WHERE v.qr_token_hash = ?
        AND c.expires_at > UTC_TIMESTAMP() AND v.qr_expires_at > UTC_TIMESTAMP()
        AND v.qr_revoked_at IS NULL AND v.status IN ('pending', 'checked_in')",
        [hash('sha256', $token, true)])->fetch();
    if (!$row) {
        return null;
    }
    $sealed = $row['sealed_code'];
    $code = openssl_decrypt(substr($sealed, 28), 'aes-256-gcm', passCodeKey('pass-code-display-v1'),
        OPENSSL_RAW_DATA, substr($sealed, 0, 12), substr($sealed, 12, 16), (string) $row['visit_id']);
    return $code === false ? null : [
        'value' => $code,
        'expires' => displayIst($row['expires_at']),
        'expiry_epoch' => utcInstant($row['expires_at'])->getTimestamp(),
    ];
}

function consumePassCodeAttempt(PDO $db, string $account): bool
{
    $limits = ['staff:' . $account => 10, 'global' => 24];
    return operationTransaction($db, static function () use ($db, $limits): bool {
        foreach ($limits as $scope => $limit) {
            // Namespaced buckets reuse the existing table without changing login limits.
            $key = hash('sha256', 'smartvisit:scanner-pass-code:' . $scope, true);
            operationQuery($db, 'INSERT INTO login_rate_limits (client_key, attempts, expires_at)
                VALUES (?, 1, UNIX_TIMESTAMP() + 60) ON DUPLICATE KEY UPDATE
                attempts = IF(expires_at <= UNIX_TIMESTAMP(), 1, LEAST(attempts + 1, 4294967295)),
                expires_at = IF(expires_at <= UNIX_TIMESTAMP(), UNIX_TIMESTAMP() + 60, expires_at)', [$key]);
            $attempts = operationQuery($db, 'SELECT attempts FROM login_rate_limits WHERE client_key = ?', [$key])
                ->fetchColumn();
            if ((int) $attempts > $limit) {
                return false;
            }
        }
        return true;
    });
}
