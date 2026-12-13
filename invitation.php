<?php
declare(strict_types=1);
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/layout.php';
require_once __DIR__ . '/includes/visitor-workflows.php';

beginStaffRequest();
$invite = null;
$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!validStaffCsrf($_POST['csrf'] ?? null)) {
        authError(403, 'Reload the form and try again.');
    }
    $token = $_POST['token'] ?? null;
    try {
        $db = connectDatabase();
        if (countLoginAttempt($db, 'visitor-invitation:')['blocked']) {
            authError(429, 'Too many attempts. Try again later.');
        }
        if (($_POST['action'] ?? '') === 'accept') {
            [$reference, $credential] = acceptVisitorInvitation($db, $token, $_POST,
                $_SESSION['visit_nonce_key'] ??= bin2hex(random_bytes(32)));
            header("Location: pass.php?ref=$reference#$credential", true, 303);
            exit;
        }
        $invite = availableVisitorInvitation($db, $token);
        if (!$invite) {
            throw new DomainException('This invitation is unavailable. Contact reception.');
        }
    } catch (DomainException $failure) {
        http_response_code(422);
        $error = $failure->getMessage();
    } catch (RuntimeException) {
        authError(503, 'Registration is temporarily unavailable.');
    }
} elseif (!in_array($_SERVER['REQUEST_METHOD'], ['GET', 'HEAD'], true)) {
    authError(405, 'Method not allowed.');
}
pageStart('Visitor invitation', publicNavigation: false);
?>
<section class="site-container form-shell">
    <div class="panel form-card">
        <h1>Visitor invitation</h1>
        <?php if ($error !== ''): ?><p class="notice login-error" role="alert"><?= e($error) ?></p><?php endif; ?>
        <?php if (!realVisitorIntakeEnabled()): ?><p>Test mode. Use sample information only.</p><?php endif; ?>
        <form method="post" action="invitation.php" autocomplete="off">
            <input type="hidden" name="csrf" value="<?= e(staffCsrfToken()) ?>">
            <?php if ($invite): ?>
                <p><?= e($invite['host_name']) ?> · <?= e(displayIst($invite['scheduled_at'])) ?></p>
                <p>Expected departure · <?= e(displayIst($invite['expected_departure_at'])) ?></p>
                <?php if ($invite['instructions'] !== ''): ?><p><?= e($invite['instructions']) ?></p><?php endif; ?>
                <input type="hidden" name="token" value="<?= e($token) ?>">
                <label class="field">Full name<input name="name" value="<?= e($invite['full_name']) ?>" maxlength="100" required></label>
                <label class="field">Email (optional)<input type="email" name="email" value="<?= e($invite['contact_email'] ?? '') ?>" maxlength="254"></label>
                <label class="field"><a class="text-link" href="privacy.php">Visitor privacy notice</a></label>
                <button class="button primary" name="action" value="accept">Accept invitation</button>
            <?php else: ?>
                <label class="field" data-invitation-field>Invitation code
                    <input name="token" data-invitation-token required minlength="64" maxlength="64" autocomplete="off" spellcheck="false">
                </label>
                <button class="button primary" name="action" value="review">Review invitation</button>
            <?php endif; ?>
        </form>
    </div>
</section>
<script src="assets/js/staff-access.js" defer></script>
<?php pageEnd(); ?>
