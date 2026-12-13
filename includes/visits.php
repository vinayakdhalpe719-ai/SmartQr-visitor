<?php
declare(strict_types=1);

require_once __DIR__ . '/operations.php';

function visitFilterForm(array $filters, bool $export = false): void
{
    ?>
    <form class="filter-form" method="get">
        <label class="field">Visitor, host or reference<input type="search" name="q" maxlength="100" value="<?= e($filters['q']) ?>"></label>
        <label class="field">Status<select name="status"><option value="">All statuses</option>
            <?php foreach (VISIT_STATUSES as $value => $label): ?>
                <option value="<?= e($value) ?>" <?= $filters['status'] === $value ? 'selected' : '' ?>><?= e($label) ?></option>
            <?php endforeach; ?>
        </select></label>
        <label class="field">Registered from (IST)<input type="date" name="from" value="<?= e($filters['from']) ?>"></label>
        <label class="field">Registered through (IST)<input type="date" name="to" value="<?= e($filters['to']) ?>"></label>
        <button class="button secondary" type="submit">Apply filters</button>
        <?php if ($export): ?>
            <a class="button secondary" href="?<?= e(http_build_query($filters + ['export' => 'csv'])) ?>">Export CSV</a>
        <?php endif; ?>
    </form>
    <?php
}

function visitTable(array $records, string $title): void
{
    ?>
    <div class="panel-heading"><h2><?= e($title) ?></h2></div>
    <?php if ($records === []): ?>
        <div class="empty-state"><h3>No visits found</h3><p>Register a visit or adjust the filters.</p></div>
    <?php else: ?>
        <div class="table-scroll" tabindex="0" role="region" aria-label="Visit records">
            <table>
                <thead><tr><th scope="col">Visitor</th><th scope="col">Host</th><th scope="col">Purpose</th><th scope="col">Registered (IST)</th><th scope="col">Status</th><th scope="col">Visit</th></tr></thead>
                <tbody>
                <?php foreach ($records as $visit): ?>
                    <tr>
                        <td><strong><?= e($visit['full_name']) ?></strong><br><?= e($visit['organization'] ?? '') ?></td>
                        <td><?= e($visit['host_name']) ?></td>
                        <td><?= e($visit['purpose']) ?><?php if ($visit['custom_reason'] !== null): ?><br><?= e($visit['custom_reason']) ?><?php endif; ?></td>
                        <td class="time-cell"><?= e(displayIst($visit['created_at'])) ?></td>
                        <td><?php statusBadge(VISIT_STATUSES[$visit['status']]); ?></td>
                        <td><a class="text-link" href="visit.php?id=<?= (int) $visit['id'] ?>"><?= e($visit['reference_code'] ?? 'View details') ?></a></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
    <?php
}

function visitSummaryCards(array $summary, array $labels): void
{
    ?>
    <div class="stats-grid">
        <?php foreach ($labels as $key => $label): ?>
            <article class="panel metric"><h3><?= e($label) ?></h3><strong><?= e((string) ($summary[$key] ?? 0)) ?></strong></article>
        <?php endforeach; ?>
    </div>
    <?php
}
