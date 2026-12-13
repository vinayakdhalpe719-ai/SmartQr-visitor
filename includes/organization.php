<?php
declare(strict_types=1);

function organizationSettings(PDO $db): array
{
    return operationQuery($db, 'SELECT name, facility, reception, instructions, privacy_contact, approval_policy, logo, overstay_minutes, retention_days
        FROM organization_settings WHERE id = 1')->fetch() ?: [];
}

/** Public identity and branding are optional when the settings store is unavailable. */
function publicOrganization(): array
{
    try {
        return organizationSettings(connectDatabase());
    } catch (RuntimeException) {
        return [];
    }
}

function organizationText(array $input, string $field, int $limit, bool $required = false): string
{
    $value = is_string($input[$field] ?? null) ? trim($input[$field]) : '';
    if (($required && $value === '') || preg_match('/\A[^\p{C}]{0,' . $limit . '}\z/u', $value) !== 1) {
        throw new DomainException('Enter valid text for ' . str_replace('_', ' ', $field) . '.');
    }
    return $value;
}

function saveOrganization(PDO $db, string $actor, array $input, array $file): void
{
    $name = organizationText($input, 'name', 100, true);
    $facility = organizationText($input, 'facility', 100);
    $reception = organizationText($input, 'reception', 180);
    $instructions = organizationText($input, 'instructions', 500);
    $privacy = organizationText($input, 'privacy_contact', 180);
    $policy = $input['approval_policy'] ?? null;
    if (!in_array($policy, ['manual', 'automatic'], true)) {
        throw new DomainException('Select an approval policy.');
    }
    $overstay = filter_var($input['overstay_minutes'] ?? '0', FILTER_VALIDATE_INT, ['options' => ['min_range' => 0, 'max_range' => 1440]]);
    $retention = filter_var($input['retention_days'] ?? '0', FILTER_VALIDATE_INT, ['options' => ['min_range' => 0, 'max_range' => 3650]]);
    if ($overstay === false || $retention === false) {
        throw new DomainException('Enter a valid overstay threshold and retention period.');
    }
    $replaceLogo = ($input['remove_logo'] ?? null) === '1';
    $logo = null;
    if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
        $path = $file['tmp_name'] ?? '';
        if (($file['error'] ?? null) !== UPLOAD_ERR_OK || !is_string($path) || !is_uploaded_file($path)) {
            throw new DomainException('The logo upload could not be read.');
        }
        $bytes = file_get_contents($path, false, null, 0, 100001);
        $size = is_string($bytes) && strlen($bytes) <= 100000 ? @getimagesizefromstring($bytes) : false;
        if (!$size || !in_array($size['mime'] ?? '', ['image/png', 'image/jpeg'], true)
            || $size[0] < 1 || $size[1] < 1 || $size[0] > 600 || $size[1] > 600
        ) {
            throw new DomainException('Upload a PNG or JPEG of at most 100 KB and 600 × 600 pixels.');
        }
        $logo = 'data:' . $size['mime'] . ';base64,' . base64_encode($bytes);
        $replaceLogo = true;
    }
    operationTransaction($db, function () use ($db, $actor, $name, $facility, $reception, $instructions, $privacy, $policy, $logo, $replaceLogo, $overstay, $retention): void {
        requireLockedAdministrator(lockedStaff($db), $actor);
        operationQuery($db, 'INSERT INTO organization_settings
            (id, name, facility, reception, instructions, privacy_contact, approval_policy, logo)
            VALUES (1, ?, ?, ?, ?, ?, ?, ?)
            ON DUPLICATE KEY UPDATE name = ?, facility = ?, reception = ?, instructions = ?,
                privacy_contact = ?, approval_policy = ?, logo = IF(?, ?, logo)',
            [$name, $facility, $reception, $instructions, $privacy, $policy, $logo,
             $name, $facility, $reception, $instructions, $privacy, $policy, $replaceLogo ? 1 : 0, $logo]);
        operationQuery($db, 'UPDATE organization_settings SET overstay_minutes=?, retention_days=? WHERE id=1',
            [$overstay, $retention]);
        operationEvent($db, 'organization_settings_updated', $actor);
    });
}

function directoryConfigured(PDO $db): bool
{
    return operationQuery($db, 'SELECT id FROM departments LIMIT 1')->fetchColumn() !== false;
}

