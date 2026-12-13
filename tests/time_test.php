<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/time.php';

function expectTime(mixed $actual, mixed $expected): void
{
    if ($actual !== $expected) {
        throw new RuntimeException('Expected ' . json_encode($expected) . ', got ' . json_encode($actual));
    }
}

foreach (['UTC', 'America/Los_Angeles', 'Asia/Kolkata'] as $default) {
    date_default_timezone_set($default);
    expectTime(displayIst('2026-12-10 18:29:59'), '10 Dec 2026, 23:59:59 IST');
    expectTime(displayIst('2026-12-10 18:30:00'), '11 Dec 2026, 00:00:00 IST');
    expectTime(displayIst(null), null);
    expectTime(venueNow(utcInstant('2026-12-31 23:00:00'))->format('Y-m-d'), '2027-01-01');
    expectTime(venueDayUtc('2026-12-11'), ['2026-12-10 18:30:00', '2026-12-11 18:30:00']);
    expectTime(utcSql(venueNow(utcInstant('2026-12-10 18:30:00'))), '2026-12-10 18:30:00');
}
echo "PASS IST formatting, day/year rollover, UTC bounds and PHP timezone independence\n";
