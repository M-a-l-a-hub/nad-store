<?php

declare(strict_types=1);

namespace App\Repositories;

use PDO;

final class SettingsRepository
{
    public function __construct(private readonly PDO $pdo)
    {
    }

    public function get(string $key, string $default = ''): string
    {
        $stmt = $this->pdo->prepare('SELECT value FROM settings WHERE key = :key');
        $stmt->execute(['key' => $key]);
        $val = $stmt->fetchColumn();
        return $val !== false ? (string) $val : $default;
    }

    /**
     * @return array<string, string>
     */
    public function all(): array
    {
        $stmt = $this->pdo->query('SELECT key, value FROM settings ORDER BY key');
        $rows = $stmt->fetchAll();
        $out = [];
        foreach ($rows as $row) {
            $out[(string) $row['key']] = (string) $row['value'];
        }
        return $out;
    }

    public function set(string $key, string $value): void
    {
        $stmt = $this->pdo->prepare(<<<'SQL'
            INSERT INTO settings (key, value, updated_at)
            VALUES (:key, :value, now())
            ON CONFLICT (key) DO UPDATE SET value = EXCLUDED.value, updated_at = now()
        SQL);
        $stmt->execute(['key' => $key, 'value' => $value]);
    }

    public function getUsdCdfRate(): int
    {
        $raw = $this->get('usd_cdf_rate', '2850');
        $rate = (int) round((float) $raw);
        return $rate > 0 ? $rate : 2850;
    }
}
