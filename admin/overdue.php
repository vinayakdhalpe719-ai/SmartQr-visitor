<?php
declare(strict_types=1);
require_once __DIR__ . '/../includes/auth.php';
$staff = requireStaff('operations');
require_once __DIR__ . '/../includes/layout.php';
require_once __DIR__ . '/../includes/visit-insights.php';
try {
    $overdueOnly = ($_GET['window'] ?? '') !== 'approaching';
    $rows = occupancyDepartureRows(connectDatabase(), $overdueOnly);
} catch (RuntimeException) {
    staffServiceUnavailable();
}
pageStart('Departure watch', 'overdue', $staff);
adminHeading('Departure watch', 'Operational reminders for checked-in visits. Confirm actual departures at reception.');
?>
<section class="panel form-card">
    <form method="get" class="filter-form">
        <label class="field">Departure filter<select name="window">
            <option value="overdue">Overdue</option>
            <option value="approaching"<?= !$overdueOnly ? ' selected' : '' ?>>Overdue or due within 15 minutes</option>
        </select></label>
        <button class="button secondary">Apply filter</button>
    </form>
    <?php if (!$rows): ?><p>No visits match this departure filter.</p><?php endif; ?>
    <ul><?php foreach ($rows as $row): ?>
        <li><a class="text-link" href="visit.php?id=<?= (int) $row['id'] ?>"><?= e($row['full_name']) ?></a>
            · <?= e($row['host_name']) ?> · <?= e(displayIst($row['deadline'])) ?>
            · <?= utcInstant($row['deadline'])->getTimestamp() <= time() ? 'Overdue' : 'Departure approaching' ?></li>
    <?php endforeach; ?></ul>
</section>
<?php pageEnd(true); ?>
