<?php
declare(strict_types=1);

function e(string $value): string
{
    return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function icon(string $name, string $class = ''): string
{
    $paths = [
        'qr' => '<rect x="3" y="3" width="6" height="6" rx="1"/><rect x="15" y="3" width="6" height="6" rx="1"/><rect x="3" y="15" width="6" height="6" rx="1"/><path d="M15 15h2v2h4m-6 4h3m3-1v1M12 5v3m-7 4h3m5 0h5m3-1v2"/>',
        'grid' => '<rect x="3" y="3" width="7" height="7" rx="1.4"/><rect x="14" y="3" width="7" height="7" rx="1.4"/><rect x="3" y="14" width="7" height="7" rx="1.4"/><rect x="14" y="14" width="7" height="7" rx="1.4"/>',
        'users' => '<path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2m20 0v-2a4 4 0 0 0-3-3.9M16 3.1a4 4 0 0 1 0 7.8"/><circle cx="9" cy="7" r="4"/>',
        'scan' => '<path d="M4 8V5a1 1 0 0 1 1-1h3m8 0h3a1 1 0 0 1 1 1v3m0 8v3a1 1 0 0 1-1 1h-3m-8 0H5a1 1 0 0 1-1-1v-3m0-4h16"/>',
        'arrow' => '<path d="M4 12h15m-6-6 6 6-6 6"/>',
        'external' => '<path d="M13 5h6v6m0-6-9 9m8 0v5H5V6h5"/>',
        'in' => '<path d="M14 4h5v16h-5M3 12h12m-5-5 5 5-5 5"/>',
        'out' => '<path d="M10 4H5v16h5m0-8h11m-5-5 5 5-5 5"/>',
        'clock' => '<circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/>',
        'search' => '<circle cx="10.5" cy="10.5" r="5.5"/><path d="m15 15 5 5"/>',
        'calendar' => '<rect x="3" y="5" width="18" height="16" rx="2"/><path d="M7 3v4m10-4v4M3 10h18"/>',
        'chevron' => '<path d="m6 9 6 6 6-6"/>',
        'menu' => '<path d="M4 6h16M4 12h16M4 18h16"/>',
        'close' => '<path d="m6 6 12 12M18 6 6 18"/>',
        'alert' => '<circle cx="12" cy="12" r="9"/><path d="M12 7v6m0 4h.01"/>',
        'check' => '<path d="m5 12 4 4L19 6"/>',
        'shield' => '<path d="m12 22 2-1c4-2 6-5 6-9V5l-8-3-8 3v7c0 4 2 7 6 9z"/><path d="m9 12 2 2 4-4"/>',
        'building' => '<path d="M3 21h18M5 21V5l9-2v18m0-13h5v13M8 8h3m-3 4h3m-3 4h3"/>',
        'printer' => '<path d="M7 8V3h10v5m0 9h4V8H3v9h4m0-4h10v8H7zM6 11h1"/>',
        'info' => '<circle cx="12" cy="12" r="9"/><path d="M12 11v5m0-8h.01"/>',
        'camera' => '<path d="M3 7h4l2-3h6l2 3h4v13H3z"/><circle cx="12" cy="13" r="3"/>',
        'lock' => '<rect x="5" y="10" width="14" height="11" rx="2"/><path d="M8 10V7a4 4 0 0 1 8 0v3m-4 3v4"/>',
    ];

    return '<svg class="' . e($class) . '" width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' . ($paths[$name] ?? '') . '</svg>';
}

function brand(string $url): void
{
    ?>
    <a class="brand" href="<?= e($url) ?>">
        <span class="brand-mark"><?= icon('qr') ?></span>
        <span>SmartVisit</span>
    </a>
    <?php
}

function statusBadge(string $status): void
{
    $class = match ($status) {
        'Checked in' => 'mint',
        'Checked out' => 'slate',
        default => 'amber',
    };
    ?>
    <span class="badge <?= $class ?>"><span></span><?= e($status) ?></span>
    <?php
}
