<?php

declare(strict_types=1);

namespace App\Repositories;

use PDO;

final class ProductRepository
{
    public function __construct(private readonly PDO $pdo)
    {
    }

    /**
     * @param array<string, mixed> $filters
     * @return array{items: list<array<string, mixed>>, total: int, page: int, perPage: int, pages: int}
     */
    public function searchCatalog(array $filters, int $page = 1, int $perPage = 24): array
    {
        $where = ['p.is_active = TRUE'];
        $params = [];

        if (!empty($filters['category_ids']) && is_array($filters['category_ids'])) {
            $placeholders = [];
            foreach (array_values($filters['category_ids']) as $idx => $cid) {
                $key = 'cat_' . $idx;
                $placeholders[] = ':' . $key;
                $params[$key] = (int) $cid;
            }
            if ($placeholders !== []) {
                $where[] = 'p.category_id IN (' . implode(',', $placeholders) . ')';
            }
        }

        if (!empty($filters['gender'])) {
            $where[] = 'p.gender = :gender';
            $params['gender'] = (string) $filters['gender'];
        }

        if (!empty($filters['brand_id'])) {
            $where[] = 'p.brand_id = :brand_id';
            $params['brand_id'] = (int) $filters['brand_id'];
        }

        if (!empty($filters['size'])) {
            $where[] = 'EXISTS (SELECT 1 FROM product_variants pv WHERE pv.product_id = p.id AND pv.size = :size AND (pv.stock_qty - pv.reserved_qty) > 0)';
            $params['size'] = (string) $filters['size'];
        }

        if (!empty($filters['color'])) {
            $where[] = 'EXISTS (SELECT 1 FROM product_variants pv WHERE pv.product_id = p.id AND LOWER(pv.color) = LOWER(:color) AND (pv.stock_qty - pv.reserved_qty) > 0)';
            $params['color'] = (string) $filters['color'];
        }

        if (!empty($filters['in_stock'])) {
            $where[] = 'EXISTS (SELECT 1 FROM product_variants pv WHERE pv.product_id = p.id AND (pv.stock_qty - pv.reserved_qty) > 0)';
        }

        if ($filters['prix_min'] !== null && $filters['prix_min'] !== '') {
            $where[] = 'p.base_price >= :prix_min';
            $params['prix_min'] = (string) $filters['prix_min'];
        }

        if ($filters['prix_max'] !== null && $filters['prix_max'] !== '') {
            $where[] = 'p.base_price <= :prix_max';
            $params['prix_max'] = (string) $filters['prix_max'];
        }

        if (!empty($filters['q'])) {
            $q = trim((string) $filters['q']);
            $where[] = '(p.name ILIKE :q_name OR p.description ILIKE :q_description OR similarity(p.name, :q_raw) > 0.18)';
            $params['q_name'] = '%' . $q . '%';
            $params['q_description'] = '%' . $q . '%';
            $params['q_raw'] = $q;
        }

        $whereSql = implode(' AND ', $where);

        $countStmt = $this->pdo->prepare("SELECT COUNT(*) FROM products p WHERE {$whereSql}");
        $countStmt->execute($params);
        $total = (int) $countStmt->fetchColumn();

        $pages = max(1, (int) ceil($total / $perPage));
        $page = max(1, min($page, $pages));
        $offset = ($page - 1) * $perPage;

        $orderSql = match ($filters['tri'] ?? 'nouveaute') {
            'prix_asc' => 'p.base_price ASC, p.id DESC',
            'prix_desc' => 'p.base_price DESC, p.id DESC',
            'populaire' => 'p.is_bestseller DESC, p.created_at DESC',
            default => 'p.created_at DESC, p.id DESC',
        };

        $sql = <<<SQL
            SELECT p.*,
                   c.name AS category_name,
                   c.slug AS category_slug,
                   b.name AS brand_name,
                   (SELECT pi.url FROM product_images pi WHERE pi.product_id = p.id ORDER BY CASE WHEN pi.url LIKE 'data:image/%' THEN 0 ELSE 1 END, pi.position ASC, pi.id ASC LIMIT 1) AS primary_image,
                   COALESCE((SELECT SUM(pv.stock_qty - pv.reserved_qty) FROM product_variants pv WHERE pv.product_id = p.id), 0) AS total_available,
                   (SELECT json_agg(DISTINCT jsonb_build_object('color', pv.color, 'hex', pv.color_hex))
                    FROM product_variants pv WHERE pv.product_id = p.id) AS colors_json
            FROM products p
            JOIN categories c ON c.id = p.category_id
            LEFT JOIN brands b ON b.id = p.brand_id
            WHERE {$whereSql}
            ORDER BY {$orderSql}
            LIMIT :limit OFFSET :offset
        SQL;

        $stmt = $this->pdo->prepare($sql);
        foreach ($params as $k => $v) {
            $stmt->bindValue($k, $v);
        }
        $stmt->bindValue('limit', $perPage, PDO::PARAM_INT);
        $stmt->bindValue('offset', $offset, PDO::PARAM_INT);
        $stmt->execute();

        $items = $stmt->fetchAll();
        foreach ($items as &$item) {
            $item['colors'] = !empty($item['colors_json']) ? json_decode((string) $item['colors_json'], true) : [];
        }
        unset($item);

        return [
            'items' => $items,
            'total' => $total,
            'page' => $page,
            'perPage' => $perPage,
            'pages' => $pages,
        ];
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function getHomeSections(string $flag, int $limit = 8): array
    {
        $col = $flag === 'bestseller' ? 'p.is_bestseller' : 'p.is_featured';
        $sql = <<<SQL
            SELECT p.*,
                   c.name AS category_name,
                   c.slug AS category_slug,
                   b.name AS brand_name,
                   (SELECT pi.url FROM product_images pi WHERE pi.product_id = p.id ORDER BY CASE WHEN pi.url LIKE 'data:image/%' THEN 0 ELSE 1 END, pi.position ASC, pi.id ASC LIMIT 1) AS primary_image,
                   COALESCE((SELECT SUM(pv.stock_qty - pv.reserved_qty) FROM product_variants pv WHERE pv.product_id = p.id), 0) AS total_available,
                   (SELECT json_agg(DISTINCT jsonb_build_object('color', pv.color, 'hex', pv.color_hex))
                    FROM product_variants pv WHERE pv.product_id = p.id) AS colors_json
            FROM products p
            JOIN categories c ON c.id = p.category_id
            LEFT JOIN brands b ON b.id = p.brand_id
            WHERE p.is_active = TRUE AND {$col} = TRUE
            ORDER BY p.created_at DESC, p.id DESC
            LIMIT :lim
        SQL;

        $stmt = $this->pdo->prepare($sql);
        $stmt->bindValue('lim', $limit, PDO::PARAM_INT);
        $stmt->execute();
        $items = $stmt->fetchAll();
        foreach ($items as &$item) {
            $item['colors'] = !empty($item['colors_json']) ? json_decode((string) $item['colors_json'], true) : [];
        }
        unset($item);
        return $items;
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function getNewArrivals(int $limit = 8): array
    {
        $sql = <<<SQL
            SELECT p.*,
                   c.name AS category_name,
                   c.slug AS category_slug,
                   b.name AS brand_name,
                   (SELECT pi.url FROM product_images pi WHERE pi.product_id = p.id ORDER BY CASE WHEN pi.url LIKE 'data:image/%' THEN 0 ELSE 1 END, pi.position ASC, pi.id ASC LIMIT 1) AS primary_image,
                   COALESCE((SELECT SUM(pv.stock_qty - pv.reserved_qty) FROM product_variants pv WHERE pv.product_id = p.id), 0) AS total_available,
                   (SELECT json_agg(DISTINCT jsonb_build_object('color', pv.color, 'hex', pv.color_hex))
                    FROM product_variants pv WHERE pv.product_id = p.id) AS colors_json
            FROM products p
            JOIN categories c ON c.id = p.category_id
            LEFT JOIN brands b ON b.id = p.brand_id
            WHERE p.is_active = TRUE
            ORDER BY p.created_at DESC, p.id DESC
            LIMIT :lim
        SQL;
        $stmt = $this->pdo->prepare($sql);
        $stmt->bindValue('lim', $limit, PDO::PARAM_INT);
        $stmt->execute();
        $items = $stmt->fetchAll();
        foreach ($items as &$item) {
            $item['colors'] = !empty($item['colors_json']) ? json_decode((string) $item['colors_json'], true) : [];
        }
        unset($item);
        return $items;
    }

    /**
     * @return array<string, mixed>|null
     */
    public function findBySlugWithDetails(string $slug): ?array
    {
        $stmt = $this->pdo->prepare(<<<'SQL'
            SELECT p.*, c.name AS category_name, c.slug AS category_slug, b.name AS brand_name
            FROM products p
            JOIN categories c ON c.id = p.category_id
            LEFT JOIN brands b ON b.id = p.brand_id
            WHERE p.slug = :slug AND p.is_active = TRUE
        SQL);
        $stmt->execute(['slug' => $slug]);
        $product = $stmt->fetch();
        if (!$product) {
            return null;
        }

        $product['variants'] = $this->getVariants((int) $product['id']);
        $product['images'] = $this->getImages((int) $product['id']);
        $product['reviews'] = $this->getApprovedReviews((int) $product['id']);

        return $product;
    }

    /**
     * @return array<string, mixed>|null
     */
    public function findForAdmin(int $id): ?array
    {
        $stmt = $this->pdo->prepare('SELECT * FROM products WHERE id = :id');
        $stmt->execute(['id' => $id]);
        $product = $stmt->fetch();
        if (!$product) {
            return null;
        }
        $product['variants'] = $this->getVariants($id);
        $product['images'] = $this->getImages($id);
        return $product;
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function getVariants(int $productId): array
    {
        $stmt = $this->pdo->prepare(<<<'SQL'
            SELECT *, (stock_qty - reserved_qty) AS available_qty
            FROM product_variants
            WHERE product_id = :id
            ORDER BY color ASC, id ASC
        SQL);
        $stmt->execute(['id' => $productId]);
        return $stmt->fetchAll();
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function getImages(int $productId): array
    {
        $stmt = $this->pdo->prepare(
            'SELECT * FROM product_images WHERE product_id = :id ORDER BY position ASC, id ASC'
        );
        $stmt->execute(['id' => $productId]);
        return $stmt->fetchAll();
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function getApprovedReviews(int $productId): array
    {
        $stmt = $this->pdo->prepare(<<<'SQL'
            SELECT * FROM reviews
            WHERE product_id = :id AND is_approved = TRUE
            ORDER BY created_at DESC
        SQL);
        $stmt->execute(['id' => $productId]);
        return $stmt->fetchAll();
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function suggest(string $query, int $limit = 6): array
    {
        $q = trim($query);
        if (mb_strlen($q) < 2) {
            return [];
        }

        $stmt = $this->pdo->prepare(<<<'SQL'
            SELECT p.id, p.name, p.slug, p.base_price,
                   c.name AS category_name,
                   (SELECT pi.url FROM product_images pi WHERE pi.product_id = p.id ORDER BY CASE WHEN pi.url LIKE 'data:image/%' THEN 0 ELSE 1 END, pi.position ASC, pi.id ASC LIMIT 1) AS image
            FROM products p
            JOIN categories c ON c.id = p.category_id
            WHERE p.is_active = TRUE
              AND (p.name ILIKE :like OR similarity(p.name, :raw) > 0.2)
            ORDER BY similarity(p.name, :raw2) DESC, p.is_bestseller DESC
            LIMIT :lim
        SQL);
        $stmt->bindValue('like', '%' . $q . '%');
        $stmt->bindValue('raw', $q);
        $stmt->bindValue('raw2', $q);
        $stmt->bindValue('lim', $limit, PDO::PARAM_INT);
        $stmt->execute();

        return $stmt->fetchAll();
    }

    /**
     * @return array{sizes: list<string>, colors: list<array{color: string, color_hex: string}>}
     */
    public function getFilterOptions(): array
    {
        $sizes = $this->pdo->query(
            'SELECT DISTINCT size FROM product_variants ORDER BY size ASC'
        )->fetchAll(PDO::FETCH_COLUMN);

        $colors = $this->pdo->query(
            'SELECT DISTINCT color, color_hex FROM product_variants ORDER BY color ASC'
        )->fetchAll();

        return [
            'sizes' => array_map('strval', $sizes),
            'colors' => $colors,
        ];
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function listAllForAdmin(): array
    {
        return $this->pdo->query(<<<'SQL'
            SELECT p.*, c.name AS category_name, b.name AS brand_name,
                   (SELECT pi.url FROM product_images pi WHERE pi.product_id = p.id ORDER BY CASE WHEN pi.url LIKE 'data:image/%' THEN 0 ELSE 1 END, pi.position ASC, pi.id ASC LIMIT 1) AS primary_image,
                   COUNT(pv.id) AS variant_count,
                   COALESCE(SUM(pv.stock_qty - pv.reserved_qty), 0) AS total_available,
                   COALESCE(SUM(CASE WHEN (pv.stock_qty - pv.reserved_qty) <= pv.low_stock_threshold THEN 1 ELSE 0 END), 0) AS low_stock_count
            FROM products p
            JOIN categories c ON c.id = p.category_id
            LEFT JOIN brands b ON b.id = p.brand_id
            LEFT JOIN product_variants pv ON pv.product_id = p.id
            GROUP BY p.id, c.name, b.name
            ORDER BY p.created_at DESC, p.id DESC
        SQL)->fetchAll();
    }

    public function addReview(int $productId, ?int $userId, string $authorName, int $rating, string $comment): void
    {
        $stmt = $this->pdo->prepare(<<<'SQL'
            INSERT INTO reviews (product_id, user_id, author_name, rating, comment, is_approved)
            VALUES (:product_id, :user_id, :author_name, :rating, :comment, FALSE)
        SQL);
        $stmt->execute([
            'product_id' => $productId,
            'user_id' => $userId,
            'author_name' => $authorName,
            'rating' => max(1, min(5, $rating)),
            'comment' => $comment,
        ]);
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function listReviewsForAdmin(): array
    {
        return $this->pdo->query(<<<'SQL'
            SELECT r.*, p.name AS product_name, p.slug AS product_slug
            FROM reviews r
            JOIN products p ON p.id = r.product_id
            ORDER BY r.is_approved ASC, r.created_at DESC
        SQL)->fetchAll();
    }

    public function setReviewApproval(int $id, bool $approved): void
    {
        $stmt = $this->pdo->prepare('UPDATE reviews SET is_approved = :approved WHERE id = :id');
        $stmt->execute(['id' => $id, 'approved' => $approved]);
    }
}
