<?php
declare(strict_types=1);

require_once __DIR__ . '/../config/database.php';

require_once __DIR__ . '/time.php';
require_once __DIR__ . '/organization.php';
require_once __DIR__ . '/pass-codes.php';

const VISIT_PURPOSES = ['Meeting', 'Delivery', 'Official work', 'Interview', 'Personal visit', 'Other'];
const VISIT_REASON_MAX = 160;
const VISIT_STATUSES = [
    'pending' => 'Pending', 'checked_in' => 'Checked in', 'checked_out' => 'Checked out',
    'rejected' => 'Rejected', 'cancelled' => 'Cancelled',
];

function operationQuery(PDO $db, string $sql, array $params = []): PDOStatement
{
    $statement = $db->prepare($sql);
    $statement->execute($params);
    return $statement;
}

function operationEvent(PDO $db, string $action, ?string $staffId = null, ?string $visitId = null): void
{
    operationQuery($db, 'INSERT INTO activity_logs (action, admin_id, visit_id) VALUES (?, ?, ?)',
        [$action, $staffId, $visitId]);
}

function operationTransaction(PDO $db, callable $action): mixed
{
    $db->beginTransaction();
    try {
        $result = $action();
        $db->commit();
        return $result;
    } catch (Throwable $error) {
        if ($db->inTransaction()) {
            $db->rollBack();
        }
        throw $error;
    }
}

function operationDate(mixed $value): ?string
{
    if (!is_string($value) || !preg_match('/\A[0-9]{4}-[0-9]{2}-[0-9]{2}\z/', $value)) {
        return null;
    }
    [$year, $month, $day] = array_map('intval', explode('-', $value));
    return $year >= 2000 && $year <= 2099 && checkdate($month, $day, $year) ? $value : null;
}

function settingBaseUrl(): string
{
    $url = rtrim(appSetting('APP_BASE_URL') ?: 'http://127.0.0.1:3000', '/');
    $parts = parse_url($url);
    if (!filter_var($url, FILTER_VALIDATE_URL) || !is_array($parts)
        || !in_array($parts['scheme'] ?? '', ['http', 'https'], true)
        || !isset($parts['host']) || isset($parts['user']) || isset($parts['query']) || isset($parts['fragment'])
    ) {
        throw new RuntimeException('Invalid APP_BASE_URL.');
    }
    return $url;
}

final class RegistrationFieldError extends DomainException
{
    public function __construct(public readonly string $field, string $message)
    {
        parent::__construct($message);
    }
}

function registrationText(array $input, string $field, int $max, bool $required): string
{
    $value = $input[$field] ?? '';
    if (!is_string($value)) {
        throw new RegistrationFieldError($field, 'Enter text in this field.');
    }
    $value = trim($value);
    if (($required && $value === '') || preg_match('/[\p{C}]/u', $value) !== 0 || preg_match_all('/./us', $value) > $max) {
        throw new RegistrationFieldError($field, "Enter valid text up to $max characters.");
    }
    return $value;
}

