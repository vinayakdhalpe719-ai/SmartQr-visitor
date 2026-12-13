<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/layout.php';
pageStart('Privacy notice');
?>
<article class="site-container privacy-layout">
    <header>
        <p class="eyebrow">SmartVisit · Visitor privacy</p>
        <h1>Privacy notice</h1>
        <p>How SmartVisit handles visitor and attendance information.</p>
    </header>
    <div class="privacy-sections">
        <section>
            <h2>What registration records</h2>
            <p>SmartVisit records your name, who you are visiting, the purpose of your visit, and registration and attendance times. Organization and email are optional. Your email stays with this visit record. SmartVisit does not send visitor email in this release.</p>
        </section>
        <section>
            <h2>Who can see your visit</h2>
            <p>Authorized staff can view visit history. Share your private pass and manual code only with reception. The scanner decodes camera images in the browser after staff start it.</p>
        </section>
        <?php $organization = publicOrganization(); ?>
        <?php if (!empty($organization['privacy_contact'])): ?>
            <section><h2>Privacy contact</h2><p><?= e($organization['privacy_contact']) ?></p></section>
        <?php endif; ?>
        <section>
            <h2>Sessions and retention</h2>
            <p>On a personal device, you can choose to remember your name, organization and optional email for up to 30 days. Use Forget this device to revoke that browser credential. Shared kiosk mode does not use remembered details. Staff may create scheduled invitations, individual passes for groups, and revocable recurring credentials. Reception verifies each arrival and records its actual attendance.</p>
            <p>SmartVisit uses a session cookie and records access events for security. The hosting provider may keep service logs. The project operator controls retention. Your organization determines how long it keeps records. Contact the organization you visited through its usual privacy or reception channel to request access, correction, or deletion.</p>
        </section>
    </div>
</article>
<?php pageEnd(); ?>
