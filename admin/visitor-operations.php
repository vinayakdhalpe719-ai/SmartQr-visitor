<?php
declare(strict_types=1);
require_once __DIR__ . '/../includes/auth.php';
$staff = requireStaff('operations');
require_once __DIR__ . '/../includes/layout.php';
require_once __DIR__ . '/../includes/visitor-workflows.php';
require_once __DIR__ . '/../includes/visit-insights.php';

$administrator = staffCan($staff, 'organization');
$error = '';
$link = $code = null;
$passes = [];
$nonce = bin2hex(random_bytes(16));
try {
    $db = connectDatabase();
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        if (!validStaffCsrf($_POST['csrf'] ?? null)) {
            authError(403, 'Reload the form and try again.');
        }
        $action = $_POST['action'] ?? '';
        if ($action !== 'group' && !$administrator) {
            authError(403, 'Administrator access is required.');
        }
        try {
            if ($action === 'group') {
                $passes = createVisitorGroup($db, (string) $staff['id'], $_POST, $_SESSION['visit_nonce_key'] ??= bin2hex(random_bytes(32)));
            } elseif ($action === 'invite') {
                $link = issueVisitorInvitation($db, (string) $staff['id'], $_POST);
            } elseif ($action === 'cancel_invite' && is_string($_POST['id'] ?? null)) {
                cancelVisitorInvitation($db, (string) $staff['id'], $_POST['id']);
            } elseif ($action === 'anonymize') {
                anonymizeRetainedVisitors($db, (string) $staff['id']);
            } else {
                $code = manageRecurringCredential($db, (string) $staff['id'], $_POST);
            }
            if (!$passes && $link === null && $code === null) {
                header('Location: visitor-operations.php?updated=1', true, 303);
                exit;
            }
        } catch (DomainException $failure) {
            http_response_code(422);
            $error = $failure->getMessage();
        }
    } elseif (!in_array($_SERVER['REQUEST_METHOD'], ['GET', 'HEAD'], true)) {
        authError(405, 'Method not allowed.');
    }
    $directory = directoryConfigured($db);
    $options = directoryOptions($db);
    $groups = operationQuery($db, "SELECT g.name, g.scheduled_at, COUNT(v.id) AS members,
        COUNT(CASE WHEN v.status='checked_in' THEN 1 END) AS inside_count,
        COUNT(CASE WHEN v.status='checked_out' THEN 1 END) AS completed_count
        FROM visitor_groups g LEFT JOIN visits v ON v.group_id=g.id
        GROUP BY g.id, g.name, g.scheduled_at ORDER BY g.scheduled_at DESC LIMIT 25")->fetchAll();
    if ($administrator) {
        $invites = operationQuery($db, "SELECT i.id, i.full_name, i.scheduled_at, i.accepted_visit_id,
            CASE WHEN i.cancelled_at IS NOT NULL OR v.status IN ('cancelled','rejected') THEN 'Cancelled'
                 WHEN v.status='checked_out' THEN 'Completed' WHEN i.accepted_visit_id IS NOT NULL THEN 'Accepted'
                 WHEN i.expires_at <= UTC_TIMESTAMP() THEN 'Expired' ELSE 'Upcoming' END AS state,
            v.status AS visit_status
            FROM visitor_invitations i LEFT JOIN visits v ON v.id=i.accepted_visit_id
            ORDER BY i.id DESC LIMIT 50")->fetchAll();
        $credentials = operationQuery($db, 'SELECT id, full_name, organization, host_name, purpose, notes, expires_at, revoked_at,
            expires_at <= UTC_TIMESTAMP() AS expired FROM recurring_credentials ORDER BY id DESC LIMIT 50')->fetchAll();
    }
} catch (RuntimeException) {
    staffServiceUnavailable();
}

function workflowCommonFields(bool $directory, array $options): void
{
    ?>
    <?php if ($directory): ?>
        <label class="field">Host or department<select name="directory_target" required>
            <option value="">Choose an available host or department</option>
            <?php foreach ($options as $value => $label): ?>
                <option value="<?= e($value) ?>"><?= e($label) ?></option>
            <?php endforeach; ?>
        </select></label>
    <?php else: ?>
        <label class="field">Host or department<input name="host" maxlength="100" required></label>
    <?php endif; ?>
    <label class="field">Purpose<select name="purpose" required>
        <?php foreach (VISIT_PURPOSES as $purpose): ?><option><?= e($purpose) ?></option><?php endforeach; ?>
    </select></label>
    <label class="field">Reason when purpose is Other<input name="custom_reason" maxlength="160"></label>
    <?php
}

pageStart('Visitor operations', 'visitor-operations', $staff);
adminHeading('Visitor operations', 'Manage scheduled arrivals and prepare individual passes.');
?>
<?php if ($error !== ''): ?><p class="notice login-error" role="alert"><?= e($error) ?></p><?php endif; ?>
<?php if (isset($_GET['updated'])): ?><p class="notice" role="status">Changes saved.</p><?php endif; ?>
<?php if ($link !== null || $code !== null): ?>
    <section class="panel form-card">
        <h2>Share privately</h2>
        <label class="field"><?= $link !== null ? 'Visitor invitation link' : 'Recurring visitor credential' ?>
            <input readonly autocomplete="off" value="<?= e($link ?? $code) ?>">
        </label>
        <?php if ($code !== null): ?><div class="pass-qr" data-qr-url="<?= e($code) ?>"></div><?php endif; ?>
    </section>
<?php endif; ?>
<section class="panel form-card">
    <h2>Group registration</h2>
    <p>Enter one visitor name per line, up to <?= authSetting('APP_MAX_GROUP_SIZE', 20, 1, 50) ?> visitors. Each person receives a private pass.</p>
    <p><a class="text-link" href="../privacy.php">Review the visitor privacy notice</a></p>
    <form method="post" autocomplete="off">
        <input type="hidden" name="csrf" value="<?= e(staffCsrfToken()) ?>">
        <input type="hidden" name="submission" value="<?= e($nonce) ?>">
        <div class="form-grid">
            <label class="field">Group name<input name="group_name" maxlength="100" required></label>
            <?php workflowCommonFields($directory, $options); ?>
            <label class="field">Arrival (IST)<input type="datetime-local" name="arrival" required></label>
            <label class="field">Expected departure (IST)<input type="datetime-local" name="departure"></label>
            <label class="field">Visitor names<textarea name="members" rows="5" maxlength="5100" required></textarea></label>
        </div>
        <button class="button primary" name="action" value="group">Create individual passes</button>
    </form>
    <?php if ($passes): ?>
        <ul><?php foreach ($passes as $pass): ?>
            <li><a class="text-link" rel="noreferrer" href="../pass.php?ref=<?= e($pass['reference_code']) ?>#<?= e($pass['token']) ?>"><?= e($pass['full_name']) ?> · Open pass</a></li>
        <?php endforeach; ?></ul>
    <?php endif; ?>
    <?php if (!$groups): ?><p>No groups registered.</p><?php endif; ?>
    <?php foreach ($groups as $group): ?>
        <p><?= e($group['name']) ?> · <?= e(displayIst($group['scheduled_at'])) ?> · <?= (int) $group['members'] ?> registered · <?= (int) $group['inside_count'] ?> inside · <?= (int) $group['completed_count'] ?> completed</p>
    <?php endforeach; ?>
</section>
<?php if ($administrator): ?>
<section class="panel form-card">
    <h2>Visitor invitations</h2>
    <form method="post" autocomplete="off">
        <input type="hidden" name="csrf" value="<?= e(staffCsrfToken()) ?>">
        <div class="form-grid">
            <label class="field">Visitor name<input name="name" maxlength="100" required></label>
            <label class="field">Email (optional)<input name="email" type="email" maxlength="254"></label>
            <?php workflowCommonFields($directory, $options); ?>
            <label class="field">Arrival (IST)<input type="datetime-local" name="arrival" required></label>
            <label class="field">Expected departure (IST)<input type="datetime-local" name="departure" required></label>
            <label class="field">Invitation expires (IST)<input type="datetime-local" name="expiration" required></label>
            <label class="field">Instructions<input name="instructions" maxlength="500"></label>
        </div>
        <p><label><input type="checkbox" name="preapprove" value="1"> Pre-approve the visit. Reception still verifies the pass.</label></p>
        <button class="button primary" name="action" value="invite">Create invitation</button>
    </form>
    <?php if (!$invites): ?><p>No visitor invitations.</p><?php endif; ?>
    <?php foreach ($invites as $item): ?>
        <form class="filter-form" method="post">
            <input type="hidden" name="csrf" value="<?= e(staffCsrfToken()) ?>">
            <input type="hidden" name="id" value="<?= (int) $item['id'] ?>">
            <p><?= e($item['full_name']) ?> · <?= e($item['state']) ?> · <?= e(displayIst($item['scheduled_at'])) ?></p>
            <?php if ($item['state'] === 'Upcoming' || ($item['state'] === 'Accepted' && $item['visit_status'] === 'pending')): ?>
                <button class="button secondary" name="action" value="cancel_invite">Cancel invitation</button>
            <?php endif; ?>
        </form>
    <?php endforeach; ?>
</section>
<section class="panel form-card">
    <h2>Recurring visitor credentials</h2>
    <form method="post" autocomplete="off">
        <input type="hidden" name="csrf" value="<?= e(staffCsrfToken()) ?>">
        <div class="form-grid">
            <label class="field">Visitor name<input name="name" maxlength="100" required></label>
            <label class="field">Organization<input name="company" maxlength="100"></label>
            <?php workflowCommonFields($directory, $options); ?>
            <label class="field">Valid until (IST)<input type="datetime-local" name="expiration" required></label>
            <label class="field">Administrator notes<input name="notes" maxlength="500"></label>
        </div>
        <button class="button primary" name="action" value="recurring_issue">Issue credential</button>
    </form>
    <?php if (!$credentials): ?><p>No recurring credentials.</p><?php endif; ?>
    <?php foreach ($credentials as $item): ?>
        <form class="filter-form" method="post">
            <input type="hidden" name="csrf" value="<?= e(staffCsrfToken()) ?>">
            <input type="hidden" name="id" value="<?= (int) $item['id'] ?>">
            <div class="staff-details"><strong><?= e($item['full_name']) ?></strong>
                <p><?= e($item['revoked_at'] !== null ? 'Revoked' : ($item['expired'] ? 'Expired' : 'Active')) ?>
                    · <?= e($item['host_name']) ?> · <?= e($item['purpose']) ?> · <?= e(displayIst($item['expires_at'])) ?></p>
                <?php if ($item['notes'] !== ''): ?><p><?= e($item['notes'] ?? '') ?></p><?php endif; ?>
            </div>
            <label class="field">New expiry (IST)<input type="datetime-local" name="expiration"></label>
            <button class="button secondary" name="action" value="recurring_renew">Renew and replace</button>
            <button class="button secondary" name="action" value="recurring_expire">Expire now</button>
            <button class="button secondary" name="action" value="recurring_revoke">Revoke credential</button>
        </form>
    <?php endforeach; ?>
</section>
<section class="panel form-card">
    <h2>Visitor privacy retention</h2>
    <p>Apply the organization’s retention period to eligible completed records. Attendance counts and audit events remain.</p>
    <form method="post" data-confirm="Permanently anonymize eligible visitor records?">
        <input type="hidden" name="csrf" value="<?= e(staffCsrfToken()) ?>">
        <button class="button secondary" name="action" value="anonymize">Apply retention policy</button>
    </form>
</section>
<?php endif; ?>
<script src="../assets/js/vendor/qrcode.js" defer></script>
<script src="../assets/js/qr.js" defer></script>
<?php pageEnd(true); ?>
