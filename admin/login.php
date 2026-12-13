<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/ui.php';

beginStaffRequest();
$method = $_SERVER['REQUEST_METHOD'];
if (!in_array($method, ['GET', 'HEAD', 'POST'], true)) {
    header('Allow: GET, HEAD, POST');
    authError(405, 'Method not allowed.');
}

$error = '';
$codes = [];
try {
    $current = currentStaff();
    if ($current !== null) {
        redirectStaffHome($current);
    }

    $pending = $_SESSION['mfa_pending'] ?? null;
    if ($pending !== null && $pending['expires'] <= time()) {
        unset($_SESSION['mfa_pending']);
        $pending = null;
    }
    if ($method === 'POST') {
        if (!validStaffCsrf($_POST['csrf'] ?? null)) {
            authError(403, 'This form has expired. Open the sign-in page and try again.');
        }

        $db = connectDatabase();
        if (($_POST['stage'] ?? '') === 'mfa') {
            if ($pending === null) {
                authError(403, 'This sign-in expired. Open the sign-in page and try again.');
            }
            $retry = staffMfaLimit($db, $pending['id']);
            if ($retry !== 0) {
                http_response_code(429);
                header('Retry-After: ' . $retry);
                $error = 'Too many verification attempts. Try again later.';
            } else {
                $result = staffMfaComplete($db, $pending, $_POST['code'] ?? null);
                if ($result === null) {
                    recordAuthEvent($db, 'auth_mfa_failed', $pending['id']);
                    http_response_code(401);
                    $error = 'The verification code was not accepted.';
                } else {
                    [$account, $codes] = $result;
                    signInStaff($db, (string) $account['id'], (string) $account['session_version'], true);
                    $pending = null;
                    if ($codes === []) {
                        redirectStaffHome($account);
                    }
                }
            }
        } else {
            $attempt = countLoginAttempt($db);
            if ($attempt['blocked']) {
                if ($attempt['first_block']) {
                    recordAuthEvent($db, 'auth_login_rate_limited');
                }
                http_response_code(429);
                header('Retry-After: ' . $attempt['retry_after']);
                $error = 'Too many sign-in attempts. Please try again later.';
            } else {
                $account = verifyStaffCredentials($db, $_POST['email'] ?? null, $_POST['password'] ?? null);
                if ($account !== null) {
                    $record = staffMfaRecord($db, (string) $account['id']);
                    $enrolled = ($record['sealed_secret'] ?? null) !== null;
                    if ($record !== null || staffMfaRequired() || ($_POST['enroll_mfa'] ?? '') === '1') {
                        if (!appIsHttps() && !in_array($_SERVER['REMOTE_ADDR'] ?? '', ['127.0.0.1', '::1'], true)) {
                        authError(403, 'Use HTTPS to verify staff access.');
                    }
                    staffMfaKey();
                        staffMfaPending($account, !$enrolled);
                        header('Location: login.php', true, 303);
                        exit;
                    }
                    signInStaff($db, (string) $account['id'], (string) $account['session_version']);
                    redirectStaffHome($account);
                }

                recordAuthEvent($db, 'auth_login_failed');
                http_response_code(401);
                $error = 'Invalid email or password.';
            }
        }
    }

    // An expired session may have been destroyed while checking the current account.
    startStaffSession();
    $csrf = staffCsrfToken();
} catch (RuntimeException) {
    staffServiceUnavailable();
}
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Staff sign-in | SmartVisit</title>
    <link rel="stylesheet" href="../assets/css/style.css">
    <script src="../assets/js/staff-login.js" defer></script>
</head>
<body class="login-page">
    <aside class="login-side">
        <?php brand('../index.php'); ?>
        <div>
            <h2>Reception workspace</h2>
            <p>Verify visitor passes, record arrivals and review visit history.</p>
        </div>
        <small>SmartVisit · Staff access</small>
    </aside>
    <main class="login-main">
        <div class="login-box">
            <a class="text-link back-link" href="../index.php"><?= icon('arrow') ?> Visitor site</a>
            <h1><?= $codes ? 'Save recovery codes' : ($pending ? 'Verify your sign-in' : 'Staff sign-in') ?></h1>
            <?php if ($error !== ''): ?>
                <p class="notice login-error" role="alert"><?= e($error) ?></p>
            <?php endif; ?>
            <?php if ($codes): ?>
                <p>Store these single-use codes somewhere private. They appear only now.</p>
                <ul><?php foreach ($codes as $code): ?><li><code><?= e($code) ?></code></li><?php endforeach; ?></ul>
                <a class="button primary" href="login.php">Continue to workspace</a>
            <?php elseif ($pending): ?>
                <?php if ($pending['secret'] !== null): ?>
                    <p>Add a time-based account called SmartVisit in your authenticator. Enter this setup key manually and then enter the six-digit code.</p>
                    <p class="notice"><code><?= e(staffMfaSetupKey(hex2bin($pending['secret']))) ?></code></p>
                <?php else: ?>
                    <p>Enter a six-digit authenticator code or one unused recovery code.</p>
                <?php endif; ?>
                <form class="login-form" method="post" action="login.php">
                    <input type="hidden" name="csrf" value="<?= e($csrf) ?>">
                    <input type="hidden" name="stage" value="mfa">
                    <label class="field">Verification code
                        <input name="code" autocomplete="one-time-code" spellcheck="false" maxlength="23" required>
                    </label>
                    <button class="button primary" type="submit" data-pending="Verifying…">Verify <?= icon('arrow') ?></button>
                </form>
                <form class="login-secondary" method="post" action="logout.php">
                    <input type="hidden" name="csrf" value="<?= e($csrf) ?>">
                    <button class="button secondary" type="submit">Cancel sign-in</button>
                </form>
            <?php else: ?>
            <p>Sign in with the staff account issued by your organization’s administrator.</p>
            <form class="login-form" method="post" action="login.php">
                <input type="hidden" name="csrf" value="<?= e($csrf) ?>">
                <label class="field">Email
                    <input type="email" name="email" autocomplete="username" maxlength="254" required>
                </label>
                <label class="field">Password
                    <input type="password" name="password" autocomplete="current-password" required>
                </label>
                <?php if (appSetting('AUTH_MFA_KEY') && !staffMfaRequired()): ?>
                    <label><input type="checkbox" name="enroll_mfa" value="1"> Set up an authenticator on this sign-in</label>
                <?php endif; ?>
                <button class="button primary" type="submit" data-pending="Signing in…">Sign in <?= icon('arrow') ?></button>
            </form>
            <?php endif; ?>
            <p class="login-progress" role="status"></p>
        </div>
    </main>
</body>
</html>
