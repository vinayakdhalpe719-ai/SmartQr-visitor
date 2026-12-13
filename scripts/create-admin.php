<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require_once __DIR__ . '/../includes/staff.php';

if ($argc < 3 || $argc > 4) {
    fwrite(STDERR, 'Usage: php scripts/create-admin.php <email> <display-name> [administrator|security_guard]' . PHP_EOL);
    exit(1);
}

$role = $argv[3] ?? 'administrator';
if (!in_array($role, ['administrator', 'security_guard'], true)) {
    fwrite(STDERR, "Role must be administrator or security_guard.\n");
    exit(1);
}

$email = strtolower(trim($argv[1]));
$displayName = trim($argv[2]);
if (strlen($email) > 254 || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
    fwrite(STDERR, "Enter a valid email address of up to 254 bytes.\n");
    exit(1);
}
if (preg_match('/\A.{1,100}\z/us', $displayName) !== 1) {
    fwrite(STDERR, "Enter a valid display name of 1 to 100 characters.\n");
    exit(1);
}
if (stream_isatty(STDIN)) {
    fwrite(STDERR, "Pipe one password from a hidden prompt. See the setup instructions in README.md.\n");
    exit(1);
}

$input = fgets(STDIN, 76);
$password = $input === false ? '' : rtrim($input, "\r\n");
if (strlen($password) < 12 || strlen($password) > 72 || str_contains($password, "\0")) {
    fwrite(STDERR, "Use a password of 12 to 72 bytes with no null bytes.\n");
    exit(1);
}

try {
    addStaffAccount(connectDatabase(), $email, $displayName, $password, $role);
    unset($input, $password);
    fwrite(STDOUT, "Staff account created.\n");
} catch (DomainException $exception) {
    fwrite(STDERR, $exception->getMessage() . PHP_EOL);
    exit(1);
} catch (PDOException) {
    fwrite(STDERR, "Unable to create the account. Check database permissions.\n");
    exit(1);
} catch (RuntimeException $exception) {
    fwrite(STDERR, $exception->getMessage() . PHP_EOL);
    exit(1);
}
