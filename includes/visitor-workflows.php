<?php
declare(strict_types=1);
require_once __DIR__ . '/operations.php';
require_once __DIR__ . '/staff.php';

function venueInputTime(mixed $value): string
{
    if (!is_string($value) || !preg_match('/\A20[0-9]{2}-[0-9]{2}-[0-9]{2}T[0-9]{2}:[0-9]{2}\z/', $value)) {
        throw new DomainException('Choose a valid date and time in IST.');
    }
    $instant = DateTimeImmutable::createFromFormat('!Y-m-d\TH:i', $value, new DateTimeZone('Asia/Kolkata'));
    if (!$instant || $instant->format('Y-m-d\TH:i') !== $value) {
        throw new DomainException('Choose a valid date and time in IST.');
    }
    return utcSql($instant);
}

function workflowPurpose(array $input): array
{
    $purpose = $input['purpose'] ?? null;
    if (!in_array($purpose, VISIT_PURPOSES, true)) {
        throw new DomainException('Choose a purpose.');
    }
    $reason = $purpose === 'Other' ? registrationText($input, 'custom_reason', VISIT_REASON_MAX, true) : null;
    if ($reason !== null && preg_match('/[\p{L}\p{N}]/u', $reason) !== 1) {
        throw new DomainException('Enter a reason that includes a letter or number.');
    }
    return [$purpose, $reason];
}

function workflowToken(): array
{
    $token = bin2hex(random_bytes(32));
    return [$token, hash('sha256', $token, true)];
}

function issueVisitorInvitation(PDO $db, string $actor, array $input): string
{
    $base = settingBaseUrl();
    $url = parse_url($base);
    if (($url['scheme'] ?? '') !== 'https' && !in_array($url['host'] ?? '', ['localhost', '127.0.0.1', '[::1]'], true)) {
        throw new DomainException('Configure the HTTPS application address before creating links.');
    }
    [$token, $digest] = workflowToken();
    [$purpose, $reason] = workflowPurpose($input);
    $arrival = venueInputTime($input['arrival'] ?? null);
    $departure = venueInputTime($input['departure'] ?? null);
    $expiration = venueInputTime($input['expiration'] ?? null);
    $now = utcSql(venueNow());
    if ($arrival <= $now || $departure <= $arrival || $expiration <= $now || $expiration >= $departure
        || utcInstant($departure)->getTimestamp() - utcInstant($arrival)->getTimestamp() > 86400
    ) {
        throw new DomainException('Choose a future arrival, a departure within 24 hours of arrival, and an invitation expiry before departure.');
    }
    $name = registrationText($input, 'name', 100, true);
    $email = visitorEmail($input);
    $instructions = registrationText($input, 'instructions', 500, false);
    $preapproved = ($input['preapprove'] ?? null) === '1';
    operationTransaction($db, function () use ($db, $actor, $input, $digest, $name, $email, $purpose, $reason, $instructions, $arrival, $departure, $expiration, $preapproved): void {
        requireLockedAdministrator(lockedStaff($db), $actor);
        $host = registrationHost($db, $input);
        $department = registrationDepartment($db, $input);
        operationQuery($db, 'INSERT INTO visitor_invitations
            (token_hash, full_name, contact_email, host_name, department_name, purpose, custom_reason, instructions,
             scheduled_at, expected_departure_at, expires_at, preapproved)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
            [$digest, $name, $email ?: null, $host, $department, $purpose, $reason, $instructions,
             $arrival, $departure, $expiration, (int) $preapproved]);
        operationEvent($db, $preapproved ? 'visitor_invitation_preapproved' : 'visitor_invitation_issued', $actor);
    });
    return $base . '/invitation.php#' . $token;
}

