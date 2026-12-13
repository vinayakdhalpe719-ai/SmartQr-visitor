<?php
declare(strict_types=1);
if (PHP_SAPI === 'cli') {
    return;
}

ini_set('display_errors', '0');
set_exception_handler(static function (Throwable $error): void {
    error_log('SmartVisit: unexpected request failure (' . get_class($error) . ').');
    if (!headers_sent()) {
        http_response_code(503);
        header('Cache-Control: no-store');
        header('Content-Type: text/plain; charset=UTF-8');
    }
    echo 'SmartVisit is temporarily unavailable. Please try again later.';
});
require_once __DIR__ . '/../config/settings.php';
header_remove('X-Powered-By');
header("Content-Security-Policy: default-src 'self'; img-src 'self' data:; media-src 'self' blob:; object-src 'none'; base-uri 'none'; frame-ancestors 'self'; form-action 'self'");
header('Referrer-Policy: no-referrer');
header('X-Content-Type-Options: nosniff');
header('Permissions-Policy: camera=(self), microphone=(), geolocation=()');

if (appSetting('APP_REQUIRE_HTTPS') === '1' && !appIsHttps()) {
    http_response_code(403);
    header('Content-Type: text/plain; charset=UTF-8');
    echo 'SmartVisit requires HTTPS.';
    exit;
}