function registerVisit(PDO $db, array $input, string $sessionKey, ?string $staffId, array $context = []): array
{
    $nonce = $input['submission'] ?? '';
    if (!is_string($nonce) || !preg_match('/\A[a-f0-9]{32}\z/', $nonce)) {
        throw new RegistrationFieldError('', 'Reload the registration form and try again.');
    }
    // A replay within the same session returns the same pass without storing the raw token.
    $token = hash_hmac('sha256', 'smartvisit-pass:' . $nonce, $sessionKey);
    $digest = hash('sha256', $token, true);
    $lookup = static fn () => operationQuery($db,
        'SELECT reference_code FROM visits WHERE qr_token_hash = ?', [$digest])->fetchColumn();
    $reference = $lookup();
    if (is_string($reference)) {
        return [$reference, $token];
    }

    $name = registrationText($input, 'name', 100, true);
    $organization = registrationText($input, 'company', 100, false);
    $email = visitorEmail($input);
    $purpose = $input['purpose'] ?? '';
    $now = venueNow();
    $arrival = $context['scheduled_at'] ?? null;
    $date = $arrival === null ? $now->format('Y-m-d') : venueNow(utcInstant($arrival))->format('Y-m-d');
    [, $expiresAt] = venueDayUtc($date);
    if ($arrival !== null && !empty($context['expected_departure_at'])) {
        $expiresAt = max($expiresAt, $context['expected_departure_at']);
    }
    if (!in_array($purpose, VISIT_PURPOSES, true)) {
        throw new RegistrationFieldError('purpose', 'Choose a purpose for the visit.');
    }
    $reason = null;
    if ($purpose === 'Other') {
        try {
            $reason = registrationText($input, 'custom_reason', VISIT_REASON_MAX, true);
        } catch (DomainException) {
            throw new RegistrationFieldError('custom_reason', 'Enter a custom reason of up to 160 characters.');
        }
        if (preg_match('/[\p{L}\p{N}]/u', $reason) !== 1) {
            throw new RegistrationFieldError('custom_reason', 'Enter a custom reason containing a letter or number.');
        }
    }

    $reference = strtoupper(bin2hex(random_bytes(8)));
    if (passCodesEnabled()) {
        validatePassCodeConfiguration();
        // Bounded cleanup runs outside the registration transaction.
        if (!$db->inTransaction()) {
            $db->exec('DELETE FROM visit_pass_codes WHERE expires_at <= UTC_TIMESTAMP() ORDER BY expires_at LIMIT 100');
        }
    }
    try {
        $writeVisit = function () use ($db, $name, $organization, $email, $input, $purpose, $reason, $date, $reference, $digest, $staffId, $now, $expiresAt, $arrival, $context): void {
            $host = $context['host_name'] ?? registrationHost($db, $input);
            $department = $context['department_name'] ?? registrationDepartment($db, $input);
            $autoApprove = $context['preapproved'] ?? (operationQuery($db,
                'SELECT approval_policy FROM organization_settings WHERE id = 1')->fetchColumn() === 'automatic');
            operationQuery($db, 'INSERT INTO visitors (full_name, organization) VALUES (?, ?)',
                [$name, $organization === '' ? null : $organization]);
            $visitorId = $db->lastInsertId();
            operationQuery($db, 'INSERT INTO visits
                (visitor_id, host_name, purpose, custom_reason, contact_email, visit_date,
                 reference_code, qr_token_hash, qr_expires_at, created_at, approved_at, scheduled_at,
                 expected_departure_at, department_name, is_returning, recurring_id, recurring_slot, group_id)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
                [$visitorId, $host, $purpose, $reason, $email === '' ? null : $email, $date,
                    $reference, $digest, $expiresAt, utcSql($now), $autoApprove ? utcSql($now) : null,
                    $arrival, $context['expected_departure_at'] ?? null, $department, (int) ($context['returning'] ?? false),
                    $context['recurring_id'] ?? null, $context['recurring_id'] ?? null, $context['group_id'] ?? null]);
            $visitId = $db->lastInsertId();
            // A temporary code issued before a scheduled day would expire before arrival.
            if (passCodesEnabled() && $arrival === null) {
                issuePassCode($db, $visitId, $now, $expiresAt);
            }
            operationEvent($db, 'visit_registered', $staffId, $visitId);
            if ($autoApprove) {
                operationEvent($db, 'visit_auto_approved', $staffId, $visitId);
            }
        };
        if ($db->inTransaction()) {
            $writeVisit();
        } else {
            operationTransaction($db, $writeVisit);
        }
    } catch (PDOException $exception) {
        if ($db->inTransaction() || (int) ($exception->errorInfo[1] ?? 0) !== 1062 || !is_string($reference = $lookup())) {
            throw $exception;
        }
    }
    return [$reference, $token];
}

function visitorEmail(array $input): string
{
    $email = strtolower(registrationText($input, 'email', 254, false));
    if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        throw new RegistrationFieldError('email', 'Enter a valid email address or leave it blank.');
    }
    if ($email !== '' && !realVisitorIntakeEnabled() && !preg_match('/\.(?:example|test|invalid)\z/', $email)) {
        throw new RegistrationFieldError('email', 'Test mode accepts email addresses ending in .test, .example, or .invalid. You can also leave this field blank.');
    }
    return $email;
}

