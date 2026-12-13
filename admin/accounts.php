<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';
$staff = requireStaff('accounts');
require_once __DIR__ . '/../includes/layout.php';
require_once __DIR__ . '/../includes/invitations.php';

$error = '';
$link = null;
try {
    $db = connectDatabase();
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        if (!validStaffCsrf($_POST['csrf'] ?? null)) {
            authError(403, 'This form expired. Reload it and try again.');
        }
        try {
            $actor = (string) $staff['id'];
            $action = $_POST['action'] ?? null;
            if (in_array($action, ['invite', 'reset_invite'], true)) {
                $link = issueStaffInvitation($db, $actor, $_POST);
            } else {
                if ($action === 'revoke_invite') {
                    revokeStaffInvitation($db, $actor, $_POST['id'] ?? null);
                } else {
                    changeStaffAccount($db, $actor, $_POST);
                }
                header('Location: accounts.php?updated=1', true, 303);
                exit;
            }
        } catch (DomainException $exception) {
            $error = $exception->getMessage();
            http_response_code(422);
        }
    } elseif (!in_array($_SERVER['REQUEST_METHOD'], ['GET', 'HEAD'], true)) {
        authError(405, 'Method not allowed.');
    }
    $invitations = operationQuery($db, "SELECT id, kind, email, role, expires_at,
        CASE WHEN accepted_at IS NOT NULL THEN 'Accepted' WHEN revoked_at IS NOT NULL THEN 'Revoked'
             WHEN expires_at <= UTC_TIMESTAMP() THEN 'Expired' ELSE 'Pending' END AS state
        FROM staff_invitations ORDER BY id DESC LIMIT 100")->fetchAll();
    $accounts = operationQuery($db, 'SELECT id, display_name, email, role, is_active FROM admins ORDER BY display_name, id')->fetchAll();
} catch (RuntimeException) {
    staffServiceUnavailable();
}

pageStart('Staff accounts', 'accounts', $staff);
adminHeading('Staff accounts', 'Invite staff and manage account access.');
?>
<?php if ($error !== ''): ?><p class="notice login-error feedback" role="alert"><?= e($error) ?></p><?php endif; ?>
<?php if (isset($_GET['updated'])): ?><p class="notice feedback" role="status">Account updated.</p><?php endif; ?>
<section class="panel form-card">
    <h2>Invite a staff member</h2>
    <p>Invitations expire after 24 hours. Issue a new invitation to the same email to replace a pending link.</p>
    <?php if ($link !== null): ?>
        <p role="status">Link created. Share it privately with the intended recipient. SmartVisit does not send email.</p>
        <label class="field">One-time invitation link<input readonly autocomplete="off" value="<?= e($link) ?>"></label>
    <?php endif; ?>
    <form method="post">
        <input type="hidden" name="csrf" value="<?= e(staffCsrfToken()) ?>">
        <div class="form-grid">
            <label class="field">Display name<input name="name" maxlength="100" required></label>
            <label class="field">Email<input type="email" name="email" maxlength="254" required></label>
            <label class="field">Role<select name="role"><option value="security_guard">Security guard</option><option value="administrator">Administrator</option></select></label>
        </div>
        <button type="submit" class="button primary" name="action" value="invite">Create invitation</button>
    </form>
</section>
<section class="panel form-card">
    <h2>Existing accounts</h2>
    <?php foreach ($accounts as $account): ?>
        <form class="filter-form" method="post" data-confirm="Change this staff account’s access?">
            <input type="hidden" name="csrf" value="<?= e(staffCsrfToken()) ?>">
            <input type="hidden" name="id" value="<?= (int) $account['id'] ?>">
            <div class="staff-details"><?= e($account['email']) ?>
                <label class="field">Display name<input name="name" maxlength="100" required value="<?= e($account['display_name']) ?>"></label>
            </div>
            <label class="field">Role<select name="role">
                <?php foreach (STAFF_ROLES as $value => $label): ?>
                    <option value="<?= e($value) ?>" <?= $account['role'] === $value ? 'selected' : '' ?>><?= e($label) ?></option>
                <?php endforeach; ?>
            </select></label>
            <label class="field">Access<select name="active">
                <option value="1" <?= $account['is_active'] ? 'selected' : '' ?>>Active</option>
                <option value="0" <?= $account['is_active'] ? '' : 'selected' ?>>Inactive</option>
            </select></label>
            <button class="button secondary" type="submit" name="action" value="update">Save access</button>
            <button class="button secondary" name="action" value="revoke_sessions" type="submit">Revoke sessions</button>
            <?php if ($account['is_active'] && (string) $account['id'] !== (string) $staff['id']): ?>
                <button class="button secondary" name="action" value="reset_invite" type="submit">Create reset link</button>
            <?php endif; ?>
        </form>
    <?php endforeach; ?>
</section>
<section class="panel form-card">
    <h2>Recent invitations</h2>
    <?php if (!$invitations): ?><p>No staff invitations yet.</p><?php endif; ?>
    <?php foreach ($invitations as $invitation): ?>
        <form method="post" class="filter-form" data-confirm="Revoke this invitation?">
            <input type="hidden" name="csrf" value="<?= e(staffCsrfToken()) ?>">
            <input type="hidden" name="id" value="<?= (int) $invitation['id'] ?>">
            <div class="staff-details"><strong><?= e($invitation['email']) ?></strong>
                <p><?= e($invitation['kind'] === 'reset' ? 'Password reset' : STAFF_ROLES[$invitation['role']]) ?>
                    · <?= e($invitation['state']) ?> · <?= e(displayIst($invitation['expires_at'])) ?></p></div>
            <?php if ($invitation['state'] === 'Pending'): ?>
                <button class="button secondary" name="action" value="revoke_invite">Revoke invitation</button>
            <?php endif; ?>
        </form>
    <?php endforeach; ?>
</section>
<?php pageEnd(true); ?>
