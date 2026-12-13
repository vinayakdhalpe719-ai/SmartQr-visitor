<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/layout.php';
require_once __DIR__ . '/includes/operations.php';

header('Cache-Control: no-store, private');
header('Referrer-Policy: no-referrer');

if (!in_array($_SERVER['REQUEST_METHOD'], ['GET', 'HEAD', 'POST'], true)) {
    header('Allow: GET, HEAD, POST');
    http_response_code(405);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    header('Content-Type: application/json; charset=UTF-8');
    $token = $_POST['credential'] ?? null;
    try {
        if (!validVisitToken($token)) {
            http_response_code(404);
            echo json_encode(['status' => 'Pass unavailable. Open the original pass link.']);
            exit;
        }
        $db = connectDatabase();
        $visit = findVisit($db, 'token', hash('sha256', $token, true));
        if ($visit === null) {
            http_response_code(404);
            echo json_encode(['status' => 'Pass unavailable. Open the original pass link.']);
            exit;
        }
        $status = match ($visit['status']) {
            'pending' => $visit['approved_at'] === null ? 'Pending approval' : 'Approved',
            default => VISIT_STATUSES[$visit['status']],
        };
        $credentialState = visitTokenState($visit);
        $state = match (true) {
            $visit['status'] === 'rejected' => 'declined',
            $credentialState === 'Pass revoked.' => 'revoked',
            $credentialState === 'Pass expired.' => 'expired',
            $visit['status'] === 'checked_out' => 'completed',
            $visit['status'] === 'checked_in' => 'checked_in',
            $visit['approved_at'] !== null => 'approved',
            default => 'awaiting',
        };
        if (in_array($credentialState, ['Pass revoked.', 'Pass expired.'], true)) {
            echo json_encode(['status' => $status, 'state' => $state, 'credential_state' => $credentialState, 'terminal' => true]);
            exit;
        }
        $usable = in_array($visit['status'], ['pending', 'checked_in'], true);
        $manual = $usable ? passCodeDetails($db, $token) : null;
        echo json_encode([
            'status' => $status,
            'state' => $state,
            'credential_state' => $usable ? ($state === 'checked_in' ? 'Show this pass to reception at checkout.'
                : 'Show this pass to reception when you arrive.') : 'This visit is complete.',
            'terminal' => !$usable,
            'can_verify' => $usable,
            'server_time' => time(),
            'name' => $visit['full_name'],
            'host' => $visit['host_name'],
            'purpose' => $visit['purpose'],
            'reason' => $visit['custom_reason'],
            'reference' => $visit['reference_code'],
            'scheduled' => displayIst($visit['scheduled_at']),
            'departure' => displayIst($visit['expected_departure_at']),
            'date' => utcInstant($visit['visit_date'] . ' 00:00:00')->format('d M Y'),
            'issued' => displayIst($visit['created_at']),
            'expires' => displayIst($visit['qr_expires_at']),
            'manual' => $manual,
        ], JSON_INVALID_UTF8_SUBSTITUTE);
    } catch (RuntimeException) {
        http_response_code(503);
        echo json_encode(['status' => 'Could not verify current pass status. Try again or ask reception.']);
    }
    exit;
}

$kiosk = ($_GET['kiosk'] ?? '') === '1';
pageStart('Visitor Pass', '', null, 'ticket.css', publicNavigation: false);
?>
<section class="ticket-shell site-container"<?= $kiosk ? ' data-kiosk' : '' ?>>
    <div class="ticket-heading print-hide">
        <button class="button secondary" type="button" data-print hidden><?= icon('printer') ?> Print or save PDF</button>
    </div>
    <article class="admission-ticket" data-ticket>
        <header class="ticket-banner">
            <p class="eyebrow">SmartVisit</p>
            <h1>Visitor Pass</h1>
            <?php organizationIdentity(publicOrganization()); ?>
        </header>
        <p class="ticket-print-snapshot">Saved status snapshot. Reception verifies current authorization.</p>
        <p class="ticket-status" data-ticket-status role="status">Open the original pass link with JavaScript enabled to view the ticket. Reception can verify the original private link.</p>
        <div class="ticket-body" data-ticket-body hidden>
            <h2 class="ticket-name" data-ticket-name></h2>
            <section class="ticket-credential" data-ticket-credentials aria-label="Pass credentials">
                <p class="eyebrow">Present at reception</p>
                <div class="ticket-qr pass-qr" data-qr-fragment></div>
                <details class="print-hide ticket-disclosure">
                    <summary>Can't scan the QR?</summary>
                    <div class="print-hide" data-ticket-manual hidden>
                        <p>Manual access code</p>
                        <code data-pass-code></code>
                        <small data-ticket-code-expiry></small>
                        <p data-countdown aria-hidden="true"></p>
                        <button class="button secondary" type="button" data-copy>Copy code</button>
                    </div>
                    <p class="print-hide" data-manual-note></p>
                    <p class="print-hide" data-copy-status role="status"></p>
                    <details class="print-hide" data-ticket-fallback hidden>
                        <summary>Full credential for manual verification</summary>
                        <code data-ticket-full></code>
                    </details>
                </details>
            </section>
            <div class="ticket-person">
                <dl class="ticket-details">
                    <div><dt>Host or department</dt><dd data-ticket-host></dd></div>
                    <div><dt>Visit purpose</dt><dd data-ticket-purpose></dd></div>
                    <div data-ticket-reason-row hidden><dt>Custom reason</dt><dd data-ticket-reason></dd></div>
                    <div><dt>Visit date (IST)</dt><dd data-ticket-date></dd></div>
                    <div data-ticket-scheduled-row hidden><dt>Scheduled arrival</dt><dd data-ticket-scheduled></dd></div>
                    <div data-ticket-departure-row hidden><dt>Expected departure</dt><dd data-ticket-departure></dd></div>
                    <div data-ticket-validity><dt>QR valid until</dt><dd data-ticket-expires></dd></div>
                </dl>
                <details class="ticket-disclosure print-hide">
                    <summary>Additional details</summary>
                    <dl class="ticket-details">
                        <div><dt>Issued</dt><dd data-ticket-issued></dd></div>
                        <div><dt>Visit reference</dt><dd data-ticket-reference></dd></div>
                    </dl>
                </details>
            </div>
        </div>
        <footer class="ticket-footer">
            <?php if ($kiosk): ?><a class="button secondary print-hide" href="kiosk.php" data-kiosk-done>Finish</a><?php endif; ?>
            <button class="button secondary print-hide" type="button" data-ticket-refresh hidden>Refresh pass status</button>
        </footer>
    </article>
</section>
<script src="assets/js/vendor/qrcode.js" defer></script>
<script src="assets/js/qr.js" defer></script>
<script src="assets/js/pass.js" defer></script>
<?php if ($kiosk): ?><script src="assets/js/kiosk.js" defer></script><?php endif; ?>
<?php pageEnd(); ?>