function availableVisitorInvitation(PDO $db, mixed $token, bool $lock = false): ?array
{
    if (!validVisitToken($token)) {
        return null;
    }
    return operationQuery($db, 'SELECT * FROM visitor_invitations WHERE token_hash = ?
        AND accepted_visit_id IS NULL AND cancelled_at IS NULL AND expires_at > UTC_TIMESTAMP()'
        . ($lock ? ' FOR UPDATE' : ''), [hash('sha256', $token, true)])->fetch() ?: null;
}

function acceptVisitorInvitation(PDO $db, mixed $token, array $input, string $sessionKey): array
{
    return operationTransaction($db, function () use ($db, $token, $input, $sessionKey): array {
        $invite = availableVisitorInvitation($db, $token, true);
        if (!$invite) {
            throw new DomainException('This invitation is unavailable. Contact reception.');
        }
        $data = [
            'submission' => bin2hex(random_bytes(16)), 'name' => $input['name'] ?? $invite['full_name'],
            'email' => $input['email'] ?? $invite['contact_email'] ?? '',
            'purpose' => $invite['purpose'], 'custom_reason' => $invite['custom_reason'] ?? '',
        ];
        $context = $invite;
        $context['preapproved'] = (bool) $invite['preapproved'];
        [$reference, $credential] = registerVisit($db, $data, $sessionKey, null, $context);
        $visitId = operationQuery($db, 'SELECT id FROM visits WHERE reference_code=?', [$reference])->fetchColumn();
        operationQuery($db, 'UPDATE visitor_invitations SET accepted_visit_id=? WHERE id=?', [$visitId, $invite['id']]);
        operationEvent($db, 'visitor_invitation_accepted', null, (string) $visitId);
        return [$reference, $credential];
    });
}

function cancelVisitorInvitation(PDO $db, string $actor, string $id): void
{
    operationTransaction($db, function () use ($db, $actor, $id): void {
        requireLockedAdministrator(lockedStaff($db), $actor);
        $invite = operationQuery($db, 'SELECT accepted_visit_id, cancelled_at FROM visitor_invitations WHERE id=? FOR UPDATE', [$id])->fetch();
        if (!$invite || $invite['cancelled_at'] !== null) {
            throw new DomainException('This invitation is unavailable.');
        }
        if ($invite['accepted_visit_id'] !== null) {
            $visit = operationQuery($db, 'SELECT status FROM visits WHERE id=? FOR UPDATE', [$invite['accepted_visit_id']])->fetchColumn();
            if ($visit !== 'pending') {
                throw new DomainException('Only a visit that has not started can be cancelled.');
            }
            operationQuery($db, "UPDATE visits SET status='cancelled', qr_revoked_at=UTC_TIMESTAMP() WHERE id=?", [$invite['accepted_visit_id']]);
            operationQuery($db, 'DELETE FROM visit_pass_codes WHERE visit_id=?', [$invite['accepted_visit_id']]);
        }
        operationQuery($db, 'UPDATE visitor_invitations SET cancelled_at=UTC_TIMESTAMP() WHERE id=?', [$id]);
        operationEvent($db, 'visitor_invitation_cancelled', $actor, $invite['accepted_visit_id'] === null ? null : (string) $invite['accepted_visit_id']);
    });
}

