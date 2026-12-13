<?php
declare(strict_types=1);

function staffMfaRequired(): bool
{
    return authSetting('AUTH_MFA_REQUIRED', 0, 0, 1) === 1;
}

function staffMfaKey(): string
{
    $hex = appSetting('AUTH_MFA_KEY');
    if (!is_string($hex) || !preg_match('/\A[0-9a-fA-F]{64}\z/', $hex) || !extension_loaded('openssl')) {
        throw new RuntimeException('Staff MFA configuration unavailable.');
    }
    return hex2bin($hex);
}

function staffMfaRecord(PDO $db, string $id, bool $lock = false): ?array
{
    $query = $db->prepare('SELECT sealed_secret, last_step FROM staff_mfa WHERE admin_id = ?' . ($lock ? ' FOR UPDATE' : ''));
    $query->execute([$id]);
    return $query->fetch() ?: null;
}

function staffMfaSeal(string $secret, string $id): string
{
    $nonce = random_bytes(12);
    $encrypted = openssl_encrypt($secret, 'aes-256-gcm', staffMfaKey(), OPENSSL_RAW_DATA, $nonce, $tag, 'smartvisit-mfa:' . $id);
    if ($encrypted === false) {
        throw new RuntimeException('MFA encryption unavailable.');
    }
    return $nonce . $tag . $encrypted;
}

function staffMfaOpen(string $sealed, string $id): string
{
    $secret = openssl_decrypt(substr($sealed, 28), 'aes-256-gcm', staffMfaKey(), OPENSSL_RAW_DATA,
        substr($sealed, 0, 12), substr($sealed, 12, 16), 'smartvisit-mfa:' . $id);
    if ($secret === false || strlen($secret) !== 20) {
        throw new RuntimeException('MFA credential unavailable.');
    }
    return $secret;
}

function staffMfaSetupKey(string $secret): string
{
    $alphabet = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';
    $bits = '';
    foreach (str_split($secret) as $byte) {
        $bits .= str_pad(decbin(ord($byte)), 8, '0', STR_PAD_LEFT);
    }
    $key = '';
    foreach (str_split($bits, 5) as $group) {
        $key .= $alphabet[bindec($group)];
    }
    return $key;
}

function staffMfaStep(string $secret, mixed $input, int $after = -1, ?int $now = null): ?int
{
    if (!is_string($input) || !preg_match('/\A[0-9]{6}\z/', trim($input))) {
        return null;
    }
    $current = intdiv($now ?? time(), 30);
    foreach ([$current - 1, $current, $current + 1] as $step) {
        $digest = hash_hmac('sha1', pack('J', $step), $secret, true);
        $offset = ord($digest[19]) & 15;
        $value = (unpack('N', substr($digest, $offset, 4))[1] & 0x7fffffff) % 1000000;
        if ($step > $after && hash_equals(sprintf('%06d', $value), trim($input))) {
            return $step;
        }
    }
    return null;
}

function staffMfaDigest(string $id, string $code): string
{
    return hash_hmac('sha256', 'recovery:' . $id . ':' . $code, staffMfaKey(), true);
}

function staffMfaLimit(PDO $db, string $id): int
{
    $peer = countLoginAttempt($db, 'mfa-peer:', authSetting('AUTH_MFA_PEER_LIMIT', 30, 1, 10000));
    $account = countLoginAttempt($db, 'mfa-account:', authSetting('AUTH_MFA_ACCOUNT_LIMIT', 8, 1, 10000), $id);
    if ($peer['first_block'] || $account['first_block']) {
        recordAuthEvent($db, 'auth_mfa_rate_limited', $id);
    }
    return max($peer['blocked'] ? $peer['retry_after'] : 0, $account['blocked'] ? $account['retry_after'] : 0);
}

function staffMfaPending(array $account, bool $enroll): void
{
    if (!session_regenerate_id(true)) {
        throw new RuntimeException('Unable to regenerate session.');
    }
    $_SESSION = ['mfa_pending' => [
        'id' => (string) $account['id'], 'version' => (string) $account['session_version'],
        'expires' => time() + 300, 'secret' => $enroll ? bin2hex(random_bytes(20)) : null,
    ]];
}

function staffMfaComplete(PDO $db, array $pending, mixed $input): ?array
{
    if ($pending['expires'] <= time()) {
        return null;
    }
    require_once __DIR__ . '/operations.php';
    return operationTransaction($db, function () use ($db, $pending, $input): ?array {
        $id = $pending['id'];
        $query = $db->prepare('SELECT id, session_version, role FROM admins WHERE id = ? AND is_active = 1 FOR UPDATE');
        $query->execute([$id]);
        $account = $query->fetch();
        if (!$account || (string) $account['session_version'] !== $pending['version']
            || !staffCan($account, 'operations')) {
            return null;
        }
        $record = staffMfaRecord($db, $id, true);
        $codes = [];
        $enroll = $pending['secret'] !== null;
        if ($enroll && ($record['sealed_secret'] ?? null) === null) {
            $secret = hex2bin($pending['secret']);
            $step = staffMfaStep($secret, $input);
            if ($step === null) {
                return null;
            }
            $query = $db->prepare('INSERT INTO staff_mfa (admin_id, sealed_secret, last_step) VALUES (?, ?, ?)
                ON DUPLICATE KEY UPDATE sealed_secret = VALUES(sealed_secret), last_step = VALUES(last_step)');
            $query->execute([$id, staffMfaSeal($secret, $id), $step]);
            $insert = $db->prepare('INSERT INTO staff_mfa_recovery (admin_id, digest) VALUES (?, ?)');
            for ($i = 0; $i < 8; $i++) {
                $code = strtoupper(bin2hex(random_bytes(10)));
                $insert->execute([$id, staffMfaDigest($id, $code)]);
                $codes[] = implode('-', str_split($code, 5));
            }
            $db->prepare('UPDATE admins SET session_version = session_version + 1 WHERE id = ?')->execute([$id]);
            $account['session_version'] = (string) ((int) $account['session_version'] + 1);
            recordAuthEvent($db, 'auth_mfa_enrolled', $id);
        } elseif (!$enroll && $record !== null && $record['sealed_secret'] !== null) {
            $step = staffMfaStep(staffMfaOpen($record['sealed_secret'], $id), $input, (int) $record['last_step']);
            if ($step !== null) {
                $db->prepare('UPDATE staff_mfa SET last_step = ? WHERE admin_id = ?')->execute([$step, $id]);
            } else {
                $code = is_string($input) && strlen($input) <= 23 ? strtoupper(str_replace('-', '', trim($input))) : '';
                if (!preg_match('/\A[0-9A-F]{20}\z/', $code)) {
                    return null;
                }
                $query = $db->prepare('DELETE FROM staff_mfa_recovery WHERE admin_id = ? AND digest = ?');
                $query->execute([$id, staffMfaDigest($id, $code)]);
                if ($query->rowCount() !== 1) {
                    return null;
                }
                recordAuthEvent($db, 'auth_mfa_recovery_used', $id);
            }
        } else {
            return null;
        }
        return [$account, $codes];
    });
}
