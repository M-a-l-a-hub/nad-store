<?php

declare(strict_types=1);

namespace App\Repositories;

use PDO;

final class CartRepository
{
    public function __construct(private readonly PDO $pdo)
    {
    }

    public function getOrCreateCartId(string $token, ?int $userId = null): int
    {
        $stmt = $this->pdo->prepare('SELECT id, user_id FROM carts WHERE token = :token');
        $stmt->execute(['token' => $token]);
        $row = $stmt->fetch();

        if ($row) {
            if ($userId !== null && $row['user_id'] === null) {
                $upd = $this->pdo->prepare('UPDATE carts SET user_id = :uid, updated_at = now() WHERE id = :id');
                $upd->execute(['uid' => $userId, 'id' => (int) $row['id']]);
            }
            return (int) $row['id'];
        }

        $ins = $this->pdo->prepare('INSERT INTO carts (token, user_id) VALUES (:token, :uid) RETURNING id');
        $ins->execute(['token' => $token, 'uid' => $userId]);
        return (int) $ins->fetchColumn();
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function getItems(int $cartId): array
    {
        $stmt = $this->pdo->prepare(<<<'SQL'
            SELECT ci.id AS cart_item_id, ci.quantity,
                   pv.id AS variant_id, pv.sku, pv.size, pv.color, pv.color_hex,
                   pv.stock_qty, pv.reserved_qty,
                   (pv.stock_qty - pv.reserved_qty) AS available_qty,
                   COALESCE(pv.price_override, p.base_price) AS unit_price,
                   p.id AS product_id, p.name AS product_name, p.slug AS product_slug,
                   COALESCE(
                     (SELECT pi.url FROM product_images pi WHERE pi.product_id = p.id AND LOWER(pi.color) = LOWER(pv.color) ORDER BY pi.position ASC LIMIT 1),
                     (SELECT pi.url FROM product_images pi WHERE pi.product_id = p.id ORDER BY pi.position ASC LIMIT 1)
                   ) AS image_url
            FROM cart_items ci
            JOIN product_variants pv ON pv.id = ci.variant_id
            JOIN products p ON p.id = pv.product_id
            WHERE ci.cart_id = :cart_id AND p.is_active = TRUE
            ORDER BY ci.id ASC
        SQL);
        $stmt->execute(['cart_id' => $cartId]);
        return $stmt->fetchAll();
    }

    /**
     * @return array<string, mixed>|null
     */
    public function findVariant(int $variantId): ?array
    {
        $stmt = $this->pdo->prepare(<<<'SQL'
            SELECT pv.*, (pv.stock_qty - pv.reserved_qty) AS available_qty,
                   COALESCE(pv.price_override, p.base_price) AS unit_price,
                   p.name AS product_name, p.is_active
            FROM product_variants pv
            JOIN products p ON p.id = pv.product_id
            WHERE pv.id = :id
        SQL);
        $stmt->execute(['id' => $variantId]);
        $row = $stmt->fetch();
        return $row ?: null;
    }

    public function setItemQuantity(int $cartId, int $variantId, int $quantity): void
    {
        if ($quantity <= 0) {
            $del = $this->pdo->prepare('DELETE FROM cart_items WHERE cart_id = :cart_id AND variant_id = :vid');
            $del->execute(['cart_id' => $cartId, 'vid' => $variantId]);
            return;
        }

        $stmt = $this->pdo->prepare(<<<'SQL'
            INSERT INTO cart_items (cart_id, variant_id, quantity)
            VALUES (:cart_id, :vid, :qty)
            ON CONFLICT (cart_id, variant_id) DO UPDATE SET quantity = EXCLUDED.quantity
        SQL);
        $stmt->execute([
            'cart_id' => $cartId,
            'vid' => $variantId,
            'qty' => $quantity,
        ]);

        $this->pdo->prepare('UPDATE carts SET updated_at = now() WHERE id = :id')->execute(['id' => $cartId]);
    }

    public function getItemQuantity(int $cartId, int $variantId): int
    {
        $stmt = $this->pdo->prepare('SELECT quantity FROM cart_items WHERE cart_id = :cid AND variant_id = :vid');
        $stmt->execute(['cid' => $cartId, 'vid' => $variantId]);
        $val = $stmt->fetchColumn();
        return $val !== false ? (int) $val : 0;
    }

    public function clear(int $cartId): void
    {
        $stmt = $this->pdo->prepare('DELETE FROM cart_items WHERE cart_id = :cid');
        $stmt->execute(['cid' => $cartId]);
    }
}
