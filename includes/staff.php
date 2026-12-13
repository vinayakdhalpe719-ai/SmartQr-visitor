<?php
declare(strict_types=1);

require_once __DIR__ . '/operations.php';

const STAFF_ROLES = ['administrator' => 'Administrator', 'security_guard' => 'Security guard'];

function addStaffAccount(PDO $db, string $email, string $name, #[SensitiveParameter] string $password, string $role): void
{
    $email = strtolower(trim($email));
    $name = trim($name);
    if (strlen($email) > 254 || !filter_var($email, FILTER_VALIDATE_EMAIL)
        || preg_match('/\A[^\p{C}]{1,100}\z/u', $name) !== 1 || !isset(STAFF_ROLES[$role])
    ) {
        throw new DomainException('Enter a valid staff name, email, and role.');
    }
    $passwordHash = staffPasswordHash($password);
    try {
        operationQuery($db, 'INSERT INTO admins (email, display_name, password_hash, role) VALUES (?, ?, ?, ?)',
            [$email, $name, $passwordHash, $role]);
    } catch (PDOException $exception) {
        if ((int) ($exception->errorInfo[1] ?? 0) === 1062) {
            throw new DomainException('A staff account with that email already exists.');
        }
        throw $exception;
    }
}

function staffPasswordHash(#[SensitiveParameter] string $password): string
{
    if (strlen($password) < 12 || strlen($password) > 72 || str_contains($password, "\0")) {
        throw new DomainException('Use a password of 12 to 72 bytes with no null bytes.');
    }
    return password_hash($password, PASSWORD_DEFAULT);
}

function lockedStaff(PDO $db): array
{
    return operationQuery($db, 'SELECT id, role, is_active, session_version, email, display_name, password_hash
        FROM admins ORDER BY id FOR UPDATE')->fetchAll(PDO::FETCH_UNIQUE);
}

function requireLockedAdministrator(array $accounts, string $actorId): void
{
    $actor = $accounts[$actorId] ?? null;
    if (!$actor || $actor['role'] !== 'administrator' || !$actor['is_active']
        || (string) $actor['session_version'] !== ($_SESSION['session_version'] ?? null)
    ) {
        throw new DomainException('Administrator access is required.');
    }
}

function revokeStaffSessions(PDO $db, string $target): void
{
    operationQuery($db, 'UPDATE admins SET session_version = session_version + 1 WHERE id = ?', [$target]);
    operationQuery($db, 'UPDATE staff_invitations SET revoked_at = UTC_TIMESTAMP()
        WHERE account_id = ? AND accepted_at IS NULL AND revoked_at IS NULL', [$target]);
}

function changeStaffAccount(PDO $db, string $actorId, array $input): void
{
    $action = $input['action'] ?? '';
    $target = $input['id'] ?? null;
    operationTransaction($db, function () use ($db, $actorId, $input, $action, $target): void {
        $accounts = lockedStaff($db);
        requireLockedAdministrator($accounts, $actorId);
        if (!is_string($target) || !isset($accounts[$target]) || !in_array($action, ['update', 'revoke_sessions'], true)) {
            throw new DomainException('Choose a valid staff account and action.');
        }
        if ($action === 'update') {
            $role = $input['role'] ?? '';
            $active = $input['active'] ?? '';
            $name = is_string($input['name'] ?? null) ? trim($input['name']) : $accounts[$target]['display_name'];
            if (!is_string($role) || !isset(STAFF_ROLES[$role]) || !in_array($active, ['0', '1'], true)
                || preg_match('/\A[^\p{C}]{1,100}\z/u', $name) !== 1
            ) {
                throw new DomainException('Choose a valid name, role and activation state.');
            }
            $accessChanged = $role !== $accounts[$target]['role'] || $active !== (string) $accounts[$target]['is_active'];
            if ($target === $actorId && $accessChanged) {
                throw new DomainException('You cannot change your own role or deactivate your own account.');
            }
            operationQuery($db, 'UPDATE admins SET display_name = ?, role = ?, is_active = ? WHERE id = ?',
                [$name, $role, $active, $target]);
        }
        if ($action === 'revoke_sessions' || $accessChanged) {
            revokeStaffSessions($db, $target);
        }
        operationEvent($db, 'staff_account_' . $action, $actorId);
    });
}

function changeOwnPassword(PDO $db, string $id, #[SensitiveParameter] mixed $current, #[SensitiveParameter] mixed $new): void
{
    if (!is_string($current) || !is_string($new) || strlen($current) > 72 || str_contains($current, "\0")) {
        throw new DomainException('Enter your current and new passwords.');
    }
    $hash = staffPasswordHash($new);
    operationTransaction($db, function () use ($db, $id, $current, $hash): void {
        $account = lockedStaff($db)[$id] ?? null;
        if (!$account || !$account['is_active']
            || (string) $account['session_version'] !== ($_SESSION['session_version'] ?? null)
            || !password_verify($current, $account['password_hash'])
        ) {
            throw new DomainException('Unable to change the password. Check your current password.');
        }
        operationQuery($db, 'UPDATE admins SET password_hash = ? WHERE id = ?', [$hash, $id]);
        revokeStaffSessions($db, $id);
        operationEvent($db, 'staff_password_change', $id);
    });
}
