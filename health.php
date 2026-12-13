<?php
declare(strict_types=1);

require_once __DIR__ . '/config/database.php';

header('Content-Type: text/plain; charset=UTF-8');
header('Cache-Control: no-store');
try {
    $db = connectDatabase();
    $db->query('SELECT reference_code, custom_reason, contact_email FROM visits LIMIT 1');
    echo "ok\n";
} catch (RuntimeException) {
    http_response_code(503);
    echo "unavailable\n";
}
