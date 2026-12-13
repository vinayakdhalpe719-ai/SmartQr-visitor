<?php
declare(strict_types=1);

require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/layout.php';
require_once __DIR__ . '/operations.php';
require_once __DIR__ . '/returning.php';
require_once __DIR__ . '/visitor-workflows.php';

function registrationPage(?array $staff = null, bool $kiosk = false): void
{
    if ($staff === null) {
        beginStaffRequest();
    }
    $error = '';
    $invalid = '';
    $values = $_POST;
    $personal = $staff === null && !$kiosk && returningDeviceAllowed();
    $recognized = [];
    if ($personal && $_SERVER['REQUEST_METHOD'] !== 'POST' && isset($_COOKIE[RETURNING_COOKIE])) {
        try {
            $recognized = returningVisitor(connectDatabase());
            $values = $recognized;
        } catch (RuntimeException) {
            // An unavailable optional preference must not block registration.
        }
    }
    $incident = null;
    $nonce = bin2hex(random_bytes(16));
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        if (!validStaffCsrf($_POST['csrf'] ?? null)) {
            authError(403, 'This form expired. Reload it and try again.');
        }
        if (is_string($_POST['submission'] ?? null) && strlen($_POST['submission']) === 32) {
            $nonce = $_POST['submission'];
        }
        $stage = 'database_connection';
        try {
            $db = connectDatabase();
            $stage = 'registration';
            if ($personal && ($_POST['action'] ?? '') === 'forget') {
                forgetReturningDevice($db);
                header('Location: register.php', true, 303);
                exit;
            }
            if ($kiosk && countLoginAttempt($db, 'reception-kiosk:')['blocked']) {
                authError(429, 'Please wait before submitting again or ask reception.');
            }
            $departure = null;
            if ($staff !== null && ($_POST['departure'] ?? '') !== '') {
                try {
                    $departure = venueInputTime($_POST['departure']);
                    if ($departure <= utcSql(venueNow())) {
                        throw new DomainException('Choose a future departure.');
                    }
                } catch (DomainException $failure) {
                    throw new RegistrationFieldError('departure', $failure->getMessage());
                }
            }
            [$reference, $token] = registerVisit($db, $_POST,
                $_SESSION['visit_nonce_key'] ??= bin2hex(random_bytes(32)),
                $staff === null ? null : (string) $staff['id'],
                ['returning' => $personal && isset($_COOKIE[RETURNING_COOKIE]) && returningVisitor($db) !== [],
                 'expected_departure_at' => $departure]);
            if ($personal && ($_POST['remember'] ?? '') === '1') {
                try {
                    rememberReturningDevice($db, $reference);
                } catch (RuntimeException) {
                    // The visit was committed and its pass must still be issued.
                    error_log('SmartVisit could not save the optional returning device.');
                }
            }
            $prefix = $staff === null ? '' : '../';
            $mode = $kiosk ? '&kiosk=1' : '';
            header("Location: {$prefix}pass.php?ref=$reference$mode#$token", true, 303);
            exit;
        } catch (RegistrationFieldError $exception) {
            $invalid = $exception->field;
            http_response_code(422);
            $error = $exception->getMessage();
        } catch (Throwable $failure) {
            $incident = bin2hex(random_bytes(12));
            error_log('SmartVisit registration failure incident=' . $incident
                . ' category=' . registrationFailureCategory($failure, $stage));
            $values = [];
            http_response_code(503);
            $error = 'Registration is temporarily unavailable. Please try again later.';
        }
    } elseif (!in_array($_SERVER['REQUEST_METHOD'], ['GET', 'HEAD'], true)) {
        header('Allow: GET, HEAD, POST');
        authError(405, 'Method not allowed.');
    }

    $organization = [];
    $directory = false;
    $options = [];
    try {
        $viewDb = connectDatabase();
        $organization = organizationSettings($viewDb);
        $directory = directoryConfigured($viewDb);
        $options = $directory ? directoryOptions($viewDb) : [];
    } catch (RuntimeException) {
        // Keep the form shell available. The POST owns the sanitized outage diagnostic.
    }
    $prefix = $staff === null ? '' : '../';
    pageStart($kiosk ? 'Reception registration' : 'Register a visit', '', $staff, 'registration.css', !$kiosk);
    ?>
    <section<?= $kiosk ? ' data-kiosk' : '' ?> class="registration-shell site-container<?= $staff === null ? ' registration-editorial' : '' ?>">
        <header class="registration-intro">
            <p class="registration-label">SmartVisit · Visitor registration</p>
            <h1>Register a visit</h1>
            <?php organizationIdentity($organization); ?>
            <?php if (!empty($organization['instructions'])): ?><p><?= e($organization['instructions']) ?></p><?php endif; ?>
            <?php if (!empty($organization['reception'])): ?><p>Reception · <?= e($organization['reception']) ?></p><?php endif; ?>
            <p>Enter your visit details to create a pass for reception.</p>
            <?php if (!realVisitorIntakeEnabled()): ?>
                <p>Test mode. Use sample information only. Do not enter personal data.</p>
            <?php endif; ?>
            <p class="registration-date"><?= e(venueNow()->format('D, d M Y')) ?> · IST</p>
            <a class="registration-privacy" href="<?= $prefix ?>privacy.php">Privacy notice</a>
        </header>
        <?php if ($recognized): ?>
            <form method="post">
                <input type="hidden" name="csrf" value="<?= e(staffCsrfToken()) ?>">
                <p>Details saved on this device. Confirm them and choose the host and purpose for this visit. Staff still verify your pass.</p>
                <button class="button secondary" name="action" value="forget">Forget this device</button>
            </form>
        <?php endif; ?>
        <form method="post" data-registration<?= $kiosk ? ' autocomplete="off"' : '' ?>>
            <input type="hidden" name="csrf" value="<?= e(staffCsrfToken()) ?>">
            <input type="hidden" name="submission" value="<?= e($nonce) ?>">
            <?php if ($error !== ''): ?>
                <p class="registration-error" id="registration-error" role="alert">
                    <?= e($error) ?>
                    <?php if ($incident !== null): ?> Support reference: <?= e($incident) ?>.<?php endif; ?>
                </p>
            <?php endif; ?>
            <label class="field">Full name
                <input name="name" required maxlength="100" autocomplete="off" value="<?= e(formValue($values, 'name')) ?>"<?= registrationInvalid($invalid, 'name') ?>>
            </label>
            <?php if ($directory): ?>
                <label class="field">Person or department being visited
                    <select name="directory_target" required<?= registrationInvalid($invalid, 'host') ?>>
                        <option value="">Choose a department or host</option>
                        <?php foreach ($options as $key => $label): ?>
                            <option value="<?= e($key) ?>"<?= formValue($values, 'directory_target') === $key ? ' selected' : '' ?>><?= e($label) ?></option>
                        <?php endforeach; ?>
                    </select>
                </label>
                <?php if (!$options): ?><p>No directory entries are available. Contact reception.</p><?php endif; ?>
            <?php else: ?>
            <label class="field">Person or department being visited
                <input name="host" required maxlength="100" autocomplete="off" value="<?= e(formValue($values, 'host')) ?>"<?= registrationInvalid($invalid, 'host') ?>>
            </label>
            <?php endif; ?>
            <fieldset class="registration-purposes"<?= registrationInvalid($invalid, 'purpose') ?>>
                <legend>Purpose of visit</legend>
                <div class="registration-options">
                    <?php foreach (VISIT_PURPOSES as $purpose): ?>
                        <label>
                            <input type="radio" name="purpose" required value="<?= e($purpose) ?>"<?= formValue($values, 'purpose') === $purpose ? ' checked' : '' ?>>
                            <span><?= e($purpose) ?></span>
                        </label>
                    <?php endforeach; ?>
                </div>
            </fieldset>
            <div data-custom-reason>
                <label class="field">Custom reason
                    <input name="custom_reason" data-max-length="<?= VISIT_REASON_MAX ?>" autocomplete="off" value="<?= e(formValue($values, 'custom_reason')) ?>"<?= registrationInvalid($invalid, 'custom_reason') ?> aria-describedby="reason-hint<?= $invalid === 'custom_reason' ? ' reason-error' : '' ?>">
                </label>
                <p class="registration-hint" id="reason-hint">Required for Other. Up to <?= VISIT_REASON_MAX ?> characters.</p>
                <?php if ($invalid === 'custom_reason'): ?>
                    <p class="registration-error" id="reason-error"><?= e($error) ?></p>
                <?php endif; ?>
            </div>
            <details class="registration-optional"<?= formValue($values, 'company') !== '' || formValue($values, 'email') !== '' || in_array($invalid, ['company', 'email'], true) ? ' open' : '' ?>>
                <summary>Optional visitor details</summary>
                <label class="field">Organization
                    <input name="company" maxlength="100" autocomplete="off" value="<?= e(formValue($values, 'company')) ?>"<?= registrationInvalid($invalid, 'company') ?>>
                </label>
                <label class="field">Email
                    <input type="email" name="email" maxlength="254" autocomplete="off" placeholder="<?= realVisitorIntakeEnabled() ? 'name@example.com' : 'alias@example.test' ?>" value="<?= e(formValue($values, 'email')) ?>"<?= registrationInvalid($invalid, 'email') ?>>
                </label>
            </details>
            <?php if ($staff !== null): ?>
                <label class="field">Expected departure (IST, optional)
                    <input type="datetime-local" name="departure" value="<?= e(formValue($values, 'departure')) ?>"<?= registrationInvalid($invalid, 'departure') ?>>
                </label>
            <?php endif; ?>
            <?php if ($personal): ?>
                <label class="field"><input type="checkbox" name="remember" value="1"> Remember my details for 30 days on this personal device</label>
            <?php endif; ?>
            <button class="button primary registration-submit" type="submit">Generate visitor pass <?= icon('arrow') ?></button>
        </form>
    </section>
    <script src="<?= $prefix ?>assets/js/registration.js" defer></script>
