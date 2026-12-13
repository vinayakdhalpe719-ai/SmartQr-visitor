<?php
declare(strict_types=1);
require_once __DIR__ . '/includes/registration.php';

beginStaffRequest();
$method = $_SERVER['REQUEST_METHOD'];
if ($method === 'POST' && ($_POST['action'] ?? '') === 'start_kiosk') {
    if (!validStaffCsrf($_POST['csrf'] ?? null)) {
        authError(403, 'Reload this page and try again.');
    }
    clearStaffSession();
    setReturningCookie('', time() - 3600);
    header('Location: kiosk.php', true, 303);
    exit;
}
if (isset($_SESSION['account_id']) || isset($_SESSION['mfa_pending'])) {
    if ($method !== 'GET' && $method !== 'HEAD') {
        authError(403, 'Start the shared kiosk before registering.');
    }
    pageStart('Start shared kiosk', publicNavigation: false);
    ?>
    <div class="site-container form-shell">
        <section class="panel form-card">
            <h1>Start shared kiosk</h1>
            <p>This browser has a staff sign-in in progress or an active staff session. Starting the kiosk clears it.</p>
            <form method="post">
                <input type="hidden" name="csrf" value="<?= e(staffCsrfToken()) ?>">
                <button class="button primary" name="action" value="start_kiosk">Clear staff access and start kiosk</button>
            </form>
        </section>
    </div>
    <?php
    pageEnd();
    exit;
}
if ($method === 'GET') {
    // The personal cookie is scoped to registration. A dedicated kiosk must not retain it.
    setReturningCookie('', time() - 3600);
}
registrationPage(kiosk: true);
