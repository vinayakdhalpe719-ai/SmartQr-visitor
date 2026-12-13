<?php
declare(strict_types=1);
require_once __DIR__ . '/../includes/auth.php';
$staff = requireStaff('organization');
require_once __DIR__ . '/../includes/layout.php';
require_once __DIR__ . '/../includes/staff.php';

$error = '';
try {
    $db = connectDatabase();
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        if (!validStaffCsrf($_POST['csrf'] ?? null)) {
            authError(403, 'Reload the form and try again.');
        }
        try {
            saveDirectoryEntry($db, (string) $staff['id'], $_POST);
            header('Location: departments.php?updated=1', true, 303);
            exit;
        } catch (DomainException $failure) {
            http_response_code(422);
            $error = $failure->getMessage();
        }
    } elseif (!in_array($_SERVER['REQUEST_METHOD'], ['GET', 'HEAD'], true)) {
        authError(405, 'Method not allowed.');
    }
    $departments = operationQuery($db, 'SELECT id, name, is_active FROM departments ORDER BY name')->fetchAll();
    $hosts = operationQuery($db, 'SELECT id, name, is_active, department_id FROM hosts ORDER BY name')->fetchAll();
} catch (RuntimeException) {
    staffServiceUnavailable();
}
pageStart('Departments', 'departments', $staff);
adminHeading('Departments', 'Manage departments and hosts available at reception.');
?>
<?php if ($error !== ''): ?><p class="notice login-error" role="alert"><?= e($error) ?></p><?php endif; ?>
<?php if (isset($_GET['updated'])): ?><p class="notice" role="status">Directory saved.</p><?php endif; ?>
<?php foreach (['department' => $departments, 'host' => $hosts] as $kind => $entries): ?>
    <section class="panel form-card">
        <h2><?= $kind === 'host' ? 'Hosts' : 'Departments' ?></h2>
        <?php if ($kind === 'host' && !$departments): ?><p>Add a department before adding hosts.</p>
        <?php else: ?>
            <?php if (!$entries): ?><p>No entries yet.</p><?php endif; ?>
            <?php foreach (array_merge([[]], $entries) as $entry): ?>
                <form method="post" class="filter-form">
                    <input type="hidden" name="csrf" value="<?= e(staffCsrfToken()) ?>">
                    <input type="hidden" name="kind" value="<?= e($kind) ?>">
                    <input type="hidden" name="id" value="<?= e((string) ($entry['id'] ?? '')) ?>">
                    <label class="field"><?= $kind === 'host' ? 'Host name' : 'Department name' ?>
                        <input name="name" maxlength="45" required value="<?= e($entry['name'] ?? '') ?>">
                    </label>
                    <?php if ($kind === 'host'): ?>
                        <label class="field">Department<select name="department_id" required>
                            <?php foreach ($departments as $department): ?>
                                <option value="<?= (int) $department['id'] ?>"<?= ($entry['department_id'] ?? null) === $department['id'] ? ' selected' : '' ?>><?= e($department['name']) ?></option>
                            <?php endforeach; ?>
                        </select></label>
                    <?php endif; ?>
                    <label class="field">Available for registration<select name="active">
                        <option value="1">Yes</option>
                        <option value="0"<?= empty($entry['is_active']) && $entry ? ' selected' : '' ?>>No</option>
                    </select></label>
                    <button class="button secondary" type="submit"><?= $entry ? 'Save entry' : 'Add ' . e($kind) ?></button>
                </form>
            <?php endforeach; ?>
        <?php endif; ?>
    </section>
<?php endforeach; ?>
<?php pageEnd(true); ?>
