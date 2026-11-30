<?php

declare(strict_types=1);

namespace App\Repositories;

use PDO;

final class BannerRepository
{
    public function __construct(private readonly PDO $pdo)
    {
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function activeByPlacement(string $placement = 'hero'): array
    {
        $stmt = $this->pdo->prepare(<<<'SQL'
            SELECT * FROM banners
            WHERE placement = :placement
              AND is_active = TRUE
              AND (starts_at IS NULL OR starts_at <= now())
              AND (ends_at IS NULL OR ends_at >= now())
            ORDER BY position ASC, id ASC
        SQL);
        $stmt->execute(['placement' => $placement]);
        return $stmt->fetchAll();
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function all(): array
    {
        return $this->pdo->query('SELECT * FROM banners ORDER BY placement ASC, position ASC, id DESC')->fetchAll();
    }

    public function create(array $data): int
    {
        $stmt = $this->pdo->prepare(<<<'SQL'
            INSERT INTO banners (title, subtitle, badge_text, cta_label, cta_url, image_url, placement, position, starts_at, ends_at, is_active)
            VALUES (:title, :subtitle, :badge_text, :cta_label, :cta_url, :image_url, :placement, :position, :starts_at, :ends_at, :is_active)
            RETURNING id
        SQL);
        $stmt->execute([
            'title' => $data['title'],
            'subtitle' => $data['subtitle'] ?: null,
            'badge_text' => $data['badge_text'] ?: null,
            'cta_label' => $data['cta_label'] ?: 'Découvrir',
            'cta_url' => $data['cta_url'] ?: '/catalogue',
            'image_url' => $data['image_url'],
            'placement' => $data['placement'] ?? 'hero',
            'position' => (int) ($data['position'] ?? 0),
            'starts_at' => $data['starts_at'] ?: null,
            'ends_at' => $data['ends_at'] ?: null,
            'is_active' => (bool) ($data['is_active'] ?? true),
        ]);
        return (int) $stmt->fetchColumn();
    }

    public function toggleActive(int $id): void
    {
        $stmt = $this->pdo->prepare('UPDATE banners SET is_active = NOT is_active WHERE id = :id');
        $stmt->execute(['id' => $id]);
    }
}
