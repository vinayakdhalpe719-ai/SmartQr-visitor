<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';
$staff = requireStaff('operations');
require_once __DIR__ . '/../includes/layout.php';
require_once __DIR__ . '/../includes/visits.php';
require_once __DIR__ . '/../includes/visit-insights.php';

try {
    $db = connectDatabase();
    $now = venueNow();
    $today = $now->format('Y-m-d');
    [$start, $end] = venueDayUtc($today);
    $summary = visitSummary($db, visitFilters(['from' => $today, 'to' => $today]));
    $summary['inside'] = operationQuery($db, "SELECT COUNT(*) FROM visits WHERE status = 'checked_in'")->fetchColumn();
    $analytics = null;
    if (staffCan($staff, 'reports')) {
        [$analytics] = visitorAnalytics($db, visitFilters(['from' => $today, 'to' => $today]), false);
    }
    $departures = operationQuery($db, 'SELECT COUNT(*) AS total,
        ROUND(AVG(TIMESTAMPDIFF(MINUTE, checked_in_at, checked_out_at)), 1) AS average_minutes
        FROM visits WHERE checked_out_at >= ? AND checked_out_at < ?', [$start, $end])->fetch();
    $summary['checked_out'] = $departures['total'];
    $summary['average_minutes'] = $departures['average_minutes'];
    [$visits] = visitResults($db, visitFilters([]), 6);

    $trends = [];
    for ($days = 6; $days >= 0; $days--) {
        $date = $now->modify("-$days days")->format('Y-m-d');
        $trends[$date] = operationQuery($db, 'SELECT COUNT(*) FROM visits
            WHERE created_at >= ? AND created_at < ?', venueDayUtc($date))->fetchColumn();
    }
    $purposes = operationQuery($db, 'SELECT purpose, COUNT(*) AS total FROM visits
        WHERE created_at >= ? AND created_at < ?
        GROUP BY purpose ORDER BY total DESC, purpose', [$start, $end])->fetchAll(PDO::FETCH_KEY_PAIR);
    $activity = operationQuery($db, 'SELECT action, visit_id, created_at FROM activity_logs
        WHERE visit_id IS NOT NULL ORDER BY id DESC LIMIT 6')->fetchAll();
} catch (RuntimeException) {
    staffServiceUnavailable();
}
pageStart('Dashboard', 'dashboard', $staff);
adminHeading('Dashboard', 'Live visitor activity. Times use IST. Daily visit counts are based on registration time.', 'scanner.php', 'Scan a QR pass', 'scan');
visitSummaryCards($summary, [
    'total' => 'Registered today', 'inside' => 'Currently inside', 'pending' => 'Pending today',
    'checked_out' => 'Checked out today', 'rejected' => 'Rejected today',
    'cancelled' => 'Cancelled today', 'average_minutes' => 'Average duration of today’s checkouts (min)',
]);
?>
<?php if ($analytics !== null): ?>
<section class="panel form-card">
    <h2>Today’s visitor operations</h2>
    <dl class="pass-details">
        <?php foreach (['pending_approval' => 'Pending approvals', 'awaiting' => 'Approved awaiting arrival',
            'upcoming' => 'Upcoming among today’s registrations', 'overdue' => 'Overdue among today’s registrations',
            'returning_count' => 'Recognized returning', 'new_count' => 'Without recognition'] as $key => $label): ?>
            <div><dt><?= e($label) ?></dt><dd><?= (int) $analytics[$key] ?></dd></div>
        <?php endforeach; ?>
    </dl>
    <a class="text-link" href="reports.php">Filter visitor analytics</a>
</section>
<?php endif; ?>
<div class="scanner-grid">
    <section class="panel form-card"><h2>Last seven days</h2><dl class="pass-details">
        <?php foreach ($trends as $date => $count): ?>
            <div><dt><?= e($date) ?></dt><dd><?= (int) $count ?></dd></div>
        <?php endforeach; ?>
    </dl></section>
    <section class="panel form-card"><h2>Today by purpose</h2>
        <?php if (!$purposes): ?><p>No visits today.</p><?php endif; ?>
        <dl class="pass-details">
            <?php foreach ($purposes as $purpose => $count): ?>
                <div><dt><?= e($purpose) ?></dt><dd><?= (int) $count ?></dd></div>
            <?php endforeach; ?>
        </dl>
    </section>
</div>
<section class="panel visit-panel"><?php visitTable($visits, 'Recent visits'); ?></section>
<section class="panel form-card">
    <h2>Recent visitor activity</h2>
    <?php if (!$activity): ?><p>No visitor activity recorded.</p><?php endif; ?>
    <?php foreach ($activity as $event): ?>
        <p><a class="text-link" href="visit.php?id=<?= (int) $event['visit_id'] ?>"><?= e(str_replace('_', ' ', $event['action'])) ?></a> · <?= e(displayIst($event['created_at'])) ?></p>
    <?php endforeach; ?>
</section>
<?php pageEnd(true); ?>
