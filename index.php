<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/layout.php';

pageStart('Visitor check-in');
?>
<section class="hero">
    <div class="site-container hero-layout">
        <div>
            <p class="eyebrow">SmartVisit · Visitor management</p>
            <h1>Visiting today?</h1>
            <p>Register your visit, then show your digital pass to reception when you arrive.</p>
            <div class="hero-actions">
                <a href="register.php" class="button primary">Register a visit <?= icon('arrow') ?></a>
                <a href="privacy.php" class="text-link">Privacy notice</a>
            </div>
        </div>
        <section id="how" class="arrival-guide" aria-labelledby="arrival-title">
            <h2 id="arrival-title">At reception</h2>
            <ol>
                <li><strong>Register</strong><p>Enter a name, host and purpose to create your pass.</p></li>
                <li><strong>Show your pass</strong><p>Open the QR on your phone or bring a printed copy. Use the temporary manual code if your ticket shows one.</p></li>
                <li><strong>Wait for verification</strong><p>Staff confirm the visit before recording your arrival.</p></li>
            </ol>
        </section>
    </div>
</section>
<?php pageEnd(); ?>