function directoryOptions(PDO $db): array
{
    $options = [];
    foreach (operationQuery($db, 'SELECT id, name FROM departments WHERE is_active = 1 ORDER BY name')->fetchAll() as $item) {
        $options['d:' . $item['id']] = $item['name'];
    }
    foreach (operationQuery($db, 'SELECT h.id, h.name, d.name AS department FROM hosts h
        JOIN departments d ON d.id = h.department_id WHERE h.is_active = 1 AND d.is_active = 1
        ORDER BY d.name, h.name')->fetchAll() as $item) {
        $options['h:' . $item['id']] = $item['name'] . ' · ' . $item['department'];
    }
    return $options;
}

function registrationHost(PDO $db, array $input): string
{
    if (!directoryConfigured($db)) {
        return registrationText($input, 'host', 100, true);
    }
    $target = $input['directory_target'] ?? null;
    if (is_string($target) && preg_match('/\A([dh]):([1-9][0-9]{0,19})\z/', $target, $match)) {
        $query = $match[1] === 'h'
            ? "SELECT CONCAT(h.name, ' · ', d.name) FROM hosts h JOIN departments d ON d.id=h.department_id
                WHERE h.id = ? AND h.is_active=1 AND d.is_active=1 FOR UPDATE"
            : 'SELECT name FROM departments WHERE id = ? AND is_active=1 FOR UPDATE';
        $name = operationQuery($db, $query, [$match[2]])->fetchColumn();
        if (is_string($name)) {
            return $name;
        }
    }
    throw new RegistrationFieldError('host', 'Choose an available department or host.');
}

function saveDirectoryEntry(PDO $db, string $actor, array $input): void
{
    $kind = $input['kind'] ?? null;
    $active = $input['active'] ?? null;
    $id = $input['id'] ?? '';
    if (!in_array($kind, ['department', 'host'], true) || !in_array($active, ['0', '1'], true)
        || !is_string($id) || ($id !== '' && preg_match('/\A[1-9][0-9]{0,19}\z/', $id) !== 1)
    ) {
        throw new DomainException('Choose a valid directory action.');
    }
    $name = organizationText($input, 'name', 45, true);
    try {
        operationTransaction($db, function () use ($db, $actor, $input, $kind, $active, $id, $name): void {
            requireLockedAdministrator(lockedStaff($db), $actor);
            $table = $kind === 'host' ? 'hosts' : 'departments';
            if ($id !== '' && !operationQuery($db, "SELECT id FROM $table WHERE id = ? FOR UPDATE", [$id])->fetchColumn()) {
                throw new DomainException('The directory entry no longer exists.');
            }
            if ($kind === 'host') {
                $department = $input['department_id'] ?? null;
                if (!is_string($department) || preg_match('/\A[1-9][0-9]{0,19}\z/', $department) !== 1
                    || !operationQuery($db, 'SELECT id FROM departments WHERE id = ?', [$department])->fetchColumn()
                ) {
                    throw new DomainException('Choose an existing department.');
                }
                if ($id === '') {
                    operationQuery($db, 'INSERT INTO hosts (name, is_active, department_id) VALUES (?, ?, ?)', [$name, $active, $department]);
                } else {
                    operationQuery($db, 'UPDATE hosts SET name = ?, is_active = ?, department_id = ? WHERE id = ?',
                        [$name, $active, $department, $id]);
                }
            } elseif ($id === '') {
                operationQuery($db, 'INSERT INTO departments (name, is_active) VALUES (?, ?)', [$name, $active]);
            } else {
                operationQuery($db, 'UPDATE departments SET name = ?, is_active = ? WHERE id = ?', [$name, $active, $id]);
            }
            operationEvent($db, 'organization_' . $kind . '_saved', $actor);
        });
    } catch (PDOException $error) {
        if ((int) ($error->errorInfo[1] ?? 0) === 1062) {
            throw new DomainException('That name is already used in this part of the directory.');
        }
        throw $error;
    }
}

function registrationDepartment(PDO $db, array $input): ?string
{
    $target = $input['directory_target'] ?? null;
    if (!is_string($target) || !preg_match('/\A([dh]):([1-9][0-9]{0,19})\z/', $target, $match)) {
        return null;
    }
    $sql = $match[1] === 'h'
        ? 'SELECT d.name FROM hosts h JOIN departments d ON d.id=h.department_id WHERE h.id=? AND h.is_active=1 AND d.is_active=1'
        : 'SELECT name FROM departments WHERE id=? AND is_active=1';
    return operationQuery($db, $sql, [$match[2]])->fetchColumn() ?: null;
}