<?php if ($kiosk): ?><script src="assets/js/kiosk.js" defer></script><?php endif; ?>
    <?php
    pageEnd($staff !== null);
}

function formValue(array $values, string $field): string
{
    $value = $values[$field] ?? '';
    return is_string($value) && strlen($value) <= 1016 ? $value : '';
}

function registrationInvalid(string $invalid, string $field): string
{
    if ($invalid !== $field) {
        return '';
    }
    return $field === 'custom_reason' ? ' aria-invalid="true"'
        : ' aria-invalid="true" aria-describedby="registration-error"';
}

/** Only fixed category labels and an independent random ID go to the host error log. */
function registrationFailureCategory(Throwable $failure, string $stage): string
{
    if ($stage === 'database_connection') {
        return 'database_connection';
    }
    if ($failure instanceof PassCodeConfigurationError) {
        return 'encryption_configuration';
    }
    if ($failure instanceof PassCodeIssuanceError) {
        return 'manual_pass_issuance';
    }
    if ($failure instanceof PDOException) {
        $driverCode = (int) ($failure->errorInfo[1] ?? 0);
        return match ($driverCode) {
            1044, 1045, 1142, 1143, 1227, 1370 => 'database_permission',
            1048, 1054, 1064, 1146, 1235, 1364, 1406, 1451, 1452, 3819, 4025 => 'schema_compatibility',
            default => 'database_transaction',
        };
    }
    return 'unexpected_runtime';
}
