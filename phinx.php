<?php

declare(strict_types=1);

require_once __DIR__ . '/vendor/autoload.php';

if (file_exists(__DIR__ . '/.env')) {
    $dotenv = Dotenv\Dotenv::createImmutable(__DIR__);
    $dotenv->safeLoad();
}

$databaseUrl = $_ENV['DATABASE_URL'] ?? getenv('DATABASE_URL') ?: 'pgsql://nadstore:nadstore_secret@localhost:5433/nadstore?socket=/tmp/nadstore_pgrun';
$parts = parse_url($databaseUrl) ?: [];
$query = [];
if (!empty($parts['query'])) {
    parse_str($parts['query'], $query);
}

$host = !empty($query['socket']) ? $query['socket'] : ($parts['host'] ?? '127.0.0.1');
$port = (int) ($parts['port'] ?? ($query['port'] ?? 5432));

return [
    'paths' => [
        'migrations' => '%%PHINX_CONFIG_DIR%%/db/migrations',
        'seeds' => '%%PHINX_CONFIG_DIR%%/db/seeds',
    ],
    'environments' => [
        'default_migration_table' => 'phinxlog',
        'default_environment' => 'development',
        'development' => [
            'adapter' => 'pgsql',
            'host' => $host,
            'name' => ltrim($parts['path'] ?? '/nadstore', '/'),
            'user' => $parts['user'] ?? 'nadstore',
            'pass' => $parts['pass'] ?? 'nadstore_secret',
            'port' => $port,
            'charset' => 'utf8',
        ],
        'testing' => [
            'adapter' => 'pgsql',
            'host' => $host,
            'name' => 'nadstore_test',
            'user' => $parts['user'] ?? 'nadstore',
            'pass' => $parts['pass'] ?? 'nadstore_secret',
            'port' => $port,
            'charset' => 'utf8',
        ],
        'production' => [
            'adapter' => 'pgsql',
            'host' => $host,
            'name' => ltrim($parts['path'] ?? '/nadstore', '/'),
            'user' => $parts['user'] ?? 'nadstore',
            'pass' => $parts['pass'] ?? '',
            'port' => $port,
            'charset' => 'utf8',
        ],
    ],
    'version_order' => 'creation',
];
