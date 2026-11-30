<?php

declare(strict_types=1);

namespace App\Repositories;

use PDO;

final class CategoryRepository
{
    public function __construct(private readonly PDO $pdo)
    {
    }

    /**
     * Returns active top-level categories with their active children.
     *
     * @return list<array<string, mixed>>
     */
    public function getTree(): array
    {
        $stmt = $this->pdo->query(
            'SELECT * FROM categories WHERE is_active = TRUE ORDER BY position ASC, name ASC'
        );
        $all = $stmt->fetchAll();

        $byParent = [];
        foreach ($all as $cat) {
            $pid = $cat['parent_id'] !== null ? (int) $cat['parent_id'] : 0;
            $byParent[$pid][] = $cat;
        }

        $roots = $byParent[0] ?? [];
        foreach ($roots as &$root) {
            $root['children'] = $byParent[(int) $root['id']] ?? [];
        }
        unset($root);

        return $roots;
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function allForAdmin(): array
    {
        $stmt = $this->pdo->query(<<<'SQL'
            SELECT c.*, p.name AS parent_name,
                   (SELECT COUNT(*) FROM products pr WHERE pr.category_id = c.id) AS product_count
            FROM categories c
            LEFT JOIN categories p ON p.id = c.parent_id
            ORDER BY COALESCE(p.position, c.position), c.parent_id NULLS FIRST, c.position, c.name
        SQL);
        return $stmt->fetchAll();
    }

    /**
     * @return array<string, mixed>|null
     */
    public function findBySlug(string $slug): ?array
    {
        $stmt = $this->pdo->prepare('SELECT * FROM categories WHERE slug = :slug AND is_active = TRUE');
        $stmt->execute(['slug' => $slug]);
        $row = $stmt->fetch();
        return $row ?: null;
    }

    /**
     * @return list<int>
     */
    public function getDescendantIds(int $categoryId): array
    {
        $stmt = $this->pdo->prepare('SELECT id FROM categories WHERE id = :id OR parent_id = :pid');
        $stmt->execute(['id' => $categoryId, 'pid' => $categoryId]);
        return array_map(static fn (array $r): int => (int) $r['id'], $stmt->fetchAll());
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function allBrands(): array
    {
        return $this->pdo->query('SELECT * FROM brands ORDER BY name ASC')->fetchAll();
    }

    public function create(array $data): int
    {
        $stmt = $this->pdo->prepare(<<<'SQL'
            INSERT INTO categories (parent_id, name, slug, description, position, is_active)
            VALUES (:parent_id, :name, :slug, :description, :position, :is_active)
            RETURNING id
        SQL);
        $stmt->execute([
            'parent_id' => $data['parent_id'] ?: null,
            'name' => $data['name'],
            'slug' => $data['slug'],
            'description' => $data['description'] ?? null,
            'position' => (int) ($data['position'] ?? 0),
            'is_active' => (bool) ($data['is_active'] ?? true),
        ]);
        return (int) $stmt->fetchColumn();
    }

    public function toggleActive(int $id): void
    {
        $stmt = $this->pdo->prepare('UPDATE categories SET is_active = NOT is_active WHERE id = :id');
        $stmt->execute(['id' => $id]);
    }
}
