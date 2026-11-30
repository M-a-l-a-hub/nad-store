<?php

declare(strict_types=1);

namespace App\Repositories;

use PDO;

final class AuditLogRepository
{
    public function __construct(private readonly PDO $pdo)
    {
    }

    /**
     * @param array<string, mixed> $details
     */
    public function record(
        ?int $userId,
        string $action,
        ?string $entity = null,
        ?int $entityId = null,
        array $details = [],
        ?string $ip = null,
    ): void {
        $stmt = $this->pdo->prepare(<<<'SQL'
            INSERT INTO audit_logs (user_id, action, entity, entity_id, details, ip)
            VALUES (:user_id, :action, :entity, :entity_id, :details, :ip)
        SQL);
        $stmt->execute([
            'user_id' => $userId,
            'action' => $action,
            'entity' => $entity,
            'entity_id' => $entityId,
            'details' => json_encode($details, JSON_UNESCAPED_UNICODE),
            'ip' => $ip,
        ]);
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function latest(int $limit = 100): array
    {
        $stmt = $this->pdo->prepare(<<<'SQL'
            SELECT a.*, u.full_name, u.role
            FROM audit_logs a
            LEFT JOIN users u ON u.id = a.user_id
            ORDER BY a.created_at DESC
            LIMIT :lim
        SQL);
        $stmt->bindValue('lim', $limit, PDO::PARAM_INT);
        $stmt->execute();
        return $stmt->fetchAll();
    }
}
