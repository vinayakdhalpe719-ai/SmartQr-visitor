<?php
declare(strict_types=1);

require_once __DIR__ . '/../config/settings.php';

function authSetting(string $name, int $default, int $min, int $max): int
{
    $configured = appSetting($name);
    if ($configured === false) {
        return $default;
    }

    $value = filter_var($configured, FILTER_VALIDATE_INT, [
        'options' => ['min_range' => $min, 'max_range' => $max],
    ]);
    if ($value === false) {
        throw new RuntimeException("Invalid setting: $name");
    }
    return $value;
}

function startStaffSession(): void
{
    if (session_status() === PHP_SESSION_ACTIVE) {
        return;
    }

    $secureSetting = appSetting('AUTH_COOKIE_SECURE');
    $https = appIsHttps();
    if ($secureSetting !== false && !in_array($secureSetting, ['0', '1'], true)) {
        throw new RuntimeException('Invalid setting: AUTH_COOKIE_SECURE');
    }

    $idleSeconds = authSetting('AUTH_IDLE_SECONDS', 1800, 1, 86400);
    session_name('SMARTVISITSESSID');
    session_cache_limiter('');
    session_set_cookie_params([
        'lifetime' => 0,
        'path' => '/',
        'secure' => $secureSetting === '1' || $https,
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    if (!session_start([
        'use_strict_mode' => 1,
        'use_only_cookies' => 1,
        'use_trans_sid' => 0,
        'gc_maxlifetime' => $idleSeconds,
    ])) {
        throw new RuntimeException('Session storage unavailable.');
    }
}

function clearStaffSession(): void
{
    $_SESSION = [];
    $cookie = session_get_cookie_params();
    setcookie(session_name(), '', [
        'expires' => time() - 3600,
        'path' => $cookie['path'],
        'secure' => $cookie['secure'],
        'httponly' => $cookie['httponly'],
        'samesite' => $cookie['samesite'],
    ]);
    if (!session_destroy()) {
        throw new RuntimeException('Unable to destroy session.');
    }
    unset($_COOKIE[session_name()]);
    session_id('');
}

function staffCsrfToken(): string
{
    return $_SESSION['csrf'] ??= bin2hex(random_bytes(32));
}

function validStaffCsrf(mixed $token): bool
{
    return is_string($token) && isset($_SESSION['csrf']) && hash_equals($_SESSION['csrf'], $token);
}
