<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/web.php';

$path = rawurldecode(explode('?', $_SERVER['REQUEST_URI'], 2)[0]);
$pages = [
    '/' => '/index.php', '/index.php' => '/index.php', '/register.php' => '/register.php',
    '/pass.php' => '/pass.php', '/privacy.php' => '/privacy.php', '/health.php' => '/health.php',
    '/admin/login.php' => '/admin/login.php', '/admin/logout.php' => '/admin/logout.php',
    '/admin/dashboard.php' => '/admin/dashboard.php', '/admin/visitors.php' => '/admin/visitors.php',
    '/admin/scanner.php' => '/admin/scanner.php', '/admin/reports.php' => '/admin/reports.php',
    '/admin/accounts.php' => '/admin/accounts.php', '/admin/visit.php' => '/admin/visit.php',
    '/admin/register.php' => '/admin/register.php', '/admin/entrance.php' => '/admin/entrance.php',
    '/kiosk.php' => '/kiosk.php', '/invitation.php' => '/invitation.php',
    '/admin/visitor-operations.php' => '/admin/visitor-operations.php', '/admin/overdue.php' => '/admin/overdue.php',
    '/staff-access.php' => '/staff-access.php', '/admin/profile.php' => '/admin/profile.php',
    '/admin/organization.php' => '/admin/organization.php', '/admin/departments.php' => '/admin/departments.php',
    '/admin/activity.php' => '/admin/activity.php',
];

if (isset($pages[$path]) && is_file(__DIR__ . $pages[$path])) {
    require __DIR__ . $pages[$path];
    return true;
}

if (preg_match('~^/assets/(?:fonts/(?:space-grotesk|manrope|ibm-plex-mono)\.woff2|css/[a-zA-Z0-9.-]+\.css|js/(?:vendor/)?[a-zA-Z0-9.-]+\.js|img/[a-zA-Z0-9.-]+\.(?:svg|png|webp))$~D', $path)
    && is_file(__DIR__ . $path) && !is_link(__DIR__ . $path)
) {
    return false;
}

http_response_code(404);
header('Content-Type: text/plain; charset=UTF-8');
echo 'Page not found.';
