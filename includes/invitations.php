<?php
declare(strict_types=1);

require_once __DIR__ . '/staff.php';

function issueStaffInvitation(PDO $db, string $actor, array $input): string
{
    $base = settingBaseUrl();
    $location = parse_url($base);
    if (($location['scheme'] ?? '') !== 'https'
        && !in_array($location['host'] ?? '', ['localhost', '127.0.0.1', '[::1]'], true)
    ) {
        throw new DomainException('Configure the HTTPS application address before sharing invitations.');
    }
    $token = bin2hex(random_bytes(32));
    operationTransaction($db, function () use ($db, $actor, $input, $token): void {
        $accounts = lockedStaff($db);
        requireLockedAdministrator($accounts, $actor);
        $reset = ($input['action'] ?? '') === 'reset_invite';
        $id = null;
        if ($reset) {
            $id = is_string($input['id'] ?? null) ? $input['id'] : '';
            $target = $accounts[$id] ?? null;
            if ($id === $actor || !$target || !$target['is_active']) {
                throw new DomainException('Choose another active staff account.');
            }
            [$email, $name, $role] = [$target['email'], $target['display_name'], $target['role']];
        } else {
            $email = is_string($input['email'] ?? null) ? strtolower(trim($input['email'])) : '';
            $name = is_string($input['name'] ?? null) ? trim($input['name']) : '';
            $role = $input['role'] ?? null;
            if (strlen($email) > 254 || !filter_var($email, FILTER_VALIDATE_EMAIL)
                || preg_match('/\A[^\p{C}]{1,100}\z/u', $name) !== 1 || !is_string($role) || !isset(STAFF_ROLES[$role])
            ) {
                throw new DomainException('Enter a valid staff name, email and role.');
            }
            foreach ($accounts as $account) {
                if (strcasecmp($account['email'], $email) === 0) {
                    throw new DomainException('A staff account with that email already exists.');
                }
            }
        }
        $kind = $reset ? 'reset' : 'onboarding';
        operationQuery($db, 'UPDATE staff_invitations SET revoked_at = UTC_TIMESTAMP()
            WHERE kind = ? AND email = ? AND accepted_at IS NULL AND revoked_at IS NULL AND expires_at > UTC_TIMESTAMP()',
            [$kind, $email]);
        operationQuery($db, 'INSERT INTO staff_invitations
            (token_hash, kind, email, display_name, role, account_id, expires_at)
            VALUES (?, ?, ?, ?, ?, ?, UTC_TIMESTAMP() + INTERVAL 24 HOUR)',
            [hash('sha256', $token, true), $kind, $email, $name, $role, $id]);
        operationEvent($db, $reset ? 'staff_reset_issued' : 'staff_invitation_issued', $actor);
    });
    return $base . '/staff-access.php#' . $token;
}

function revokeStaffInvitation(PDO $db, string $actor, mixed $id): void
{
    operationTransaction($db, function () use ($db, $actor, $id): void {
        requireLockedAdministrator(lockedStaff($db), $actor);
        if (!is_string($id) || preg_match('/\A[1-9][0-9]{0,19}\z/', $id) !== 1
            || operationQuery($db, 'UPDATE staff_invitations SET revoked_at = UTC_TIMESTAMP()
                WHERE id = ? AND accepted_at IS NULL AND revoked_at IS NULL AND expires_at > UTC_TIMESTAMP()', [$id])->rowCount() !== 1
        ) {
            throw new DomainException('This invitation is unavailable.');
        }
        operationEvent($db, 'staff_invitation_revoked', $actor);
    });
}

function consumeStaffInvitation(PDO $db, #[SensitiveParameter] mixed $token, #[SensitiveParameter] mixed $password): bool
{
    if (!is_string($token) || !validVisitToken($token) || !is_string($password)
        || strlen($password) < 12 || strlen($password) > 72 || str_contains($password, "\0")
    ) {
        return false;
    }
    return operationTransaction($db, function () use ($db, $token, $password): bool {
        $accounts = lockedStaff($db);
        $invite = operationQuery($db, 'SELECT * FROM staff_invitations WHERE token_hash = ?
            AND accepted_at IS NULL AND revoked_at IS NULL AND expires_at > UTC_TIMESTAMP() FOR UPDATE',
            [hash('sha256', $token, true)])->fetch();
        if (!$invite) {
            return false;
        }
        $id = $invite['account_id'];
        if ($invite['kind'] === 'reset') {
            if (!($accounts[$id]['is_active'] ?? false)) {
                return false;
            }
            operationQuery($db, 'UPDATE admins SET password_hash = ? WHERE id = ?', [staffPasswordHash($password), $id]);
        } else {
            foreach ($accounts as $account) {
                if (strcasecmp($account['email'], $invite['email']) === 0) {
                    return false;
                }
            }
            addStaffAccount($db, $invite['email'], $invite['display_name'], $password, $invite['role']);
            $id = $db->lastInsertId();
        }
        operationQuery($db, 'UPDATE staff_invitations SET accepted_at = UTC_TIMESTAMP(), account_id = ? WHERE id = ?',
            [$id, $invite['id']]);
        if ($invite['kind'] === 'reset') {
            revokeStaffSessions($db, (string) $id);
        }
        operationEvent($db, $invite['kind'] === 'reset' ? 'staff_password_reset' : 'staff_invitation_accepted', (string) $id);
        return true;
    });
}
