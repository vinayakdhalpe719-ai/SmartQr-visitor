<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/layout.php';
require_once __DIR__ . '/includes/invitations.php';

beginStaffRequest();
$error = '';
$accepted = false;
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!validStaffCsrf($_POST['csrf'] ?? null)) {
        authError(403, 'Reload the form and try again.');
    }
    try {
        $db = connectDatabase();
        if (countLoginAttempt($db, 'staff-invitation:')['blocked']) {
            http_response_code(429);
            $error = 'Too many attempts. Try again later.';
        } else {
            $accepted = consumeStaffInvitation($db, $_POST['token'] ?? null, $_POST['password'] ?? null);
            if (!$accepted) {
                http_response_code(422);
                $error = 'Unable to use this invitation. Check the link and password requirements or contact your administrator.';
            }
        }
    } catch (RuntimeException) {
        staffServiceUnavailable();
    }
} elseif (!in_array($_SERVER['REQUEST_METHOD'], ['GET', 'HEAD'], true)) {
    authError(405, 'Method not allowed.');
}
pageStart('Staff invitation', publicNavigation: false);
?>
<section class="site-container form-shell">
    <div class="panel form-card">
        <h1>Staff invitation</h1>
        <?php if ($accepted): ?>
            <p role="status">Password saved. <a class="text-link" href="admin/login.php">Sign in to SmartVisit</a>.</p>
        <?php else: ?>
            <?php if ($error !== ''): ?><p class="notice login-error" role="alert"><?= e($error) ?></p><?php endif; ?>
            <form method="post" action="staff-access.php">
                <input type="hidden" name="csrf" value="<?= e(staffCsrfToken()) ?>">
                <label class="field" data-invitation-field>Invitation code
                    <input name="token" data-invitation-token required minlength="64" maxlength="64" autocomplete="off" spellcheck="false">
                </label>
                <label class="field">New password
                    <input type="password" name="password" minlength="12" maxlength="72" required autocomplete="new-password">
                </label>
                <p>Use 12 to 72 bytes. Your administrator assigns the email address and role.</p>
                <button class="button primary" type="submit">Save password</button>
            </form>
        <?php endif; ?>
    </div>
</section>
<script src="assets/js/staff-access.js" defer></script>
<?php pageEnd(); ?>
