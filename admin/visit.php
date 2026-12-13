<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';
$staff = requireStaff('operations');
require_once __DIR__ . '/../includes/layout.php';
require_once __DIR__ . '/../includes/operations.php';

$id = is_string($_GET['id'] ?? null) && preg_match('/\A[1-9][0-9]{0,19}\z/', $_GET['id']) ? $_GET['id'] : '';
$error = '';
$success = isset($_GET['updated']);
try {
    $db = connectDatabase();
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        if (!validStaffCsrf($_POST['csrf'] ?? null)) {
            authError(403, 'This form expired. Reload it and try again.');
        }
        $action = $_POST['action'] ?? null;
        if (!in_array($action, ['approve', 'reject', 'cancel', 'revoke', 'check_out'], true)) {
            authError(400, 'Use the QR scanner to verify a pass before check-in.');
        }
        changeVisit($db, $id, $action, (string) $staff['id']);
        header('Location: visit.php?id=' . $id . '&updated=1', true, 303);
        exit;
    }
} catch (DomainException $exception) {
    http_response_code(409);
    $error = $exception->getMessage();
} catch (RuntimeException) {
    staffServiceUnavailable();
}

try {
    $visit = $id === '' ? null : findVisit($db, 'id', $id);
} catch (RuntimeException) {
    staffServiceUnavailable();
}
if ($visit === null) {
    authError(404, 'Visit not found.');
}

pageStart('Visit details', 'visitors', $staff);
adminHeading('Visit details', $visit['reference_code'] ?? 'Historical visit', 'visitors.php', 'Visitor history', 'users');
?>
<section class="panel form-card">
    <?php if ($error !== ''): ?><p class="notice login-error" role="alert"><?= e($error) ?></p><?php endif; ?>
    <?php if ($success): ?><p class="notice" role="status">Visit updated.</p><?php endif; ?>
    <h2><?= e($visit['full_name']) ?></h2>
    <dl class="pass-details">
        <?php foreach ([
            'Organization' => $visit['organization'], 'Host' => $visit['host_name'], 'Purpose' => $visit['purpose'], 'Custom reason' => $visit['custom_reason'],
            'Recorded visit date' => $visit['visit_date'], 'Registered (IST)' => displayIst($visit['created_at']), 'Status' => VISIT_STATUSES[$visit['status']],
            'Approved (IST)' => displayIst($visit['approved_at']), 'Check-in (IST)' => displayIst($visit['checked_in_at']),
            'Checkout (IST)' => displayIst($visit['checked_out_at']),
            'Duration' => $visit['duration'] === null ? null : $visit['duration'] . ' minutes',
        ] as $label => $value): ?>
            <div><dt><?= e($label) ?></dt><dd><?= e($value ?? '—') ?></dd></div>
        <?php endforeach; ?>
    </dl>
    <div class="action-row">
        <?php
        $actions = [];
        if ($visit['status'] === 'pending') {
            if ($visit['approved_at'] === null) {
                $actions['approve'] = 'Approve visit';
            }
            $actions += ['reject' => 'Reject visit', 'cancel' => 'Cancel visit'];
        }
        if ($visit['qr_expires_at'] !== null && $visit['qr_revoked_at'] === null) {
            $actions['revoke'] = 'Revoke QR pass';
        }
        if ($visit['status'] === 'checked_in') {
            $actions['check_out'] = 'Confirm checkout';
        }
        ?>
        <?php foreach ($actions as $action => $label): ?>
            <form method="post" data-confirm="Confirm: <?= e($label) ?>?">
                <input type="hidden" name="csrf" value="<?= e(staffCsrfToken()) ?>">
                <button class="button secondary" name="action" value="<?= e($action) ?>"><?= e($label) ?></button>
            </form>
        <?php endforeach; ?>
        <?php if ($visit['status'] === 'pending'): ?>
            <a class="button primary" href="scanner.php">Verify and check in</a>
        <?php endif; ?>
    </div>
</section>
<?php pageEnd(true); ?>