function manageRecurringCredential(PDO $db, string $actor, array $input): ?string
{
    $action = $input['action'] ?? '';
    if (!in_array($action, ['recurring_issue', 'recurring_renew', 'recurring_revoke', 'recurring_expire'], true)) {
        throw new DomainException('Choose a valid credential action.');
    }
    return operationTransaction($db, function () use ($db, $actor, $input, $action): ?string {
        requireLockedAdministrator(lockedStaff($db), $actor);
        $id = $input['id'] ?? '';
        if ($action !== 'recurring_issue') {
            if (!is_string($id) || !preg_match('/\A[1-9][0-9]{0,19}\z/', $id)) {
                throw new DomainException('Select an existing credential.');
            }
            if (!operationQuery($db, 'SELECT id FROM recurring_credentials WHERE id=? FOR UPDATE', [$id])->fetchColumn()) {
                throw new DomainException('Select an existing credential.');
            }
        }
        if ($action === 'recurring_revoke' || $action === 'recurring_expire') {
            $field = $action === 'recurring_revoke' ? 'revoked_at' : 'expires_at';
            operationQuery($db, "UPDATE recurring_credentials SET $field=UTC_TIMESTAMP() WHERE id=?", [$id]);
            operationEvent($db, $action, $actor);
            return null;
        }
        $expires = venueInputTime($input['expiration'] ?? null);
        $now = venueNow();
        if ($expires <= utcSql($now) || $expires > utcSql($now->modify('+1 year'))) {
            throw new DomainException('Choose a credential expiration within the next year.');
        }
        [$token, $digest] = workflowToken();
        if ($action === 'recurring_renew') {
            operationQuery($db, 'UPDATE recurring_credentials SET expires_at=?, revoked_at=NULL, token_hash=? WHERE id=?',
                [$expires, $digest, $id]);
            // Pending visits from the old credential require a fresh review after renewal.
            operationQuery($db, "UPDATE visits SET recurring_slot=NULL, status='cancelled', qr_revoked_at=UTC_TIMESTAMP()
                WHERE recurring_slot=? AND status='pending'", [$id]);
        } else {
            [$purpose, $reason] = workflowPurpose($input);
            operationQuery($db, 'INSERT INTO recurring_credentials
                (token_hash, full_name, organization, host_name, department_name, directory_target, purpose, custom_reason, notes, expires_at)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)', [$digest, registrationText($input, 'name', 100, true),
                registrationText($input, 'company', 100, false), registrationHost($db, $input),
                registrationDepartment($db, $input), directoryConfigured($db) ? $input['directory_target'] : null, $purpose, $reason,
                registrationText($input, 'notes', 500, false), $expires]);
        }
        operationEvent($db, $action, $actor);
        return 'r-' . $token;
    });
}

