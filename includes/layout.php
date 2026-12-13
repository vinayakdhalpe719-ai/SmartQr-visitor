<?php
declare(strict_types=1);

require_once __DIR__ . '/web.php';

require_once __DIR__ . '/ui.php';
require_once __DIR__ . '/operations.php';

function organizationIdentity(array $organization): void
{
    if (empty($organization['name'])) {
        return;
    }
    ?>
    <div class="organization-identity">
        <?php if (is_string($organization['logo']) && preg_match('~\Adata:image/(png|jpeg);base64,[A-Za-z0-9+/=]+\z~D', $organization['logo'])): ?>
            <img width="44" height="44" src="<?= e($organization['logo']) ?>" alt="">
        <?php endif; ?>
        <span><strong><?= e($organization['name']) ?></strong>
            <?php if ($organization['facility'] !== ''): ?><small><?= e($organization['facility']) ?></small><?php endif; ?>
        </span>
    </div>
    <?php
}

function pageStart(string $title, string $active = '', ?array $staff = null, ?string $stylesheet = null, bool $publicNavigation = true): void
{
    $admin = $staff !== null;
    $prefix = $admin ? '../' : '';
    ?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="theme-color" content="<?= $admin ? '#151B24' : '#F4F0E7' ?>">
    <title><?= e($title) ?> | SmartVisit</title>
    <link rel="stylesheet" href="<?= $prefix ?>assets/css/style.css">
    <?php if ($stylesheet !== null): ?>
        <link rel="stylesheet" href="<?= $prefix ?>assets/css/<?= e($stylesheet) ?>">
    <?php endif; ?>
    <script src="<?= $prefix ?>assets/js/app.js" defer></script>
</head>
<body class="<?= $admin ? 'admin' : 'public' ?>">
<a class="skip-link" href="#main">Skip to content</a>
<?php if ($admin): ?>
    <aside class="sidebar" id="sidebar">
        <?php brand('../index.php'); ?>
        <div class="workspace">
            <span class="workspace-icon"><?= icon('building') ?></span>
            <?php $organization = publicOrganization(); ?>
            <?php if ($organization): organizationIdentity($organization); else: ?>
                <span><strong>Reception workspace</strong><small>Visitor management</small></span>
            <?php endif; ?>
        </div>
        <nav aria-label="Administration">
            <p class="nav-label">WORKSPACE</p>
            <?php
            $links = [
                'dashboard' => ['Dashboard', 'grid'],
                'visitors' => ['Visitor history', 'users'],
                'scanner' => ['Security workspace', 'scan'],
                'entrance' => ['Entrance QR', 'qr'],
                'visitor-operations' => ['Visitor operations', 'users'],
                'overdue' => ['Departure watch', 'clock'],
            ];
            if (staffCan($staff, 'accounts')) {
                $links['accounts'] = ['Staff accounts', 'shield'];
                $links['departments'] = ['Departments', 'building'];
            }
            if (staffCan($staff, 'reports')) {
                $links['reports'] = ['Reports', 'calendar'];
                $links['activity'] = ['Activity log', 'clock'];
                $links['organization'] = ['Organization settings', 'building'];
            }
            foreach ($links as $key => [$label, $symbol]): ?>
                <a class="nav-link <?= $active === $key ? 'active' : '' ?>" href="<?= $key ?>.php" <?= $active === $key ? 'aria-current="page"' : '' ?>>
                    <?= icon($symbol) ?> <?= e($label) ?>
                </a>
            <?php endforeach; ?>
        </nav>
        <div class="sidebar-bottom">
            <a class="nav-link<?= $active === 'profile' ? ' active' : '' ?>" href="profile.php"<?= $active === 'profile' ? ' aria-current="page"' : '' ?>><?= icon('shield') ?> Account settings</a>
            <a class="nav-link" href="../index.php"><?= icon('external') ?> Visitor site</a>
            <div class="account">
                <span class="avatar mint" aria-hidden="true"><?= icon('shield') ?></span>
                <span><strong><?= e($staff['display_name']) ?></strong><small><?= $staff['role'] === 'administrator' ? 'Administrator' : 'Security guard' ?></small></span>
            </div>
            <form class="logout-form" method="post" action="logout.php">
                <input type="hidden" name="csrf" value="<?= e(staffCsrfToken()) ?>">
                <button class="nav-link" type="submit"><?= icon('out') ?> Sign out</button>
            </form>
        </div>
    </aside>
    <div class="admin-shell">
        <header class="topbar">
            <div class="crumb">
                <button class="icon-button menu-button" type="button" aria-label="Open navigation" aria-controls="sidebar" aria-expanded="false"><?= icon('menu') ?></button>
                <span>Workspace</span><span class="crumb-divider">/</span><strong><?= e($title) ?></strong>
            </div>
            <span class="workspace-chip"><?= icon('shield') ?> Staff workspace</span>
        </header>
        <main id="main" class="admin-content" tabindex="-1">
<?php else: ?>
    <header class="site-header">
        <div class="site-container header-inner">
            <?php brand($prefix . 'index.php'); ?>
            <?php if ($publicNavigation): ?>
            <nav aria-label="Main navigation">
                <a href="<?= $prefix ?>index.php#how">How it works</a>
                <a class="button secondary compact" href="<?= $prefix ?>admin/login.php">Staff sign-in <?= icon('arrow') ?></a>
            </nav>
            <?php endif; ?>
        </div>
    </header>
    <main id="main" tabindex="-1">
<?php endif;
}

function pageEnd(bool $admin = false): void
{
    ?>
    </main>
    <?php if ($admin): ?>
        <footer class="admin-footer">SmartVisit <span>·</span> Visitor management</footer>
        </div>
    <?php else: ?>
        <footer class="site-footer"><div class="site-container">SmartVisit <span>·</span> Visitor management</div></footer>
    <?php endif; ?>
</body>
</html>
    <?php
}

function adminHeading(string $title, string $description, string $url = '', string $action = '', string $symbol = ''): void
{
    ?>
    <div class="page-heading">
        <div><h1><?= e($title) ?></h1><p><?= e($description) ?></p></div>
        <?php if ($url !== ''): ?>
            <a href="<?= e($url) ?>" class="button primary"><?= icon($symbol) ?> <?= e($action) ?></a>
        <?php endif; ?>
    </div>
    <?php
}
