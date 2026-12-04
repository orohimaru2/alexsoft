<?php
declare(strict_types=1);

function databaseConfig(): array
{
    $configFile = dirname(__DIR__, 2) . '/database.php';
    $config = is_file($configFile) ? require $configFile : [];
    if (getenv('SOFTLINE_DB_DSN')) {
        $config['dsn'] = getenv('SOFTLINE_DB_DSN');
        $config['user'] = getenv('SOFTLINE_DB_USER');
        $config['password'] = getenv('SOFTLINE_DB_PASSWORD');
    }

    return $config;
}

function database(): PDO
{
    $config = databaseConfig();
    $dsn = $config['dsn'] ?? '';
    $user = $config['user'] ?? '';
    if (!str_starts_with($dsn, 'pgsql:') || !$user) {
        error_log('Softline database: PostgreSQL DSN or database user is missing.');
        throw new RuntimeException('PostgreSQL configuration is missing.');
    }
    if (!in_array('pgsql', PDO::getAvailableDrivers(), true)) {
        error_log('Softline database: pdo_pgsql is not enabled for this PHP handler.');
        throw new RuntimeException('PostgreSQL PDO driver is unavailable.');
    }

    return new PDO($dsn, $user, (string) ($config['password'] ?? ''), [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
    ]);
}
