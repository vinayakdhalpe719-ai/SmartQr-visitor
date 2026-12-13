<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';
$staff = requireStaff('operations');
require_once __DIR__ . '/../includes/layout.php';
require_once __DIR__ . '/../includes/operations.php';

try {
    $url = settingBaseUrl() . '/register.php';
} catch (RuntimeException) {
    authError(503, 'Configure the application base URL before printing the entrance QR.');
}
pageStart('Entrance QR', 'entrance', $staff);
?>
<section class="pass-shell site-container">
    <article class="panel pass-card"><div class="pass-main">
        <h1>Register your visit</h1>
        <?php organizationIdentity(publicOrganization()); ?>
        <p>Scan this entrance QR with your phone’s camera.</p>
        <div class="pass-qr" data-qr-url="<?= e($url) ?>"></div>
        <p class="pass-code"><a class="text-link" href="<?= e($url) ?>"><?= e($url) ?></a></p>
    </div></article>
    <div class="pass-actions print-hide"><a class="button secondary" href="../kiosk.php">Open reception kiosk</a><button class="button secondary" type="button" data-print><?= icon('printer') ?> Print entrance QR</button></div>
</section>
<script src="../assets/js/vendor/qrcode.js" defer></script>
<script src="../assets/js/qr.js" defer></script>
<?php pageEnd(true); ?>
