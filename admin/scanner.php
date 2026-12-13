<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';
$staff = requireStaff('operations');
require_once __DIR__ . '/../includes/layout.php';
require_once __DIR__ . '/../includes/scanner.php';

$method = $_SERVER['REQUEST_METHOD'];
if (!in_array($method, ['GET', 'HEAD', 'POST'], true)) {
    header('Allow: GET, HEAD, POST');
    authError(405, 'Method not allowed.');
}
if ($method === 'POST' && !validStaffCsrf($_POST['csrf'] ?? null)) {
    authError(403, 'This form expired. Reload it and try again.');
}

$message = '';
$visit = $review = null;
$status = 200;
try {
    $db = connectDatabase();
    if ($method === 'POST') {
        [$status, $message, $visit, $review] = scannerRequest($db, $staff, $_POST);
    }
    $metrics = scannerMetrics($db);
    $activity = scannerActivity($db);
} catch (RuntimeException $error) {
    if ($error instanceof PDOException) {
        error_log("SmartVisit scanner database error: " . (int) ($error->errorInfo[1] ?? 0));
    }
    staffServiceUnavailable();
}
http_response_code($status);
$csrf = staffCsrfToken();
$shortCodes = passCodesEnabled();
pageStart('Security workspace', 'scanner', $staff, 'scanner.css');
?>
<section class="security-workspace" data-workspace>
    <header class="workspace-header">
        <div><p class="station-label">Reception · IST</p><h1>Security workspace</h1></div>
        <a class="button secondary" href="register.php"><?= icon('users') ?> Register walk-in</a>
    </header>

    <dl class="station-metrics" data-metrics aria-label="Reception counters">
        <div><dt>Currently inside</dt><dd><?= (int) $metrics['occupancy'] ?></dd></div>
        <div><dt>Entries today</dt><dd><?= (int) $metrics['entries'] ?></dd></div>
        <div><dt>Awaiting entry</dt><dd><?= (int) $metrics['awaiting'] ?></dd></div>
    </dl>

    <div class="station-grid">
        <section class="station-capture" aria-labelledby="scan-heading">
            <h2 id="scan-heading">Scan a visitor pass</h2>
            <div class="station-viewfinder">
                <video data-scanner-video playsinline muted hidden aria-label="QR scanner camera preview"></video>
                <div class="station-reticle" aria-hidden="true"><?= icon('scan') ?></div>
            </div>
            <p data-camera-status role="status">Camera off. Start it to scan or verify a pass manually.</p>
            <div class="station-camera-controls">
                <button class="button secondary" type="button" data-camera-toggle><?= icon('camera') ?> <span data-camera-label>Start camera</span></button>
                <label class="field" data-camera-choice hidden>Camera<select data-camera-select aria-label="Camera device"></select></label>
            </div>
            <form class="station-manual" data-verify method="post" action="scanner.php">
                <input type="hidden" name="csrf" value="<?= e($csrf) ?>">
                <h3>Manual verification</h3>
                <p id="station-code-help"><?= $shortCodes
                    ? 'Enter the 8-digit code, including any leading zeroes, or type or paste the full QR credential.'
                    : 'Enter the full QR credential. You can also start the camera and scan the original QR.' ?></p>
                <?php if ($shortCodes): ?>
                    <button class="button secondary station-keyboard" type="button" data-keyboard
                        aria-pressed="false" aria-controls="station-code" hidden>Full credential keyboard</button>
                <?php endif; ?>
                <div class="station-manual-row">
                    <label class="field" for="station-code"><?= $shortCodes ? 'Pass code' : 'Full QR credential' ?>
                        <input id="station-code" type="text" name="code" maxlength="66" required
                            autocomplete="off" autocapitalize="none" spellcheck="false" aria-describedby="station-code-help">
                    </label>
                    <button class="button secondary" name="action" value="verify" type="submit">Verify pass</button>
                </div>
            </form>
        </section>

        <section class="station-review" aria-labelledby="review-heading">
            <h2 id="review-heading">Visit review</h2>
            <div class="station-announcement" data-feedback tabindex="-1" role="status" aria-atomic="true"></div>
            <button class="button secondary" type="button" data-recover hidden>Check current state</button>
            <div data-result>
                <?php if ($message !== ''): ?>
                    <p class="station-result<?= $status >= 400 ? ' station-error' : '' ?>" data-result-message tabindex="-1"><?= icon($status >= 400 || ($visit === null && $message !== 'Ready for the next visitor.') ? 'alert' : 'check') ?> <?= e($message) ?></p>
                <?php endif; ?>
                <?php if (in_array($status, [404, 422, 429], true)): ?>
                    <p>Try the original QR or enter its full credential below the camera.</p>
                <?php elseif ($visit === null && $message === ''): ?>
                    <p>Scan the QR or verify the pass manually. Review the visit before confirming any action.</p>
                <?php endif; ?>
                <?php if ($visit !== null): ?>
                    <h3><?= e($visit['full_name']) ?></h3>
                    <p class="station-state"><?= ($review['recurring_pending'] ?? false) ? 'Recurring visitor · Identity review' : e($visit['status'] === 'pending'
                        ? ($visit['approved_at'] === null ? 'Approval required' : 'Approved · awaiting entry')
                        : VISIT_STATUSES[$visit['status']]) ?></p>
                    <dl class="station-details">
                        <?php foreach ([
                            'Organization' => $visit['organization'], 'Host' => $visit['host_name'],
                            'Purpose' => $visit['purpose'], 'Custom reason' => $visit['custom_reason'] ?? null,
                            'Scheduled arrival' => displayIst($visit['scheduled_at'] ?? null),
                            'Expected departure' => displayIst($visit['expected_departure_at'] ?? null),
                            'Registered' => displayIst($visit['created_at'] ?? null), 'Approved' => displayIst($visit['approved_at'] ?? null),
                            'Checked in' => displayIst($visit['checked_in_at'] ?? null), 'Checked out' => displayIst($visit['checked_out_at'] ?? null),
                            'Duration' => ($visit['duration'] ?? null) === null ? null : $visit['duration'] . ' min',
                        ] as $label => $value): ?>
                            <?php if ($value !== null && $value !== ''): ?>
                                <div><dt><?= e($label) ?></dt><dd><?= e($value) ?></dd></div>
                            <?php endif; ?>
                        <?php endforeach; ?>
                    </dl>
                    <?php if (isset($visit['id'])): ?>
                        <a class="text-link" href="visit.php?id=<?= (int) $visit['id'] ?>">Open visit details</a>
                    <?php endif; ?>
                    <form class="station-actions" data-review method="post" action="scanner.php">
                        <input type="hidden" name="csrf" value="<?= e($csrf) ?>">
                        <input type="hidden" name="context" value="<?= e($review['context']) ?>">
                        <?php if ($review['ticket'] !== null): ?>
                            <?php $action = $review['ticket']['action']; ?>
                            <input type="hidden" name="confirmation" value="<?= e($review['ticket']['nonce']) ?>">
                            <button class="button primary" name="action" value="<?= e($action) ?>" type="submit"><?= match ($action) {
                                'prepare_recurring' => 'Confirm identity and open visit',
                                'approve' => 'Confirm approval', 'check_in' => 'Confirm check-in', 'check_out' => 'Confirm checkout',
                            } ?></button>
                        <?php endif; ?>
                        <button class="button secondary" name="action" value="cancel_review" type="submit">Next visitor</button>
                    </form>
                <?php endif; ?>
            </div>
        </section>
    </div>

    <section class="station-activity" data-activity aria-label="Recent authorized activity">
        <h2>Recent activity</h2>
        <?php if (!$activity): ?><p>No attendance activity yet.</p><?php endif; ?>
        <ol>
            <?php foreach ($activity as $event): ?>
                <li><span><?= e(match ($event['action']) {
                    'visit_approve' => 'Visit approved', 'visit_check_in' => 'Visitor checked in',
                    'visit_check_out' => 'Visitor checked out', 'visit_reject' => 'Visit rejected',
                    'visit_cancel' => 'Visit cancelled',
                }) ?></span><time><?= e(displayIst($event['created_at'])) ?></time></li>
            <?php endforeach; ?>
        </ol>
    </section>
</section>
<script src="../assets/js/vendor/jsQR.js" defer></script>
<script src="../assets/js/scanner.js" defer></script>
<?php pageEnd(true); ?>
