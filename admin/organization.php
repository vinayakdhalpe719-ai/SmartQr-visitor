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
            saveOrganization($db, (string) $staff['id'], $_POST, $_FILES['logo'] ?? []);
            header('Location: organization.php?updated=1', true, 303);
            exit;
        } catch (DomainException $failure) {
            http_response_code(422);
            $error = $failure->getMessage();
        }
    } elseif (!in_array($_SERVER['REQUEST_METHOD'], ['GET', 'HEAD'], true)) {
        authError(405, 'Method not allowed.');
    }
    $organization = organizationSettings($db);
} catch (RuntimeException) {
    staffServiceUnavailable();
}
pageStart('Organization settings', 'organization', $staff);
adminHeading('Organization settings', 'Manage the identity shown to staff and visitors.');
?>
<section class="panel form-card">
    <?php if ($error !== ''): ?><p class="notice login-error" role="alert"><?= e($error) ?></p><?php endif; ?>
    <?php if (isset($_GET['updated'])): ?><p class="notice" role="status">Settings saved.</p><?php endif; ?>
    <form method="post" enctype="multipart/form-data">
        <input type="hidden" name="csrf" value="<?= e(staffCsrfToken()) ?>">
        <div class="form-grid">
            <label class="field">Organization name<input name="name" maxlength="100" required value="<?= e($organization['name'] ?? '') ?>"></label>
            <label class="field">Facility or location<input name="facility" maxlength="100" value="<?= e($organization['facility'] ?? '') ?>"></label>
            <label class="field">Reception contact<input name="reception" maxlength="180" value="<?= e($organization['reception'] ?? '') ?>"></label>
            <label class="field">Privacy contact<input name="privacy_contact" maxlength="180" value="<?= e($organization['privacy_contact'] ?? '') ?>"></label>
            <label class="field">Visitor instructions<input name="instructions" maxlength="500" value="<?= e($organization['instructions'] ?? '') ?>"></label>
            <label class="field">Approval for new registrations<select name="approval_policy">
                <option value="manual">Staff approval required</option>
                <option value="automatic"<?= ($organization['approval_policy'] ?? '') === 'automatic' ? ' selected' : '' ?>>Approve automatically</option>
            </select></label>
            <label class="field">Overstay threshold (minutes, 0 disables)
                <input type="number" name="overstay_minutes" min="0" max="1440" value="<?= (int) ($organization['overstay_minutes'] ?? 0) ?>">
            </label>
            <label class="field">Visitor retention (days, 0 disables)
                <input type="number" name="retention_days" min="0" max="3650" value="<?= (int) ($organization['retention_days'] ?? 0) ?>">
            </label>
            <label class="field">Logo (PNG or JPEG, up to 100 KB and 600 × 600)<input type="file" name="logo" accept="image/png,image/jpeg"></label>
            <?php if (!empty($organization['logo'])): ?><label><input type="checkbox" name="remove_logo" value="1"> Remove logo</label><?php endif; ?>
        </div>
        <p>Automatic approval applies to new registrations. Staff still verify each pass before check-in.</p>
        <button class="button primary" type="submit">Save settings</button>
    </form>
</section>
<?php pageEnd(true); ?>
