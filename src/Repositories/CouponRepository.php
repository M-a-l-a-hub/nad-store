<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Support\Money;
use PDO;

final class CouponRepository
{
    public function __construct(private readonly PDO $pdo)
    {
    }

    /**
     * @return array<string, mixed>|null
     */
    public function findValid(string $code, Money $subtotal): ?array
    {
        $normalized = strtoupper(trim($code));
        if ($normalized === '') {
            return null;
        }

        $stmt = $this->pdo->prepare(<<<'SQL'
            SELECT * FROM coupons
            WHERE UPPER(code) = :code
              AND is_active = TRUE
              AND (starts_at IS NULL OR starts_at <= now())
              AND (ends_at IS NULL OR ends_at >= now())
              AND (max_uses IS NULL OR used_count < max_uses)
        SQL);
        $stmt->execute(['code' => $normalized]);
        $coupon = $stmt->fetch();
        if (!$coupon) {
            return null;
        }

        $minOrder = Money::fromDecimal((string) $coupon['min_order']);
        if ($minOrder->greaterThan($subtotal)) {
            return null;
        }

        return $coupon;
    }

    public function computeDiscount(array $coupon, Money $subtotal): Money
    {
        if ($coupon['type'] === 'percent') {
            $discount = $subtotal->percentage((string) $coupon['value']);
        } else {
            $discount = Money::fromDecimal((string) $coupon['value']);
        }

        return $discount->greaterThan($subtotal) ? $subtotal : $discount;
    }

    public function incrementUsage(int $couponId): void
    {
        $stmt = $this->pdo->prepare(<<<'SQL'
            UPDATE coupons
            SET used_count = used_count + 1
            WHERE id = :id
              AND (max_uses IS NULL OR used_count < max_uses)
        SQL);
        $stmt->execute(['id' => $couponId]);
        if ($stmt->rowCount() !== 1) {
            throw new \\RuntimeException('Ce code promotionnel vient d’atteindre sa limite d’utilisation.');
        }
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function all(): array
    {
        return $this->pdo->query('SELECT * FROM coupons ORDER BY id DESC')->fetchAll();
    }

    public function create(array $data): void
    {
        $stmt = $this->pdo->prepare(<<<'SQL'
            INSERT INTO coupons (code, type, value, min_order, starts_at, ends_at, max_uses, is_active)
            VALUES (:code, :type, :value, :min_order, :starts_at, :ends_at, :max_uses, :is_active)
        SQL);
        $stmt->execute([
            'code' => strtoupper(trim((string) $data['code'])),
            'type' => $data['type'],
            'value' => $data['value'],
            'min_order' => $data['min_order'] !== '' ? $data['min_order'] : '0.00',
            'starts_at' => !empty($data['starts_at']) ? $data['starts_at'] : null,
            'ends_at' => !empty($data['ends_at']) ? $data['ends_at'] : null,
            'max_uses' => !empty($data['max_uses']) ? (int) $data['max_uses'] : null,
            'is_active' => (bool) ($data['is_active'] ?? true),
        ]);
    }

    public function toggleActive(int $id): void
    {
        $stmt = $this->pdo->prepare('UPDATE coupons SET is_active = NOT is_active WHERE id = :id');
        $stmt->execute(['id' => $id]);
    }
}
