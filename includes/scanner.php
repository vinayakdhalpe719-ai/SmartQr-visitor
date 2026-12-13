<?php
declare(strict_types=1);

require_once __DIR__ . '/operations.php';
require_once __DIR__ . '/visitor-workflows.php';
require_once __DIR__ . '/visit-insights.php';

function scannerMetrics(PDO $db, ?DateTimeImmutable $instant = null): array
{
    $now = venueNow($instant);
    [$start, $end] = venueDayUtc($now->format('Y-m-d'));
    return operationQuery($db, "SELECT
        COUNT(CASE WHEN status = 'checked_in' THEN 1 END) AS occupancy,
        COUNT(CASE WHEN checked_in_at >= ? AND checked_in_at < ? THEN 1 END) AS entries,
        COUNT(CASE WHEN status = 'pending' AND approved_at IS NOT NULL
            AND qr_token_hash IS NOT NULL AND qr_revoked_at IS NULL AND qr_expires_at > ? THEN 1 END) AS awaiting
        FROM visits", [$start, $end, utcSql($now)])->fetch();
}

function scannerActivity(PDO $db): array
{
    return operationQuery($db, "SELECT action, created_at FROM activity_logs
        WHERE action IN ('visit_approve', 'visit_check_in', 'visit_check_out', 'visit_reject', 'visit_cancel')
        ORDER BY id DESC LIMIT 5")->fetchAll();
}

/** Return the status, station message, visible visit and current review controls. */
function scannerRequest(PDO $db, array $staff, array $input): array
{
    $action = $input['action'] ?? null;
    $review = $_SESSION['scan_review'] ?? null;
    $message = '';
    $status = 200;

    if ($action === 'verify') {
        unset($_SESSION['scan_review']);
        $token = is_string($input['code'] ?? null) ? strtolower(trim($input['code'])) : '';
        $codeExpiry = null;
        if (preg_match('/\Ar-[a-f0-9]{64}\z/', $token)) {
            $digest = hash('sha256', substr($token, 2), true);
            $recurring = activeRecurringCredential($db, $digest);
            if (!$recurring) {
                return [404, 'Pass not recognized.', null, null];
            }
            return recurringStaffReview($staff, $recurring, $digest);
        }
        if (validPassCode($token)) {
            if (!passCodesEnabled()) {
                return [404, 'Pass not recognized.', null, null];
            }
            if (!consumePassCodeAttempt($db, (string) $staff['id'])) {
                return [429, 'Manual lookup temporarily unavailable. Wait or scan the QR.', null, null];
            }
            $code = operationQuery($db, "SELECT c.visit_id, c.expires_at FROM visit_pass_codes c
                JOIN visits v ON v.id = c.visit_id WHERE c.code_digest = ? AND c.expires_at > UTC_TIMESTAMP()
                AND v.qr_expires_at > UTC_TIMESTAMP() AND v.qr_revoked_at IS NULL
                AND v.qr_token_hash IS NOT NULL AND v.status IN ('pending', 'checked_in')",
                [passCodeDigest($token)])->fetch();
            $visit = $code ? findVisit($db, 'id', (string) $code['visit_id']) : null;
            if (!$visit || in_array(visitTokenState($visit), ['Pass revoked.', 'Pass expired.', 'Visitor already checked out.'], true)) {
                return [404, 'Pass not recognized.', null, null];
            }
            $codeExpiry = utcInstant($code['expires_at'])->getTimestamp();
            $digest = $visit['qr_token_hash'];
        } elseif (validVisitToken($token)) {
            $digest = hash('sha256', $token, true);
            $visit = findVisit($db, 'token', $digest);
            if ($visit === null) {
                return [404, 'Pass not recognized.', null, null];
            }
        } else {
            return [422, 'Enter an 8-digit code or the full QR credential.', null, null];
        }

        $review = [
            'id' => (string) $visit['id'],
            'digest' => $digest,
            'context' => bin2hex(random_bytes(32)),
            'account' => (string) $staff['id'],
            'expires' => min(time() + 300, $codeExpiry ?? PHP_INT_MAX),
            'manual_expiry' => $codeExpiry,
        ];
    } elseif (in_array($action, ['approve', 'check_in', 'check_out', 'prepare_recurring', 'reconcile', 'cancel_review'], true)) {
        $context = $input['context'] ?? null;
        if (!is_array($review) || $review['account'] !== (string) $staff['id'] || $review['expires'] <= time()
            || !is_string($context) || !hash_equals($review['context'], $context)
        ) {
            return [409, 'This review is no longer available. Verify the pass again to check its current state.', null, null];
        }

        if ($action === 'cancel_review') {
            unset($_SESSION['scan_review']);
            return [200, 'Ready for the next visitor.', null, null];
        }

        if ($review['recurring_pending'] ?? false) {
            if ($action === 'reconcile') {
                $recurring = activeRecurringCredential($db, $review['recurring_digest']);
                return $recurring ? recurringStaffReview($staff, $recurring, $review['recurring_digest'])
                    : [404, 'Pass not recognized.', null, null];
            }
            $confirmation = $input['confirmation'] ?? null;
            if ($action !== 'prepare_recurring' || $review['ticket']['expires'] <= time()
                || !is_string($confirmation) || !hash_equals($review['ticket']['nonce'], $confirmation)
            ) {
                return [409, 'Confirmation expired. Scan the credential again.', null, null];
            }
            $_SESSION['scan_review'] = null;
            try {
                [$visit, $digest] = prepareRecurringVisit($db, $review['recurring_digest'], (string) $staff['id'],
                    $_SESSION['visit_nonce_key'] ??= bin2hex(random_bytes(32)));
            } catch (DomainException) {
                return [404, 'Pass not recognized.', null, null];
            }
            $review['recurring_pending'] = false;
            $review['id'] = (string) $visit['id'];
            $review['digest'] = $digest;
            $review['manual_expiry'] = null;
            $message = 'Identity review recorded. Review the visit before confirming attendance.';
        } elseif ($action === 'reconcile') {
            $message = 'Current visit state refreshed.';
        } else {
            $nonce = $input['confirmation'] ?? null;
            if (!isset($review['ticket']) || $review['ticket']['expires'] <= time()
                || $review['ticket']['action'] !== $action || !is_string($nonce)
                || !hash_equals($review['ticket']['nonce'], $nonce)
            ) {
                $status = 409;
                $message = 'Confirmation expired or already used. Review the current visit before continuing.';
            } else {
                unset($_SESSION['scan_review']['ticket']);
                try {
                    $recurringProof = $review['recurring_digest'] ?? null;
                    changeVisit($db, $review['id'], $action, (string) $staff['id'],
                        $action === 'check_out' && $recurringProof !== null ? null : $review['digest'],
                        $review['manual_expiry'] ?? null, $recurringProof);
                    $message = match ($action) {
                        'approve' => 'Approval recorded. Confirm check-in when the visitor is ready.',
                        'check_in' => 'Check-in recorded.',
                        'check_out' => 'Checkout recorded.',
                    };
                } catch (DomainException $error) {
                    $status = 409;
                    $message = $error->getMessage();
                }
            }
        }

        $visit = findVisit($db, 'id', $review['id']);
        if ($visit === null || $visit['qr_token_hash'] === null
            || !hash_equals($visit['qr_token_hash'], $review['digest'])
        ) {
            unset($_SESSION['scan_review']);
            return [409, 'The visit or credential changed. Verify the pass again.', null, null];
        }
    } else {
        return [400, 'Unknown action.', null, null];
    }

    $state = visitTokenState($visit);
    $recurringCheckout = $visit['status'] === 'checked_in' && isset($review['recurring_digest'])
        && activeRecurringCredential($db, $review['recurring_digest']) !== null;
    if (!$recurringCheckout && in_array($state, ['Pass revoked.', 'Pass expired.'], true)) {
        unset($_SESSION['scan_review']);
        if (in_array($visit['status'], ['rejected', 'cancelled'], true)) {
            $state = VISIT_STATUSES[$visit['status']] . ' visit. ' . $state;
        }
        return [$status, trim($message . ' ' . $state), null, null];
    }

    $next = match ($visit['status']) {
        'pending' => $visit['approved_at'] === null ? 'approve'
            : ($visit['scheduled_at'] !== null && utcInstant($visit['scheduled_at'])->getTimestamp() > time() ? null : 'check_in'),
        'checked_in' => 'check_out',
        default => null,
    };
    $review['ticket'] = $next === null ? null : [
        'nonce' => bin2hex(random_bytes(32)), 'action' => $next,
        'expires' => min(time() + 120, $review['expires']),
    ];
    $_SESSION['scan_review'] = $review;
    return [$status, $message ?: $state, $visit, $review];
}

function recurringStaffReview(array $staff, array $credential, string $digest): array
{
    $review = [
        'context' => bin2hex(random_bytes(32)), 'account' => (string) $staff['id'], 'expires' => time() + 120,
        'recurring_pending' => true, 'recurring_digest' => $digest,
        'ticket' => ['action' => 'prepare_recurring', 'nonce' => bin2hex(random_bytes(32)), 'expires' => time() + 120],
    ];
    $_SESSION['scan_review'] = $review;
    return [200, 'Confirm the visitor’s identity before opening the attendance record.', [
        'full_name' => $credential['full_name'], 'organization' => $credential['organization'],
        'host_name' => $credential['host_name'], 'purpose' => $credential['purpose'],
    ], $review];
}
