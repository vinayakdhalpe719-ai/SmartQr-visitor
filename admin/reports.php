<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';
$staff = requireStaff('reports');
require_once __DIR__ . '/../includes/layout.php';
require_once __DIR__ . '/../includes/visits.php';
require_once __DIR__ . '/../includes/visit-insights.php';

function reportCsvCell(mixed $value): string
{
    $text = (string) $value;
    return preg_match('/\A(?:[\t\r\n]|\s*[=+@＝＋＠－-])/u', $text) ? "'" . $text : $text;
}

$filters = visitFilters($_GET);
try {
    $db = connectDatabase();
    if (($_GET['export'] ?? '') === 'csv') {
        [$where, $params] = visitWhere($filters);
        $db->setAttribute(PDO::MYSQL_ATTR_USE_BUFFERED_QUERY, false);
        $rows = operationQuery($db, 'SELECT v.reference_code, p.full_name, p.organization, v.host_name,
            v.purpose, v.custom_reason, v.visit_date, v.created_at, v.status, v.checked_in_at, v.checked_out_at,
            TIMESTAMPDIFF(MINUTE, v.checked_in_at, v.checked_out_at) AS duration
            FROM visits v JOIN visitors p ON p.id = v.visitor_id' . $where . ' ORDER BY v.created_at DESC, v.id DESC', $params);
        header('Content-Type: text/csv; charset=UTF-8');
        header('Content-Disposition: attachment; filename="smartvisit-report.csv"');
        $out = fopen('php://output', 'wb');
        fputcsv($out, ['Reference', 'Visitor', 'Organization', 'Host', 'Purpose', 'Custom reason', 'Recorded visit date', 'Registered (IST)',
            'Status', 'Check-in (IST)', 'Checkout (IST)', 'Duration (min)'], ',', '"', '');
        foreach ($rows as $row) {
            foreach (['created_at', 'checked_in_at', 'checked_out_at'] as $column) {
                $row[$column] = displayIst($row[$column]);
            }
            fputcsv($out, array_map('reportCsvCell', $row), ',', '"', '');
        }
        fclose($out);
        exit;
    }
    [$insights, $buckets] = visitorAnalytics($db, $filters);
    if (($_GET['export'] ?? '') === 'analytics') {
        header('Content-Type: text/csv; charset=UTF-8');
        header('Content-Disposition: attachment; filename="smartvisit-analytics.csv"');
        $output = fopen('php://output', 'wb');
        fputcsv($output, ['Category', 'Metric', 'Value'], ',', '"', '');
        foreach ($insights as $label => $value) {
            fputcsv($output, ['Totals', $label, $value], ',', '"', '');
        }
        foreach ($buckets as $category => $rows) {
            foreach ($rows as $row) {
                fputcsv($output, array_map('reportCsvCell', [$category, $row['bucket'], $row['total']]), ',', '"', '');
            }
        }
        fclose($output);
        exit;
    }
    $summary = visitSummary($db, $filters);
    [$visits] = visitResults($db, $filters, 20);
} catch (RuntimeException) {
    staffServiceUnavailable();
}
pageStart('Reports', 'reports', $staff);
adminHeading('Reports', 'Filter records by registration date in IST and export the results.');
?>
<section class="panel visit-panel"><?php visitFilterForm($filters, true); ?></section>
<?php visitSummaryCards($summary, [
    'total' => 'Visits', 'pending' => 'Pending', 'checked_in' => 'Checked in',
    'checked_out' => 'Checked out', 'rejected' => 'Rejected', 'cancelled' => 'Cancelled',
    'average_minutes' => 'Average duration (min)',
]); ?>
<section class="panel form-card">
    <h2>Visitor analytics</h2>
    <p>Filters apply to the visit’s registration date in IST. Status and departure counts reflect its current state.</p>
    <a class="text-link" href="?<?= e(http_build_query(array_merge($filters, ['export' => 'analytics']))) ?>">Export analytics CSV</a>
    <dl class="pass-details"><?php foreach ([
        'Pending approvals' => 'pending_approval', 'Approved awaiting arrival' => 'awaiting', 'Currently inside' => 'inside_count',
        'Completed visits' => 'completed', 'Upcoming scheduled visits' => 'upcoming', 'Overdue visits' => 'overdue',
        'Recognized returning' => 'returning_count', 'Without recognition' => 'new_count',
    ] as $label => $key): ?><div><dt><?= e($label) ?></dt><dd><?= (int) $insights[$key] ?></dd></div><?php endforeach; ?></dl>
    <?php foreach ($buckets as $label => $rows): ?>
        <details><summary><?= e($label) ?></summary>
            <?php if (!$rows): ?><p>No data in this period.</p><?php endif; ?>
            <dl class="pass-details"><?php foreach ($rows as $row): ?>
                <div><dt><?= e((string) $row['bucket']) ?></dt><dd><?= (int) $row['total'] ?></dd></div>
            <?php endforeach; ?></dl>
        </details>
    <?php endforeach; ?>
</section>
<section class="panel visit-panel"><?php visitTable($visits, 'First 20 matching visits'); ?></section>
<?php pageEnd(true); ?>
