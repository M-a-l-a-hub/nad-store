<?php

declare(strict_types=1);

namespace App\Services;

use App\Repositories\AuditLogRepository;
use PDO;

final class StockService
{
    public function __construct(
        private readonly PDO $pdo,
        private readonly AuditLogRepository $auditLogs,
    ) {
    }

    /**
     * Atomically reserves stock during order placement (TRD Section 4).
     */
    public function reserve(int $variantId, int $qty): void
    {
        $stmt = $this->pdo->prepare(<<<'SQL'
            UPDATE product_variants
            SET reserved_qty = reserved_qty + :qty
            WHERE id = :variant_id
              AND (stock_qty - reserved_qty) >= :qty_check
        SQL);
        $stmt->execute([
            'qty' => $qty,
            'qty_check' => $qty,
            'variant_id' => $variantId,
        ]);

        if ($stmt->rowCount() !== 1) {
            throw new \RuntimeException('Stock insuffisant pour l\'une des variantes demandées.');
        }
    }

    /**
     * Commits reserved stock on shipment (stock_qty -= qty, reserved_qty -= qty).
     */
    public function commitShipment(int $variantId, int $qty, int $orderId, ?int $userId = null): void
    {
        $stmt = $this->pdo->prepare(<<<'SQL'
            UPDATE product_variants
            SET stock_qty = stock_qty - :qty1,
                reserved_qty = GREATEST(0, reserved_qty - :qty2)
            WHERE id = :variant_id
              AND stock_qty >= :qty3
        SQL);
        $stmt->execute([
            'qty1' => $qty,
            'qty2' => $qty,
            'qty3' => $qty,
            'variant_id' => $variantId,
        ]);

        if ($stmt->rowCount() !== 1) {
            throw new \RuntimeException("Impossible de déduire le stock pour la variante #{$variantId}.");
        }

        $this->recordMovement($variantId, -$qty, 'sale', $orderId, $userId, 'Expédition commande');
    }

    /**
     * Releases reservation on cancellation or expiry.
     */
    public function releaseReservation(int $variantId, int $qty, int $orderId, ?int $userId = null): void
    {
        $stmt = $this->pdo->prepare(<<<'SQL'
            UPDATE product_variants
            SET reserved_qty = GREATEST(0, reserved_qty - :qty)
            WHERE id = :variant_id
        SQL);
        $stmt->execute([
            'qty' => $qty,
            'variant_id' => $variantId,
        ]);

        $this->recordMovement($variantId, 0, 'cancel', $orderId, $userId, "Libération réservation ({$qty} unités)");
    }

    /**
     * Restores stock when a shipped/delivered order is cancelled or refunded.
     */
    public function restockReturn(int $variantId, int $qty, int $orderId, ?int $userId = null): void
    {
        $stmt = $this->pdo->prepare('UPDATE product_variants SET stock_qty = stock_qty + :qty WHERE id = :id');
        $stmt->execute(['qty' => $qty, 'id' => $variantId]);
        $this->recordMovement($variantId, $qty, 'return', $orderId, $userId, 'Retour / remboursement commande');
    }

    /**
     * Admin manual stock adjustment (A-05).
     */
    public function adjustStock(int $variantId, int $delta, string $reason, int $userId, ?string $note = null, ?string $ip = null): void
    {
        if (!in_array($reason, ['purchase', 'adjustment', 'return'], true)) {
            $reason = 'adjustment';
        }

        $this->pdo->beginTransaction();
        try {
            $stmt = $this->pdo->prepare(<<<'SQL'
                UPDATE product_variants
                SET stock_qty = stock_qty + :delta
                WHERE id = :id
                  AND (stock_qty + :delta_check) >= reserved_qty
            SQL);
            $stmt->execute([
                'delta' => $delta,
                'delta_check' => $delta,
                'id' => $variantId,
            ]);

            if ($stmt->rowCount() !== 1) {
                throw new \RuntimeException('Ajustement impossible : le stock total deviendrait inférieur au stock réservé.');
            }

            $this->recordMovement($variantId, $delta, $reason, null, $userId, $note);
            $this->auditLogs->record($userId, 'stock_adjustment', 'product_variant', $variantId, [
                'delta' => $delta,
                'reason' => $reason,
                'note' => $note,
            ], $ip);

            $this->pdo->commit();
        } catch (\Throwable $e) {
            $this->pdo->rollBack();
            throw $e;
        }
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function listVariantsWithAlerts(): array
    {
        return $this->pdo->query(<<<'SQL'
            SELECT pv.*, (pv.stock_qty - pv.reserved_qty) AS available_qty,
                   p.name AS product_name, p.slug AS product_slug, p.id AS product_id
            FROM product_variants pv
            JOIN products p ON p.id = pv.product_id
            ORDER BY ((pv.stock_qty - pv.reserved_qty) <= pv.low_stock_threshold) DESC,
                     available_qty ASC, p.name ASC
        SQL)->fetchAll();
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function recentMovements(int $limit = 40): array
    {
        $stmt = $this->pdo->prepare(<<<'SQL'
            SELECT sm.*, pv.sku, pv.size, pv.color, p.name AS product_name, u.full_name AS user_name
            FROM stock_movements sm
            JOIN product_variants pv ON pv.id = sm.variant_id
            JOIN products p ON p.id = pv.product_id
            LEFT JOIN users u ON u.id = sm.user_id
            ORDER BY sm.created_at DESC
            LIMIT :lim
        SQL);
        $stmt->bindValue('lim', $limit, PDO::PARAM_INT);
        $stmt->execute();
        return $stmt->fetchAll();
    }

    private function recordMovement(int $variantId, int $delta, string $reason, ?int $orderId, ?int $userId, ?string $note): void
    {
        $stmt = $this->pdo->prepare(<<<'SQL'
            INSERT INTO stock_movements (variant_id, delta, reason, order_id, user_id, note)
            VALUES (:variant_id, :delta, :reason, :order_id, :user_id, :note)
        SQL);
        $stmt->execute([
            'variant_id' => $variantId,
            'delta' => $delta,
            'reason' => $reason,
            'order_id' => $orderId,
            'user_id' => $userId,
            'note' => $note,
        ]);
    }
}
