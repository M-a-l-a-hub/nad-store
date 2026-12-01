<?php

declare(strict_types=1);

namespace App\Repositories;

use PDO;

final class OrderRepository
{
    public function __construct(private readonly PDO $pdo)
    {
    }

    public function getPdo(): PDO
    {
        return $this->pdo;
    }

    /**
     * @return array<string, mixed>|null
     */
    public function findByOrderNumber(string $orderNumber): ?array
    {
        $stmt = $this->pdo->prepare(<<<'SQL'
            SELECT o.*, dz.commune, dz.estimated_hours
            FROM orders o
            JOIN delivery_zones dz ON dz.id = o.zone_id
            WHERE o.order_number = :num
        SQL);
        $stmt->execute(['num' => strtoupper(trim($orderNumber))]);
        $order = $stmt->fetch();
        if (!$order) {
            return null;
        }
        $order['items'] = $this->getItems((int) $order['id']);
        $order['history'] = $this->getHistory((int) $order['id']);
        $order['payment'] = $this->getLatestPayment((int) $order['id']);
        return $order;
    }

    /**
     * @return array<string, mixed>|null
     */
    public function findById(int $id): ?array
    {
        $stmt = $this->pdo->prepare(<<<'SQL'
            SELECT o.*, dz.commune, dz.estimated_hours
            FROM orders o
            JOIN delivery_zones dz ON dz.id = o.zone_id
            WHERE o.id = :id
        SQL);
        $stmt->execute(['id' => $id]);
        $order = $stmt->fetch();
        if (!$order) {
            return null;
        }
        $order['items'] = $this->getItems($id);
        $order['history'] = $this->getHistory($id);
        $order['payment'] = $this->getLatestPayment($id);
        return $order;
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function getItems(int $orderId): array
    {
        $stmt = $this->pdo->prepare('SELECT * FROM order_items WHERE order_id = :id ORDER BY id ASC');
        $stmt->execute(['id' => $orderId]);
        return $stmt->fetchAll();
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function getHistory(int $orderId): array
    {
        $stmt = $this->pdo->prepare(<<<'SQL'
            SELECT h.*, u.full_name AS actor_name
            FROM order_status_history h
            LEFT JOIN users u ON u.id = h.changed_by
            WHERE h.order_id = :id
            ORDER BY h.created_at ASC, h.id ASC
        SQL);
        $stmt->execute(['id' => $orderId]);
        return $stmt->fetchAll();
    }

    /**
     * @return array<string, mixed>|null
     */
    public function getLatestPayment(int $orderId): ?array
    {
        $stmt = $this->pdo->prepare('SELECT * FROM payments WHERE order_id = :id ORDER BY id DESC LIMIT 1');
        $stmt->execute(['id' => $orderId]);
        $row = $stmt->fetch();
        if (!$row) return null;
        if (is_string($row['raw_payload'] ?? null)) {
            $decoded = json_decode($row['raw_payload'], true);
            $row['raw_payload'] = is_array($decoded) ? $decoded : [];
        }
        return $row;
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function findByUser(int $userId): array
    {
        $stmt = $this->pdo->prepare(<<<'SQL'
            SELECT o.*, dz.commune,
                   (SELECT COUNT(*) FROM order_items oi WHERE oi.order_id = o.id) AS item_count
            FROM orders o
            JOIN delivery_zones dz ON dz.id = o.zone_id
            WHERE o.user_id = :uid
            ORDER BY o.created_at DESC
        SQL);
        $stmt->execute(['uid' => $userId]);
        return $stmt->fetchAll();
    }

    /**
     * @return array<string, mixed>|null
     */
    public function findForTracking(string $orderNumber, string $phone): ?array
    {
        $cleanNum = strtoupper(trim($orderNumber));
        $cleanPhone = preg_replace('/\s+/', '', trim($phone)) ?? '';

        $order = $this->findByOrderNumber($cleanNum);
        if (!$order) {
            return null;
        }

        $storedPhone = preg_replace('/\s+/', '', (string) $order['customer_phone']) ?? '';
        // Compare last 9 digits to accept 081... or +24381...
        $tailStored = substr($storedPhone, -9);
        $tailInput = substr($cleanPhone, -9);

        if ($tailInput === '' || $tailStored !== $tailInput) {
            return null;
        }

        return $order;
    }

    /**
     * @param array<string, mixed> $filters
     * @return list<array<string, mixed>>
     */
    public function listForAdmin(array $filters = []): array
    {
        $where = ['1=1'];
        $params = [];

        if (!empty($filters['status'])) {
            $where[] = 'o.status = :status';
            $params['status'] = (string) $filters['status'];
        }
        if (!empty($filters['payment_method'])) {
            $where[] = 'o.payment_method = :pm';
            $params['pm'] = (string) $filters['payment_method'];
        }
        if (!empty($filters['date_from'])) {
            $where[] = 'o.created_at >= :date_from';
            $params['date_from'] = (string) $filters['date_from'] . ' 00:00:00';
        }
        if (!empty($filters['date_to'])) {
            $where[] = 'o.created_at <= :date_to';
            $params['date_to'] = (string) $filters['date_to'] . ' 23:59:59';
        }
        if (!empty($filters['q'])) {
            $where[] = '(o.order_number ILIKE :q_order OR o.customer_name ILIKE :q_name OR o.customer_phone ILIKE :q_phone)';
            $search = '%' . trim((string) $filters['q']) . '%';
            $params['q_order'] = $search;
            $params['q_name'] = $search;
            $params['q_phone'] = $search;
        }

        $sql = 'SELECT o.*, dz.commune, (SELECT COUNT(*) FROM order_items oi WHERE oi.order_id = o.id) AS item_count
                FROM orders o
                JOIN delivery_zones dz ON dz.id = o.zone_id
                WHERE ' . implode(' AND ', $where) . '
                ORDER BY o.created_at DESC LIMIT 200';

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll();
    }

    /**
     * Dashboard KPIs for admin (A-12).
     *
     * @return array<string, mixed>
     */
    public function getDashboardStats(): array
    {
        $salesSql = <<<'SQL'
            SELECT
              COALESCE(SUM(CASE WHEN created_at >= date_trunc('day', now()) AND status NOT IN ('pending_payment','cancelled','refunded') THEN total ELSE 0 END), 0) AS today_sales,
              COALESCE(SUM(CASE WHEN created_at >= date_trunc('week', now()) AND status NOT IN ('pending_payment','cancelled','refunded') THEN total ELSE 0 END), 0) AS week_sales,
              COALESCE(SUM(CASE WHEN created_at >= date_trunc('month', now()) AND status NOT IN ('pending_payment','cancelled','refunded') THEN total ELSE 0 END), 0) AS month_sales,
              COUNT(CASE WHEN status IN ('confirmed','preparing') THEN 1 END) AS to_process_count,
              COUNT(CASE WHEN status = 'pending_payment' THEN 1 END) AS pending_payment_count,
              COUNT(CASE WHEN status = 'shipped' THEN 1 END) AS shipped_count
            FROM orders
        SQL;
        $kpis = $this->pdo->query($salesSql)->fetch() ?: [];

        $topProducts = $this->pdo->query(<<<'SQL'
            SELECT oi.product_name, SUM(oi.quantity) AS units_sold, SUM(oi.quantity * oi.unit_price) AS revenue
            FROM order_items oi
            JOIN orders o ON o.id = oi.order_id
            WHERE o.status NOT IN ('cancelled','refunded')
            GROUP BY oi.product_name
            ORDER BY units_sold DESC
            LIMIT 5
        SQL)->fetchAll();

        $lowStock = $this->pdo->query(<<<'SQL'
            SELECT pv.id, pv.sku, pv.size, pv.color, pv.stock_qty, pv.reserved_qty,
                   (pv.stock_qty - pv.reserved_qty) AS available_qty, pv.low_stock_threshold,
                   p.name AS product_name, p.id AS product_id
            FROM product_variants pv
            JOIN products p ON p.id = pv.product_id
            WHERE (pv.stock_qty - pv.reserved_qty) <= pv.low_stock_threshold
              AND p.is_active = TRUE
            ORDER BY available_qty ASC, p.name ASC
            LIMIT 10
        SQL)->fetchAll();

        $recentOrders = $this->listForAdmin();

        return [
            'kpis' => $kpis,
            'top_products' => $topProducts,
            'low_stock' => $lowStock,
            'recent_orders' => array_slice($recentOrders, 0, 8),
        ];
    }
}