function activeRecurringCredential(PDO $db, string $digest, bool $lock = false): ?array
{
    return operationQuery($db, 'SELECT * FROM recurring_credentials WHERE token_hash=?
        AND revoked_at IS NULL AND expires_at > UTC_TIMESTAMP()' . ($lock ? ' FOR UPDATE' : ''), [$digest])->fetch() ?: null;
}

function prepareRecurringVisit(PDO $db, string $digest, string $actor, string $sessionKey): array
{
    return operationTransaction($db, function () use ($db, $digest, $actor, $sessionKey): array {
        $credential = activeRecurringCredential($db, $digest, true);
        if (!$credential) {
            throw new DomainException('Pass not recognized.');
        }
        if ($credential['directory_target'] !== null) {
            registrationHost($db, ['directory_target' => $credential['directory_target']]);
        }
        $active = operationQuery($db, 'SELECT id, status, qr_token_hash, qr_expires_at FROM visits
            WHERE recurring_slot=? FOR UPDATE', [$credential['id']])->fetch();
        if ($active) {
            if ($active['status'] === 'checked_in' || utcInstant($active['qr_expires_at'])->getTimestamp() > time()) {
                return [findVisit($db, 'id', (string) $active['id']), $active['qr_token_hash']];
            }
            operationQuery($db, "UPDATE visits SET recurring_slot=NULL, status='cancelled', qr_revoked_at=UTC_TIMESTAMP()
                WHERE id=?", [$active['id']]);
            operationEvent($db, 'visit_recurring_expired', $actor, (string) $active['id']);
        }
        $data = ['submission' => bin2hex(random_bytes(16)), 'name' => $credential['full_name'],
            'company' => $credential['organization'] ?? '', 'purpose' => $credential['purpose'],
            'custom_reason' => $credential['custom_reason'] ?? ''];
        [$reference, $token] = registerVisit($db, $data, $sessionKey, $actor, $credential + ['recurring_id' => $credential['id']]);
        $visit = findVisit($db, 'token', hash('sha256', $token, true));
        operationEvent($db, 'visit_recurring_verified', $actor, (string) $visit['id']);
        return [$visit, $visit['qr_token_hash']];
    });
}

function createVisitorGroup(PDO $db, string $actor, array $input, string $sessionKey): array
{
    $nonce = $input['submission'] ?? null;
    if (!is_string($nonce) || !preg_match('/\A[a-f0-9]{32}\z/', $nonce)) {
        throw new DomainException('Reload the group form and try again.');
    }
    $lines = preg_split('/\R/u', is_string($input['members'] ?? null) ? trim($input['members']) : '') ?: [];
    $members = array_values(array_filter(array_map('trim', $lines), static fn ($name) => $name !== ''));
    if (!$members || count($members) > authSetting('APP_MAX_GROUP_SIZE', 20, 1, 50)
        || count(array_unique(array_map('strtolower', $members))) !== count($members)
    ) {
        throw new DomainException('Enter one name per line within the group limit. Distinguish duplicate names.');
    }
    [$purpose, $reason] = workflowPurpose($input);
    $name = registrationText($input, 'group_name', 100, true);
    $arrival = venueInputTime($input['arrival'] ?? null);
    $departure = ($input['departure'] ?? '') !== '' ? venueInputTime($input['departure']) : null;
    if ($arrival < utcSql(venueNow()->modify('-1 minute')) || ($departure !== null && $departure <= $arrival)) {
        throw new DomainException('Choose an arrival that has not passed and a later departure.');
    }
    $groupHash = hash_hmac('sha256', 'group:' . $nonce, $sessionKey, true);
    return operationTransaction($db, function () use ($db, $actor, $input, $sessionKey, $nonce, $groupHash, $members, $name, $purpose, $reason, $arrival, $departure): array {
        $staff = lockedStaff($db)[$actor] ?? null;
        if (!$staff || !$staff['is_active'] || (string) $staff['session_version'] !== ($_SESSION['session_version'] ?? null)) {
            throw new DomainException('Staff access changed. Sign in again.');
        }
        $existing = operationQuery($db, 'SELECT id FROM visitor_groups WHERE submission_hash=? FOR UPDATE', [$groupHash])->fetchColumn();
        if ($existing) {
            $rows = operationQuery($db, 'SELECT v.reference_code,p.full_name FROM visits v JOIN visitors p ON p.id=v.visitor_id
                WHERE v.group_id=? ORDER BY v.id', [$existing])->fetchAll();
            foreach ($rows as $index => &$row) {
                $row['token'] = hash_hmac('sha256', 'smartvisit-pass:' . groupMemberNonce($nonce, $index), $sessionKey);
            }
            return $rows;
        }
        $host = registrationHost($db, $input);
        $department = registrationDepartment($db, $input);
        operationQuery($db, 'INSERT INTO visitor_groups (submission_hash,name,created_by,scheduled_at) VALUES (?,?,?,?)',
            [$groupHash, $name, $actor, $arrival]);
        $groupId = $db->lastInsertId();
        $passes = [];
        foreach ($members as $index => $person) {
            [$reference, $token] = registerVisit($db, [
                'submission' => groupMemberNonce($nonce, $index), 'name' => $person, 'purpose' => $purpose,
                'custom_reason' => $reason ?? '',
            ], $sessionKey, $actor, ['scheduled_at' => $arrival, 'expected_departure_at' => $departure, 'group_id' => $groupId,
                'host_name' => $host, 'department_name' => $department]);
            $passes[] = ['reference_code' => $reference, 'token' => $token, 'full_name' => $person];
        }
        operationEvent($db, 'visitor_group_created', $actor);
        return $passes;
    });
}

function groupMemberNonce(string $nonce, int $index): string
{
    return substr(hash('sha256', 'group-member:' . $nonce . ':' . $index), 0, 32);
}
