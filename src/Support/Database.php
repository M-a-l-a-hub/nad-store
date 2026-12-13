<?php

declare(strict_types=1);

namespace App\Support;

use PDO;

final class Database
{
    public static function createPdo(string $databaseUrl): PDO
    {
        $parts = parse_url($databaseUrl);
        if ($parts === false) {
            throw new \InvalidArgumentException('DATABASE_URL invalide.');
        }

        $query = [];
        if (!empty($parts['query'])) {
            parse_str($parts['query'], $query);
        }

        $host = !empty($query['socket'])
            ? (string) $query['socket']
            : ($parts['host'] ?? '127.0.0.1');
        $port = (int) ($parts['port'] ?? ($query['port'] ?? 5432));
        $dbname = rawurldecode(ltrim($parts['path'] ?? '/nadstore', '/'));
        $user = rawurldecode($parts['user'] ?? 'nadstore');
        $pass = rawurldecode($parts['pass'] ?? '');

        $dsn = sprintf('pgsql:host=%s;port=%d;dbname=%s', $host, $port, $dbname);
        if (!empty($query['sslmode'])) {
            $dsn .= ';sslmode=' . $query['sslmode'];
        }

        return new PDO($dsn, $user, $pass, [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
        ]);
    }
}
