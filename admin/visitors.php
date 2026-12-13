<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';
$staff = requireStaff('operations');
require_once __DIR__ . '/../includes/layout.php';
require_once __DIR__ . '/../includes/visits.php';

$filters = visitFilters($_GET);
$page = filter_var($_GET['page'] ?? '1', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 100000]]) ?: 1;
try {
    [$visits, $total] = visitResults(connectDatabase(), $filters, 20, ($page - 1) * 20);
} catch (RuntimeException) {
    staffServiceUnavailable();
}

pageStart('Visitor history', 'visitors', $staff);
adminHeading('Visitor history', 'Search and manage visits. Registration times and date filters use IST.', 'register.php', 'Register a visitor', 'users');
?>
<section class="panel visit-panel">
    <?php visitFilterForm($filters); ?>
    <?php visitTable($visits, 'Visitor records'); ?>
    <nav class="table-caption action-row" aria-label="Visitor pages">
        <span><?= $total ?> total visits · Page <?= $page ?></span>
        <?php if ($page > 1): ?><a class="text-link" href="?<?= e(http_build_query($filters + ['page' => $page - 1])) ?>">Previous page</a><?php endif; ?>
        <?php if ($page * 20 < $total): ?><a class="text-link" href="?<?= e(http_build_query($filters + ['page' => $page + 1])) ?>">Next page</a><?php endif; ?>
    </nav>
</section>
<?php pageEnd(true); ?>
