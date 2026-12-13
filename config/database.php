<?php
declare(strict_types=1);

require_once __DIR__ . '/settings.php';

/**
 * Open a MySQL connection using the current process environment.
 *
 * @throws RuntimeException if configuration or connection setup fails
 */
function connectDatabase(): PDO
{
    if (!extension_loaded('pdo_mysql')) {
        throw new RuntimeException('Enable the PHP pdo_mysql extension.');
    }

    $host = appSetting('DB_HOST') ?: '127.0.0.1';
    $portValue = appSetting('DB_PORT');
    $port = filter_var($portValue === false ? '3306' : $portValue, FILTER_VALIDATE_INT, [
        'options' => ['min_range' => 1, 'max_range' => 65535],
    ]);
    $database = appSetting('DB_NAME') ?: 'smartvisit';
    $user = appSetting('DB_USER');
    $password = appSetting('DB_PASSWORD');

    if (!preg_match('/\A[A-Za-z0-9_.:-]+\z/', $host)
        || $port === false
        || !preg_match('/\A[A-Za-z0-9_]{1,64}\z/', $database)
    ) {
        throw new RuntimeException('Check DB_HOST, DB_PORT, and DB_NAME.');
    }
    if ($user === false || trim($user) === '' || $password === false || $password === '') {
        throw new RuntimeException('Set DB_USER and DB_PASSWORD for a dedicated MySQL account.');
    }

    $options = [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
        PDO::ATTR_TIMEOUT => 5,
    ];
    $ca = appSetting('DB_SSL_CA');
    if ($ca !== false && $ca !== '') {
        if (!is_file($ca) || !is_readable($ca)) {
            throw new RuntimeException('DB_SSL_CA must point to a readable CA file.');
        }
        $options[PDO::MYSQL_ATTR_SSL_CA] = $ca;
        $options[PDO::MYSQL_ATTR_SSL_VERIFY_SERVER_CERT] = true;
    }

    try {
        $connection = new PDO(
            "mysql:host=$host;port=$port;dbname=$database;charset=utf8mb4",
            $user,
            $password,
            $options
        );
        $connection->exec("SET time_zone = '+00:00'");
        return $connection;
    } catch (PDOException $exception) {
        // Keep connection arguments and raw driver messages out of CLI and web output.
        $code = $exception->errorInfo[1] ?? 0;
        $description = match ($code) {
            1044, 1045 => 'Check the database account credentials and permissions.',
            1049 => 'Import database/schema.sql and check DB_NAME.',
            2002, 2003 => 'Check that MySQL is running and reachable at DB_HOST and DB_PORT.',
            default => 'Check MySQL configuration and server logs.',
        };
        throw new RuntimeException("MySQL connection failed. $description");
    }
}
