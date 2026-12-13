<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';
$staff = requireStaff('accounts');
require_once __DIR__ . '/../includes/layout.php';
require_once __DIR__ . '/../includes/operations.php';
try {
    $events = operationQuery(connectDatabase(), 'SELECT l.action, l.visit_id, l.created_at, a.display_name
        FROM activity_logs l LEFT JOIN admins a ON a.id = l.admin_id ORDER BY l.id DESC LIMIT 100')->fetchAll();
} catch (RuntimeException) {
    staffServiceUnavailable();
}
pageStart('Activity log', 'activity', $staff);
adminHeading('Activity log', 'The most recent 100 activity events. Times use IST.');
?>
<section class="panel table-scroll" tabindex="0" role="region" aria-label="Activity records">
    <?php if (!$events): ?><div class="empty-state"><p>No events recorded.</p></div><?php else: ?>
        <table><thead><tr><th scope="col">Action</th><th scope="col">Staff</th><th scope="col">Visit</th><th scope="col">Time</th></tr></thead>
            <tbody><?php foreach ($events as $event): ?>
                <tr><td><?= e(str_replace('_', ' ', $event['action'])) ?></td><td><?= e($event['display_name'] ?? '—') ?></td>
                    <td><?php if ($event['visit_id'] !== null): ?><a class="text-link" href="visit.php?id=<?= (int) $event['visit_id'] ?>">View visit</a><?php else: ?>—<?php endif; ?></td>
                    <td><?= e(displayIst($event['created_at'])) ?></td></tr>
            <?php endforeach; ?></tbody>
        </table>
    <?php endif; ?>
</section>
<?php pageEnd(true); ?>
