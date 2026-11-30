<?php

declare(strict_types=1);

namespace App\Repositories;

use PDO;

final class DeliveryZoneRepository
{
    public function __construct(private readonly PDO $pdo)
    {
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function activeZones(): array
    {
        return $this->pdo->query(
            'SELECT * FROM delivery_zones WHERE is_active = TRUE ORDER BY commune ASC'
        )->fetchAll();
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function allZones(): array
    {
        return $this->pdo->query('SELECT * FROM delivery_zones ORDER BY commune ASC')->fetchAll();
    }

    /**
     * @return array<string, mixed>|null
     */
    public function findActive(int $id): ?array
    {
        $stmt = $this->pdo->prepare('SELECT * FROM delivery_zones WHERE id = :id AND is_active = TRUE');
        $stmt->execute(['id' => $id]);
        $row = $stmt->fetch();
        return $row ?: null;
    }

    public function upsert(array $data): void
    {
        if (!empty($data['id'])) {
            $stmt = $this->pdo->prepare(<<<'SQL'
                UPDATE delivery_zones
                SET commune = :commune, fee = :fee, estimated_hours = :estimated_hours,
                    cod_allowed = :cod_allowed, cod_max_amount = :cod_max_amount, is_active = :is_active
                WHERE id = :id
            SQL);
            $stmt->execute([
                'id' => (int) $data['id'],
                'commune' => $data['commune'],
                'fee' => $data['fee'],
                'estimated_hours' => (int) ($data['estimated_hours'] ?? 24),
                'cod_allowed' => (bool) ($data['cod_allowed'] ?? true),
                'cod_max_amount' => $data['cod_max_amount'] !== '' ? $data['cod_max_amount'] : null,
                'is_active' => (bool) ($data['is_active'] ?? true),
            ]);
            return;
        }

        $stmt = $this->pdo->prepare(<<<'SQL'
            INSERT INTO delivery_zones (commune, fee, estimated_hours, cod_allowed, cod_max_amount, is_active)
            VALUES (:commune, :fee, :estimated_hours, :cod_allowed, :cod_max_amount, :is_active)
        SQL);
        $stmt->execute([
            'commune' => $data['commune'],
            'fee' => $data['fee'],
            'estimated_hours' => (int) ($data['estimated_hours'] ?? 24),
            'cod_allowed' => (bool) ($data['cod_allowed'] ?? true),
            'cod_max_amount' => $data['cod_max_amount'] !== '' ? $data['cod_max_amount'] : null,
            'is_active' => (bool) ($data['is_active'] ?? true),
        ]);
    }
}
