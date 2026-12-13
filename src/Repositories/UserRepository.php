<?php

declare(strict_types=1);

namespace App\Repositories;

use PDO;

final class UserRepository
{
    public function __construct(private readonly PDO $pdo)
    {
    }

    /**
     * @return array<string, mixed>|null
     */
    public function findById(int $id): ?array
    {
        $stmt = $this->pdo->prepare('SELECT * FROM users WHERE id = :id');
        $stmt->execute(['id' => $id]);
        $row = $stmt->fetch();
        return $row ?: null;
    }

    /**
     * @return array<string, mixed>|null
     */
    public function findByEmailOrPhone(string $identifier): ?array
    {
        $clean = trim($identifier);
        $stmt = $this->pdo->prepare(
            'SELECT * FROM users WHERE email = :email OR phone = :phone LIMIT 1'
        );
        $stmt->execute(['email' => $clean, 'phone' => $clean]);
        $row = $stmt->fetch();
        return $row ?: null;
    }

    public function create(array $data): int
    {
        $stmt = $this->pdo->prepare(<<<'SQL'
            INSERT INTO users (email, phone, password_hash, full_name, role, is_active)
            VALUES (:email, :phone, :password_hash, :full_name, :role, TRUE)
            RETURNING id
        SQL);
        $stmt->execute([
            'email' => !empty($data['email']) ? trim((string) $data['email']) : null,
            'phone' => !empty($data['phone']) ? trim((string) $data['phone']) : null,
            'password_hash' => $data['password_hash'],
            'full_name' => trim((string) $data['full_name']),
            'role' => $data['role'] ?? 'customer',
        ]);
        return (int) $stmt->fetchColumn();
    }

    public function setResetToken(int $userId, string $tokenHash, string $expiresAt): void
    {
        $stmt = $this->pdo->prepare(
            'UPDATE users SET reset_token_hash = :hash, reset_expires_at = :exp WHERE id = :id'
        );
        $stmt->execute([
            'hash' => $tokenHash,
            'exp' => $expiresAt,
            'id' => $userId,
        ]);
    }

    /**
     * @return array<string, mixed>|null
     */
    public function findByValidResetToken(string $tokenHash): ?array
    {
        $stmt = $this->pdo->prepare(<<<'SQL'
            SELECT * FROM users
            WHERE reset_token_hash = :hash
              AND reset_expires_at IS NOT NULL
              AND reset_expires_at >= now()
              AND is_active = TRUE
        SQL);
        $stmt->execute(['hash' => $tokenHash]);
        $row = $stmt->fetch();
        return $row ?: null;
    }

    public function updatePassword(int $userId, string $passwordHash): void
    {
        $stmt = $this->pdo->prepare(
            'UPDATE users SET password_hash = :hash, reset_token_hash = NULL, reset_expires_at = NULL WHERE id = :id'
        );
        $stmt->execute(['hash' => $passwordHash, 'id' => $userId]);
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function getAddresses(int $userId): array
    {
        $stmt = $this->pdo->prepare(<<<'SQL'
            SELECT ca.*, dz.commune, dz.fee
            FROM customer_addresses ca
            JOIN delivery_zones dz ON dz.id = ca.zone_id
            WHERE ca.user_id = :uid
            ORDER BY ca.is_default DESC, ca.id DESC
        SQL);
        $stmt->execute(['uid' => $userId]);
        return $stmt->fetchAll();
    }

    public function addAddress(int $userId, array $data): void
    {
        $isDefault = !empty($data['is_default']);
        if ($isDefault) {
            $this->pdo->prepare('UPDATE customer_addresses SET is_default = FALSE WHERE user_id = :uid')
                ->execute(['uid' => $userId]);
        }

        $stmt = $this->pdo->prepare(<<<'SQL'
            INSERT INTO customer_addresses (user_id, label, zone_id, address_line, phone, is_default)
            VALUES (:uid, :label, :zone_id, :address_line, :phone, :is_default)
        SQL);
        $stmt->execute([
            'uid' => $userId,
            'label' => trim((string) ($data['label'] ?? 'Domicile')),
            'zone_id' => (int) $data['zone_id'],
            'address_line' => trim((string) $data['address_line']),
            'phone' => trim((string) $data['phone']),
            'is_default' => $isDefault,
        ]);
    }

    public function deleteAddress(int $userId, int $addressId): void
    {
        $stmt = $this->pdo->prepare('DELETE FROM customer_addresses WHERE id = :id AND user_id = :uid');
        $stmt->execute(['id' => $addressId, 'uid' => $userId]);
    }

    /**
     * @return list<int>
     */
    public function getWishlistProductIds(int $userId): array
    {
        $stmt = $this->pdo->prepare('SELECT product_id FROM wishlists WHERE user_id = :uid');
        $stmt->execute(['uid' => $userId]);
        return array_map('intval', $stmt->fetchAll(PDO::FETCH_COLUMN));
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function getWishlistProducts(int $userId): array
    {
        $stmt = $this->pdo->prepare(<<<'SQL'
            SELECT p.*, c.name AS category_name, c.slug AS category_slug,
                   (SELECT pi.url FROM product_images pi WHERE pi.product_id = p.id ORDER BY pi.position ASC LIMIT 1) AS primary_image,
                   COALESCE((SELECT SUM(pv.stock_qty - pv.reserved_qty) FROM product_variants pv WHERE pv.product_id = p.id), 0) AS total_available
            FROM wishlists w
            JOIN products p ON p.id = w.product_id
            JOIN categories c ON c.id = p.category_id
            WHERE w.user_id = :uid AND p.is_active = TRUE
            ORDER BY w.created_at DESC
        SQL);
        $stmt->execute(['uid' => $userId]);
        return $stmt->fetchAll();
    }

    public function toggleWishlist(int $userId, int $productId): bool
    {
        $check = $this->pdo->prepare('SELECT id FROM wishlists WHERE user_id = :uid AND product_id = :pid');
        $check->execute(['uid' => $userId, 'pid' => $productId]);
        if ($check->fetchColumn()) {
            $del = $this->pdo->prepare('DELETE FROM wishlists WHERE user_id = :uid AND product_id = :pid');
            $del->execute(['uid' => $userId, 'pid' => $productId]);
            return false;
        }
        $ins = $this->pdo->prepare('INSERT INTO wishlists (user_id, product_id) VALUES (:uid, :pid)');
        $ins->execute(['uid' => $userId, 'pid' => $productId]);
        return true;
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function listCustomersForAdmin(?string $search = null): array
    {
        $sql = <<<'SQL'
            SELECT u.*,
                   COUNT(o.id) AS order_count,
                   COALESCE(SUM(CASE WHEN o.status NOT IN ('cancelled','refunded') THEN o.total ELSE 0 END), 0) AS total_spent,
                   MAX(o.created_at) AS last_order_at
            FROM users u
            LEFT JOIN orders o ON o.user_id = u.id
            WHERE u.role = 'customer'
        SQL;
        $params = [];
        if ($search !== null && trim($search) !== '') {
            $sql .= ' AND (u.full_name ILIKE :q_name OR u.phone ILIKE :q_phone OR u.email::text ILIKE :q_email)';
            $like = '%' . trim($search) . '%';
            $params['q_name'] = $like;
            $params['q_phone'] = $like;
            $params['q_email'] = $like;
        }
        $sql .= ' GROUP BY u.id ORDER BY u.created_at DESC';

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll();
    }
}
