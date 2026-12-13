<?php
declare(strict_types=1);
require_once __DIR__ . '/../includes/auth.php';
$staff = requireStaff('operations');
$usesMfa = ($_SESSION['mfa_verified'] ?? false) === true;
require_once __DIR__ . '/../includes/layout.php';
require_once __DIR__ . '/../includes/staff.php';

$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!validStaffCsrf($_POST['csrf'] ?? null)) {
        authError(403, 'Reload the form and try again.');
    }
    try {
        changeOwnPassword(connectDatabase(), (string) $staff['id'], $_POST['current'] ?? null, $_POST['password'] ?? null);
        clearStaffSession();
        header('Location: login.php', true, 303);
        exit;
    } catch (DomainException $failure) {
        http_response_code(422);
        $error = $failure->getMessage();
    } catch (RuntimeException) {
        staffServiceUnavailable();
    }
} elseif (!in_array($_SERVER['REQUEST_METHOD'], ['GET', 'HEAD'], true)) {
    authError(405, 'Method not allowed.');
}
pageStart('Account settings', 'profile', $staff);
adminHeading('Account settings', 'Changing your password signs you out on all devices.');
?>
<section class="panel form-card">
    <h2>Two-step verification</h2>
    <?php if ($usesMfa): ?>
        <p>This sign-in used two-step verification. If you lose access to your authenticator and recovery codes, contact your organization’s recovery operator.</p>
    <?php elseif (appSetting('AUTH_MFA_KEY')): ?>
        <p>To set up an authenticator, sign out and select the authenticator setup option on your next sign-in.</p>
    <?php else: ?>
        <p>Two-step verification setup is unavailable. Contact your administrator if your organization requires it.</p>
    <?php endif; ?>
</section>
<section class="panel form-card">
    <?php if ($error !== ''): ?><p class="notice login-error" role="alert"><?= e($error) ?></p><?php endif; ?>
    <form method="post">
        <input type="hidden" name="csrf" value="<?= e(staffCsrfToken()) ?>">
        <div class="form-grid">
            <label class="field">Current password<input type="password" name="current" required autocomplete="current-password"></label>
            <label class="field">New password<input type="password" name="password" minlength="12" maxlength="72" required autocomplete="new-password"></label>
        </div>
        <p>Use 12 to 72 bytes.</p>
        <button class="button primary">Change password</button>
    </form>
</section>
<?php pageEnd(true); ?>