function validVisitToken(mixed $token): bool
{
    return is_string($token) && preg_match('/\A[a-f0-9]{64}\z/', $token) === 1;
}

function visitTokenState(array $visit): string
{
    if ($visit['qr_revoked_at'] !== null || in_array($visit['status'], ['cancelled', 'rejected'], true)) {
        return 'Pass revoked.';
    }
    if ($visit['qr_expires_at'] === null || utcInstant($visit['qr_expires_at'])->getTimestamp() <= time()) {
        return 'Pass expired.';
    }
    return match ($visit['status']) {
        'pending' => $visit['approved_at'] ? 'Valid approved pass.' : 'Valid pass. Staff approval is still required.',
        'checked_in' => 'Visitor already checked in.',
        'checked_out' => 'Visitor already checked out.',
        default => 'Pass unavailable.',
    };
}

function findVisit(PDO $db, string $match, string $value): ?array
{
    $column = match ($match) {
        'id' => 'v.id',
        'token' => 'v.qr_token_hash',
    };
    $row = operationQuery($db, "SELECT v.*, p.full_name, p.organization,
        TIMESTAMPDIFF(MINUTE, v.checked_in_at, v.checked_out_at) AS duration
        FROM visits v JOIN visitors p ON p.id = v.visitor_id WHERE $column = ?", [$value])->fetch();
    return $row ?: null;
}

function changeVisit(PDO $db, string $visitId, string $action, string $staffId, ?string $passDigest = null, ?int $manualExpiry = null, ?string $recurringProof = null): void
{
    // The recurring association is immutable. Read it before opening the transaction
    // so the locking read does not follow a snapshot of the same visit.
    $recurringId = operationQuery($db, 'SELECT recurring_id FROM visits WHERE id = ?', [$visitId])->fetchColumn();
    operationTransaction($db, function () use ($db, $visitId, $action, $staffId, $passDigest, $manualExpiry, $recurringProof, $recurringId): void {
        $recurring = $recurringId ? operationQuery($db,
            'SELECT expires_at, revoked_at, token_hash, directory_target FROM recurring_credentials WHERE id = ? FOR UPDATE', [$recurringId])->fetch() : null;
        $visit = operationQuery($db, 'SELECT * FROM visits WHERE id = ? FOR UPDATE', [$visitId])->fetch();
        if (!$visit || $visit['recurring_id'] !== $recurringId) {
            throw new DomainException('Visit not found.');
        }
        if ($manualExpiry !== null && $manualExpiry <= time()) {
            throw new DomainException('This review is no longer available. Verify the pass again.');
        }
        $pending = $visit['status'] === 'pending';
        $activePass = $passDigest !== null && $visit['qr_token_hash'] !== null
            && hash_equals($visit['qr_token_hash'], $passDigest)
            && $visit['qr_revoked_at'] === null && $visit['qr_expires_at'] !== null
            && utcInstant($visit['qr_expires_at'])->getTimestamp() > time();
        $arrivalAllowed = $visit['scheduled_at'] === null || utcInstant($visit['scheduled_at'])->getTimestamp() <= time();
        $recurringAllowed = !$recurringId || ($recurring && $recurring['revoked_at'] === null
            && utcInstant($recurring['expires_at'])->getTimestamp() > time());
        if ($recurringProof !== null && (!$recurringAllowed || !$recurring
            || !hash_equals($recurring['token_hash'], $recurringProof))
        ) {
            throw new DomainException('This recurring credential is no longer available.');
        }
        if ($action === 'check_in' && !empty($recurring['directory_target'])) {
            registrationHost($db, ['directory_target' => $recurring['directory_target']]);
        }
        $change = match ($action) {
            'approve' => $pending && $visit['approved_at'] === null && ($passDigest === null || $activePass) ? 'approved_at = UTC_TIMESTAMP()' : null,
            'reject' => $pending ? "status = 'rejected', qr_revoked_at = UTC_TIMESTAMP()" : null,
            'cancel' => $pending ? "status = 'cancelled', qr_revoked_at = UTC_TIMESTAMP()" : null,
            'revoke' => $visit['qr_expires_at'] !== null && $visit['qr_revoked_at'] === null
                ? 'qr_revoked_at = UTC_TIMESTAMP()' : null,
            'check_in' => $pending && $visit['approved_at'] !== null && $activePass && $arrivalAllowed && $recurringAllowed
                ? "status = 'checked_in', checked_in_at = UTC_TIMESTAMP()" : null,
            'check_out' => $visit['status'] === 'checked_in' && ($passDigest === null || $activePass)
                ? "status = 'checked_out', checked_out_at = UTC_TIMESTAMP()" : null,
            default => null,
        };
        if ($change === null) {
            throw new DomainException('This action is unavailable for the visit’s current state or pass.');
        }
        if (in_array($action, ['reject', 'cancel', 'check_out'], true) || ($action === 'revoke' && $pending)) {
            $change .= ', recurring_slot = NULL';
        }
        operationQuery($db, "UPDATE visits SET $change WHERE id = ?", [$visitId]);
        if (in_array($action, ['reject', 'cancel', 'revoke', 'check_out'], true)) {
            operationQuery($db, 'DELETE FROM visit_pass_codes WHERE visit_id = ?', [$visitId]);
        }
        operationEvent($db, 'visit_' . $action, $staffId, $visitId);
    });
}

function visitFilters(array $input): array
{
    $search = is_string($input['q'] ?? null) && preg_match('/\A.{0,100}/us', trim($input['q']), $match)
        ? $match[0] : '';
    return [
        'q' => $search,
        'status' => is_string($input['status'] ?? null) && isset(VISIT_STATUSES[$input['status']]) ? $input['status'] : '',
        'from' => operationDate($input['from'] ?? null) ?? '',
        'to' => operationDate($input['to'] ?? null) ?? '',
    ];
}

function visitWhere(array $filters): array
{
    $clauses = [];
    $params = [];
    if ($filters['q'] !== '') {
        $clauses[] = '(LOCATE(?, p.full_name) OR LOCATE(?, v.host_name) OR LOCATE(?, CONVERT(v.reference_code USING utf8mb4)))';
        array_push($params, $filters['q'], $filters['q'], $filters['q']);
    }
    foreach (['status' => 'v.status = ?', 'from' => 'v.created_at >= ?', 'to' => 'v.created_at < ?'] as $key => $condition) {
        if ($filters[$key] !== '') {
            $clauses[] = $condition;
            $params[] = match ($key) {
                'from' => venueDayUtc($filters[$key])[0],
                'to' => venueDayUtc($filters[$key])[1],
                default => $filters[$key],
            };
        }
    }
    return [$clauses === [] ? '' : ' WHERE ' . implode(' AND ', $clauses), $params];
}

function visitResults(PDO $db, array $filters, int $limit, int $offset = 0): array
{
    [$where, $params] = visitWhere($filters);
    $from = ' FROM visits v JOIN visitors p ON p.id = v.visitor_id';
    $rows = operationQuery($db, 'SELECT v.id, v.reference_code, v.host_name, v.purpose, v.custom_reason, v.visit_date, v.created_at,
        v.status, v.approved_at, p.full_name, p.organization,
        TIMESTAMPDIFF(MINUTE, v.checked_in_at, v.checked_out_at) AS duration' . $from . $where
        . " ORDER BY v.created_at DESC, v.id DESC LIMIT $limit OFFSET $offset", $params)->fetchAll();
    $count = (int) operationQuery($db, 'SELECT COUNT(*)' . $from . $where, $params)->fetchColumn();
    return [$rows, $count];
}

function visitSummary(PDO $db, array $filters): array
{
    [$where, $params] = visitWhere($filters);
    return operationQuery($db, "SELECT COUNT(*) AS total,
        SUM(v.status = 'pending') AS pending, SUM(v.status = 'checked_in') AS checked_in,
        SUM(v.status = 'checked_out') AS checked_out, SUM(v.status = 'rejected') AS rejected,
        SUM(v.status = 'cancelled') AS cancelled,
        ROUND(AVG(TIMESTAMPDIFF(MINUTE, v.checked_in_at, v.checked_out_at)), 1) AS average_minutes
        FROM visits v JOIN visitors p ON p.id = v.visitor_id" . $where, $params)->fetch();
}
