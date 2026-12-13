<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';

beginStaffRequest();
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Allow: POST');
    authError(405, 'Method not allowed.');
}
if (!validStaffCsrf($_POST['csrf'] ?? null)) {
    authError(403, 'This form has expired. Reload the page and try again.');
}

try {
    $accountId = currentStaffId();
    if (session_status() === PHP_SESSION_ACTIVE) {
        clearStaffSession();
    }
    if ($accountId !== null) {
        recordSessionEnd('auth_logout', $accountId);
    }
} catch (RuntimeException) {
    staffServiceUnavailable();
}

header('Location: login.php', true, 303);
exit;
