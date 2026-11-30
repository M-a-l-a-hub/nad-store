<?php

declare(strict_types=1);

require_once __DIR__ . '/vendor/autoload.php';

if (file_exists(__DIR__ . '/.env')) {
    Dotenv\Dotenv::createImmutable(__DIR__)->safeLoad();
}

$databaseUrl = $_ENV['DATABASE_URL'] ?? getenv('DATABASE_URL') ?: 'pgsql://nadstore:nadstore_secret@localhost:5433/nadstore?socket=/tmp/nadstore_pgrun';
$parts = parse_url($databaseUrl);
if ($parts === false) {
    throw new InvalidArgumentException('DATABASE_URL invalide pour Phinx.');
}
$dbName = ltrim($parts['path'] ?? '/nadstore', '/');

// Reuse the application's PDO factory so sslmode=require (Neon/hosted
// PostgreSQL), Unix sockets and the normal connection options are respected.
$connection = App\Support\Database::createPdo($databaseUrl);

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
            'name' => $dbName,
            'connection' => $connection,
        ],
        'testing' => [
            'adapter' => 'pgsql',
            'name' => $dbName,
            'connection' => $connection,
        ],
        'production' => [
            'adapter' => 'pgsql',
            'name' => $dbName,
            'connection' => $connection,
        ],
    ],
    'version_order' => 'creation',
];
