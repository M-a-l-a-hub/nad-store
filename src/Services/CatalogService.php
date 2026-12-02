<?php

declare(strict_types=1);

namespace App\Services;

use App\Repositories\AuditLogRepository;
use App\Support\Slugger;
use PDO;

final class CatalogService
{
    public function __construct(
        private readonly PDO $pdo,
        private readonly AuditLogRepository $auditLogs,
    ) {
    }

    public function createProduct(array $data, int $userId, ?string $ip = null): int
    {
        $name = trim((string) $data['name']);
        $baseSlug = Slugger::slugify($name);
        $slug = $this->ensureUniqueSlug($baseSlug);

        $this->pdo->beginTransaction();
        try {
            $stmt = $this->pdo->prepare(<<<'SQL'
                INSERT INTO products (
                    category_id, brand_id, name, slug, description, material_care,
                    gender, base_price, compare_at_price, currency, is_featured, is_bestseller, is_active
                ) VALUES (
                    :category_id, :brand_id, :name, :slug, :description, :material_care,
                    :gender, :base_price, :compare_at_price, 'USD', :is_featured, :is_bestseller, :is_active
                )
                RETURNING id
            SQL);
            $stmt->execute([
                'category_id' => (int) $data['category_id'],
                'brand_id' => !empty($data['brand_id']) ? (int) $data['brand_id'] : null,
                'name' => $name,
                'slug' => $slug,
                'description' => trim((string) ($data['description'] ?? '')),
                'material_care' => trim((string) ($data['material_care'] ?? '')),
                'gender' => $data['gender'] ?: 'unisexe',
                'base_price' => $data['base_price'],
                'compare_at_price' => !empty($data['compare_at_price']) ? $data['compare_at_price'] : null,
                'is_featured' => !empty($data['is_featured']),
                'is_bestseller' => !empty($data['is_bestseller']),
                'is_active' => !empty($data['is_active']),
            ]);
            $productId = (int) $stmt->fetchColumn();

            $this->auditLogs->record($userId, 'product_created', 'product', $productId, [
                'name' => $name,
                'base_price' => $data['base_price'],
            ], $ip);

            $this->pdo->commit();
            return $productId;
        } catch (\Throwable $e) {
            $this->pdo->rollBack();
            throw $e;
        }
    }

    public function updateProduct(int $productId, array $data, int $userId, ?string $ip = null): void
    {
        $stmt = $this->pdo->prepare(<<<'SQL'
            UPDATE products
            SET category_id = :category_id,
                brand_id = :brand_id,
                name = :name,
                description = :description,
                material_care = :material_care,
                gender = :gender,
                base_price = :base_price,
                compare_at_price = :compare_at_price,
                is_featured = :is_featured,
                is_bestseller = :is_bestseller,
                is_active = :is_active,
                updated_at = now()
            WHERE id = :id
        SQL);
        $stmt->execute([
            'id' => $productId,
            'category_id' => (int) $data['category_id'],
            'brand_id' => !empty($data['brand_id']) ? (int) $data['brand_id'] : null,
            'name' => trim((string) $data['name']),
            'description' => trim((string) ($data['description'] ?? '')),
            'material_care' => trim((string) ($data['material_care'] ?? '')),
            'gender' => $data['gender'] ?: 'unisexe',
            'base_price' => $data['base_price'],
            'compare_at_price' => !empty($data['compare_at_price']) ? $data['compare_at_price'] : null,
            'is_featured' => !empty($data['is_featured']),
            'is_bestseller' => !empty($data['is_bestseller']),
            'is_active' => !empty($data['is_active']),
        ]);

        $this->auditLogs->record($userId, 'product_updated', 'product', $productId, [
            'name' => $data['name'],
            'base_price' => $data['base_price'],
        ], $ip);
    }

    public function addVariant(int $productId, array $data): void
    {
        $sku = strtoupper(trim((string) $data['sku']));
        $stmt = $this->pdo->prepare(<<<'SQL'
            INSERT INTO product_variants (product_id, sku, size, color, color_hex, price_override, stock_qty, low_stock_threshold)
            VALUES (:product_id, :sku, :size, :color, :color_hex, :price_override, :stock_qty, :threshold)
        SQL);
        $stmt->execute([
            'product_id' => $productId,
            'sku' => $sku,
            'size' => trim((string) $data['size']),
            'color' => trim((string) $data['color']),
            'color_hex' => trim((string) ($data['color_hex'] ?: '#111111')),
            'price_override' => !empty($data['price_override']) ? $data['price_override'] : null,
            'stock_qty' => max(0, (int) $data['stock_qty']),
            'threshold' => max(0, (int) ($data['low_stock_threshold'] ?? 2)),
        ]);
    }

    public function addImage(int $productId, string $url, ?string $color = null, ?string $alt = null): void
    {
        // A newly uploaded image becomes the primary photo. Existing images remain
        // available in the gallery, but are shifted back one position.
        $this->pdo->beginTransaction();
        try {
            $this->pdo->prepare('UPDATE product_images SET position = position + 1 WHERE product_id = :pid')
                ->execute(['pid' => $productId]);

            $stmt = $this->pdo->prepare(<<<'SQL'
                INSERT INTO product_images (product_id, color, url, alt_text, position)
                VALUES (:pid, :color, :url, :alt, 0)
            SQL);
            $stmt->execute([
                'pid' => $productId,
                'color' => $color !== '' ? $color : null,
                'url' => $url,
                'alt' => $alt,
            ]);
            $this->pdo->commit();
        } catch (\\Throwable $e) {
            $this->pdo->rollBack();
            throw $e;
        }
    }

    public function moveImage(int $productId, int $imageId, string $direction): void
    {
        $images = $this->pdo->prepare('SELECT id, position FROM product_images WHERE product_id = :pid ORDER BY position ASC, id ASC');
        $images->execute(['pid' => $productId]);
        $list = $images->fetchAll();

        $idx = null;
        foreach ($list as $i => $row) {
            if ((int) $row['id'] === $imageId) {
                $idx = $i;
                break;
            }
        }
        if ($idx === null) {
            return;
        }
        $swapIdx = $direction === 'up' ? $idx - 1 : $idx + 1;
        if (!isset($list[$swapIdx])) {
            return;
        }

        $a = $list[$idx];
        $b = $list[$swapIdx];
        $this->pdo->prepare('UPDATE product_images SET position = :p WHERE id = :id')
            ->execute(['p' => $swapIdx, 'id' => (int) $a['id']]);
        $this->pdo->prepare('UPDATE product_images SET position = :p WHERE id = :id')
            ->execute(['p' => $idx, 'id' => (int) $b['id']]);
    }

    public function deleteImage(int $productId, int $imageId): void
    {
        $stmt = $this->pdo->prepare('DELETE FROM product_images WHERE id = :id AND product_id = :pid');
        $stmt->execute(['id' => $imageId, 'pid' => $productId]);
    }

    private function ensureUniqueSlug(string $base): string
    {
        $slug = $base;
        $i = 2;
        while (true) {
            $stmt = $this->pdo->prepare('SELECT 1 FROM products WHERE slug = :slug');
            $stmt->execute(['slug' => $slug]);
            if (!$stmt->fetchColumn()) {
                return $slug;
            }
            $slug = $base . '-' . $i;
            $i++;
        }
    }
}
