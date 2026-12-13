<?php
declare(strict_types=1);

function appSetting(string $name): string|false
{
    $value = getenv($name);
    if ($value !== false) {
        return $value;
    }

    static $local;
    $local ??= is_file(__DIR__ . '/local.php') ? require __DIR__ . '/local.php' : [];
    return is_array($local) && is_string($local[$name] ?? null) ? $local[$name] : false;
}

function realVisitorIntakeEnabled(): bool
{
    return appSetting('APP_REAL_VISITOR_INTAKE') === '1';
}

function appIsHttps(): bool
{
    return in_array(strtolower((string) ($_SERVER['HTTPS'] ?? '')), ['on', '1'], true)
        || (string) ($_SERVER['SERVER_PORT'] ?? '') === '443';
}
