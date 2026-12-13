<?php
declare(strict_types=1);

function departureDeadlineSql(): string
{
    return 'COALESCE(v.expected_departure_at, DATE_ADD(v.checked_in_at,
        INTERVAL NULLIF(o.overstay_minutes, 0) MINUTE))';
}

function occupancyDepartureRows(PDO $db, bool $overdueOnly = true): array
{
    $deadline = departureDeadlineSql();
    $boundary = $overdueOnly ? 'UTC_TIMESTAMP()' : 'UTC_TIMESTAMP() + INTERVAL 15 MINUTE';
    return operationQuery($db, "SELECT v.id, p.full_name, v.host_name, v.checked_in_at, $deadline AS deadline
        FROM visits v JOIN visitors p ON p.id=v.visitor_id LEFT JOIN organization_settings o ON o.id=1
        WHERE v.status='checked_in' AND $deadline <= $boundary ORDER BY deadline LIMIT 100")->fetchAll();
}

function visitorAnalytics(PDO $db, array $filters, bool $includeBuckets = true): array
{
    [$filter, $parameters] = visitWhere($filters);
    $from = ' FROM visits v JOIN visitors p ON p.id=v.visitor_id LEFT JOIN organization_settings o ON o.id=1';
    $deadline = departureDeadlineSql();
    $totals = operationQuery($db, "SELECT
        COUNT(*) AS registrations,
        COUNT(CASE WHEN v.status='pending' AND v.approved_at IS NULL AND v.qr_revoked_at IS NULL AND v.qr_expires_at > UTC_TIMESTAMP() THEN 1 END) AS pending_approval,
        COUNT(CASE WHEN v.status='pending' AND v.approved_at IS NOT NULL AND v.qr_revoked_at IS NULL AND v.qr_expires_at > UTC_TIMESTAMP() THEN 1 END) AS awaiting,
        COUNT(CASE WHEN v.status='checked_in' THEN 1 END) AS inside_count,
        COUNT(CASE WHEN v.status='checked_out' THEN 1 END) AS completed,
        COUNT(CASE WHEN v.status='pending' AND v.scheduled_at > UTC_TIMESTAMP() AND v.qr_revoked_at IS NULL AND v.qr_expires_at > UTC_TIMESTAMP() THEN 1 END) AS upcoming,
        COUNT(CASE WHEN v.status='checked_in' AND $deadline <= UTC_TIMESTAMP() THEN 1 END) AS overdue,
        COUNT(CASE WHEN v.is_returning=1 THEN 1 END) AS returning_count,
        COUNT(CASE WHEN v.is_returning=0 THEN 1 END) AS new_count,
        ROUND(AVG(CASE WHEN v.status='checked_out' THEN TIMESTAMPDIFF(MINUTE,v.checked_in_at,v.checked_out_at) END),1) AS average_minutes"
        . $from . $filter, $parameters)->fetch();
    if (!$includeBuckets) {
        return [$totals, []];
    }
    $buckets = [];
    foreach ([
        'Hours (IST)' => 'HOUR(DATE_ADD(v.created_at, INTERVAL 330 MINUTE))',
        'Days (IST)' => 'DATE(DATE_ADD(v.created_at, INTERVAL 330 MINUTE))',
        'Departments' => "COALESCE(v.department_name, 'Unassigned')",
    ] as $label => $expression) {
        $buckets[$label] = operationQuery($db, "SELECT $expression AS bucket, COUNT(*) AS total"
            . $from . $filter . ' GROUP BY bucket ORDER BY bucket DESC LIMIT 100', $parameters)->fetchAll();
    }
    return [$totals, $buckets];
}

function anonymizeRetainedVisitors(PDO $db, string $actor): void
{
    operationTransaction($db, function () use ($db, $actor): void {
        requireLockedAdministrator(lockedStaff($db), $actor);
        $days = (int) (organizationSettings($db)['retention_days'] ?? 0);
        if ($days === 0) {
            throw new DomainException('Set a visitor retention period in Organization settings first.');
        }
        $cutoff = utcSql(venueNow()->modify("-$days days"));
        $ids = operationQuery($db, "SELECT v.visitor_id FROM visits v JOIN visitors p ON p.id=v.visitor_id
            WHERE p.anonymized_at IS NULL GROUP BY v.visitor_id
            HAVING MAX(COALESCE(v.checked_out_at, v.created_at)) < ?
               AND COUNT(CASE WHEN v.status IN ('pending','checked_in') THEN 1 END)=0
            ORDER BY v.visitor_id LIMIT 100", [$cutoff])->fetchAll(PDO::FETCH_COLUMN);
        foreach ($ids as $id) {
            $visits = operationQuery($db, 'SELECT id,status,created_at,checked_out_at FROM visits WHERE visitor_id=? FOR UPDATE', [$id])->fetchAll();
            foreach ($visits as $visit) {
                if (in_array($visit['status'], ['pending','checked_in'], true)
                    || ($visit['checked_out_at'] ?? $visit['created_at']) >= $cutoff) {
                    continue 2;
                }
            }
            operationQuery($db, "UPDATE visitors SET full_name='Anonymized visitor', organization=NULL, email=NULL,
                anonymized_at=UTC_TIMESTAMP() WHERE id=?", [$id]);
            operationQuery($db, 'DELETE FROM returning_devices WHERE visitor_id=?', [$id]);
            foreach ($visits as $visit) {
                operationQuery($db, 'DELETE FROM visit_pass_codes WHERE visit_id=?', [$visit['id']]);
                operationQuery($db, 'UPDATE visits SET contact_email=NULL, custom_reason=NULL, qr_token_hash=NULL,
                    qr_expires_at=NULL, qr_revoked_at=UTC_TIMESTAMP() WHERE id=?', [$visit['id']]);
                operationQuery($db, "UPDATE visitor_invitations SET full_name='Anonymized visitor', contact_email=NULL,
                    instructions=NULL, custom_reason=NULL WHERE accepted_visit_id=?", [$visit['id']]);
            }
        }
        operationQuery($db, "UPDATE visitor_invitations SET full_name='Anonymized visitor', contact_email=NULL,
            instructions=NULL, custom_reason=NULL WHERE accepted_visit_id IS NULL AND expires_at < ?
            AND full_name <> 'Anonymized visitor' LIMIT 100", [$cutoff]);
        operationEvent($db, 'visitor_retention_applied', $actor);
    });
}
