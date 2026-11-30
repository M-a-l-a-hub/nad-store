<?php

declare(strict_types=1);

namespace App\Services;

use App\Domain\OrderStatus;
use App\Domain\PaymentMethod;
use App\Domain\PaymentStatus;
use App\Gateways\PaymentGatewayInterface;
use App\Gateways\WebhookEvent;
use App\Repositories\AuditLogRepository;
use App\Repositories\CouponRepository;
use App\Repositories\DeliveryZoneRepository;
use App\Repositories\OrderRepository;
use App\Repositories\SettingsRepository;
use App\Support\Money;
use PDO;
use Psr\Log\LoggerInterface;

final class OrderService
{
    public function __construct(
        private readonly PDO $pdo,
        private readonly OrderRepository $orders,
        private readonly DeliveryZoneRepository $zones,
        private readonly CouponRepository $coupons,
        private readonly SettingsRepository $settings,
        private readonly StockService $stock,
        private readonly CartService $cart,
        private readonly PaymentGatewayInterface $gateway,
        private readonly NotificationService $notifications,
        private readonly AuditLogRepository $auditLogs,
        private readonly LoggerInterface $logger,
    ) {
    }

    /**
     * Creates an order atomically inside a DB transaction (PRD C-09, C-10, C-11).
     *
     * @param array<string, mixed> $input
     * @return array<string, mixed>
     */
    public function placeOrder(array $input, ?int $userId = null): array
    {
        $cartSummary = $this->cart->getSummary($userId);
        $items = $cartSummary['items'];
        if ($items === []) {
            throw new \RuntimeException('Votre panier est vide.');
        }

        $name = trim((string) ($input['customer_name'] ?? ''));
        $phone = preg_replace('/\s+/', '', trim((string) ($input['customer_phone'] ?? ''))) ?? '';
        $email = trim((string) ($input['customer_email'] ?? ''));
        $address = trim((string) ($input['address_line'] ?? ''));
        $notes = trim((string) ($input['notes'] ?? ''));
        $zoneId = (int) ($input['zone_id'] ?? 0);
        $paymentPhone = preg_replace('/\s+/', '', trim((string) ($input['payment_phone'] ?? $phone))) ?? $phone;
        $method = PaymentMethod::tryFrom((string) ($input['payment_method'] ?? ''));

        if ($name === '' || mb_strlen($phone) < 9 || $address === '') {
            throw new \InvalidArgumentException('Veuillez renseigner votre nom complet, téléphone valide et adresse.');
        }
        if ($method === null) {
            throw new \InvalidArgumentException('Mode de paiement invalide.');
        }

        $zone = $this->zones->findActive($zoneId);
        if (!$zone) {
            throw new \InvalidArgumentException('Zone de livraison invalide.');
        }

        $subtotal = Money::fromDecimal((string) $cartSummary['subtotal']);
        $deliveryFee = Money::fromDecimal((string) $zone['fee']);

        $discount = Money::zero('USD');
        $couponId = null;
        if (!empty($input['coupon_code'])) {
            $coupon = $this->coupons->findValid((string) $input['coupon_code'], $subtotal);
            if (!$coupon) {
                throw new \InvalidArgumentException('Code promo invalide, expiré ou montant minimum non atteint.');
            }
            $discount = $this->coupons->computeDiscount($coupon, $subtotal);
            $couponId = (int) $coupon['id'];
        }

        $total = $subtotal->add($deliveryFee)->subtract($discount)->minZero();

        // COD business guards (C-11)
        if ($method === PaymentMethod::Cod) {
            if (!$zone['cod_allowed']) {
                throw new \InvalidArgumentException("Le paiement à la livraison n'est pas disponible pour {$zone['commune']}.");
            }
            if ($zone['cod_max_amount'] !== null) {
                $maxCod = Money::fromDecimal((string) $zone['cod_max_amount']);
                if ($total->greaterThan($maxCod)) {
                    throw new \InvalidArgumentException(
                        "Le paiement à la livraison est limité à {$maxCod->formatUsd()} dans cette commune. Veuillez utiliser Mobile Money."
                    );
                }
            }
        }

        $rate = $this->settings->getUsdCdfRate();
        $orderNumber = $this->generateOrderNumber();
        $initialStatus = $method === PaymentMethod::Cod ? OrderStatus::Confirmed : OrderStatus::PendingPayment;
        $expiresAt = $method->isMobileMoney()
            ? (new \DateTimeImmutable('+30 minutes'))->format('c')
            : null;

        $this->pdo->beginTransaction();
        try {
            // 1. Atomic stock reservation for every line
            foreach ($items as $item) {
                $this->stock->reserve((int) $item['variant_id'], (int) $item['quantity']);
            }

            // 2. Create order record
            $stmt = $this->pdo->prepare(<<<'SQL'
                INSERT INTO orders (
                    order_number, user_id, customer_name, customer_phone, customer_email,
                    zone_id, address_line, subtotal, delivery_fee, discount, total,
                    currency, usd_cdf_rate, coupon_id, payment_method, status, notes, expires_at
                ) VALUES (
                    :order_number, :user_id, :customer_name, :customer_phone, :customer_email,
                    :zone_id, :address_line, :subtotal, :delivery_fee, :discount, :total,
                    'USD', :usd_cdf_rate, :coupon_id, :payment_method, :status, :notes, :expires_at
                )
                RETURNING id
            SQL);
            $stmt->execute([
                'order_number' => $orderNumber,
                'user_id' => $userId,
                'customer_name' => $name,
                'customer_phone' => $phone,
                'customer_email' => $email !== '' ? $email : null,
                'zone_id' => $zoneId,
                'address_line' => $address,
                'subtotal' => $subtotal->toDecimal(),
                'delivery_fee' => $deliveryFee->toDecimal(),
                'discount' => $discount->toDecimal(),
                'total' => $total->toDecimal(),
                'usd_cdf_rate' => $rate,
                'coupon_id' => $couponId,
                'payment_method' => $method->value,
                'status' => $initialStatus->value,
                'notes' => $notes !== '' ? $notes : null,
                'expires_at' => $expiresAt,
            ]);
            $orderId = (int) $stmt->fetchColumn();

            // 3. Snapshot order items
            $itemStmt = $this->pdo->prepare(<<<'SQL'
                INSERT INTO order_items (order_id, variant_id, product_name, sku, size, color, unit_price, quantity)
                VALUES (:order_id, :variant_id, :product_name, :sku, :size, :color, :unit_price, :quantity)
            SQL);
            foreach ($items as $item) {
                $itemStmt->execute([
                    'order_id' => $orderId,
                    'variant_id' => (int) $item['variant_id'],
                    'product_name' => (string) $item['product_name'],
                    'sku' => (string) $item['sku'],
                    'size' => (string) $item['size'],
                    'color' => (string) $item['color'],
                    'unit_price' => (string) $item['unit_price'],
                    'quantity' => (int) $item['quantity'],
                ]);
            }

            // 4. Increment coupon if used
            if ($couponId !== null) {
                $this->coupons->incrementUsage($couponId);
            }

            // 5. Status history
            $histNote = $method === PaymentMethod::Cod
                ? 'Commande à la livraison créée — confirmation téléphonique avant préparation.'
                : 'Commande créée — en attente de confirmation Mobile Money.';
            $this->insertHistory($orderId, null, $initialStatus->value, $userId, $histNote);

            // 6. Create a pending payment record. The external API call is deliberately
            // performed only after commit so a slow provider never holds DB locks.
            if ($method->isMobileMoney() || $method === PaymentMethod::Card) {
                $payStmt = $this->pdo->prepare(<<<'SQL'
                    INSERT INTO payments (order_id, provider, phone, amount, currency, status)
                    VALUES (:order_id, 'initializing', :phone, :amount, 'USD', 'initiated')
                SQL);
                $payStmt->execute([
                    'order_id' => $orderId,
                    'phone' => $paymentPhone,
                    'amount' => $total->toDecimal(),
                ]);
            }

            $this->pdo->commit();
        } catch (\Throwable $e) {
            $this->pdo->rollBack();
            throw $e;
        }

        if ($method->isMobileMoney() || $method === PaymentMethod::Card) {
            try {
                $payResult = $this->gateway->initiate([
                    'id' => $orderId,
                    'order_number' => $orderNumber,
                    'total' => $total->toDecimal(),
                    'currency' => 'USD',
                ], $paymentPhone, $method->value);

                $updatePayment = $this->pdo->prepare(<<<'SQL'
                    UPDATE payments
                    SET provider = :provider,
                        provider_ref = :provider_ref,
                        status = CASE WHEN status = 'initiated' THEN :status ELSE status END,
                        raw_payload = :payload
                    WHERE order_id = :order_id
                    ORDER BY id DESC
                    LIMIT 1
                SQL);
                $updatePayment->execute([
                    'provider' => $payResult->provider,
                    'provider_ref' => $payResult->providerRef,
                    'status' => $payResult->status->value,
                    'payload' => json_encode(['message' => $payResult->message], JSON_UNESCAPED_UNICODE),
                    'order_id' => $orderId,
                ]);
            } catch (\\Throwable $e) {
                $this->logger->error('Impossible de lancer le paiement externe', [
                    'order_id' => $orderId,
                    'error' => $e->getMessage(),
                ]);
                $this->pdo->beginTransaction();
                try {
                    $lock = $this->pdo->prepare('SELECT status FROM orders WHERE id = :id FOR UPDATE');
                    $lock->execute(['id' => $orderId]);
                    $currentStatus = $lock->fetchColumn();
                    $this->pdo->prepare("UPDATE payments SET status = 'failed' WHERE order_id = :id AND status = 'initiated'")
                        ->execute(['id' => $orderId]);
                    if ($currentStatus === OrderStatus::PendingPayment->value) {
                        $this->transitionStatusInternal($orderId, OrderStatus::Cancelled, null, 'Échec du lancement du paiement.');
                    }
                    $this->pdo->commit();
                } catch (\\Throwable $rollbackError) {
                    if ($this->pdo->inTransaction()) $this->pdo->rollBack();
                    $this->logger->error('Erreur lors de la clôture après échec de paiement', [
                        'order_id' => $orderId,
                        'error' => $rollbackError->getMessage(),
                    ]);
                }
                throw new \\RuntimeException('Le paiement n’a pas pu être lancé. Votre panier est conservé ; veuillez réessayer.');
            }
        }

        // Clear cart and send confirmation notifications
        $this->cart->clear($userId);
        $fullOrder = $this->orders->findById($orderId) ?? [];
        if ($fullOrder !== [] && $initialStatus === OrderStatus::Confirmed) {
            $this->notifications->sendOrderConfirmation($fullOrder);
        }

        return $fullOrder;
    }

    /**
     * Idempotent webhook handler (TRD Section 6).
     */
    public function handlePaymentWebhook(WebhookEvent $event): void
    {
        if ($event->providerRef === '' && $event->orderNumber === '') {
            throw new \RuntimeException('Référence paiement manquante.');
        }

        $this->pdo->beginTransaction();
        try {
            $stmt = $this->pdo->prepare(<<<'SQL'
                SELECT p.*, o.order_number, o.total AS order_total, o.currency AS order_currency, o.status AS order_status
                FROM payments p
                JOIN orders o ON o.id = p.order_id
                WHERE (p.provider_ref = :ref OR o.order_number = :order_num)
                ORDER BY p.id DESC
                LIMIT 1
                FOR UPDATE
            SQL);
            $stmt->execute([
                'ref' => $event->providerRef,
                'order_num' => $event->orderNumber,
            ]);
            $payment = $stmt->fetch();

            if (!$payment) {
                throw new \RuntimeException('Paiement introuvable.');
            }

            // Idempotency: already succeeded -> do nothing
            if ($payment['status'] === PaymentStatus::Succeeded->value) {
                $this->pdo->commit();
                return;
            }

            $orderId = (int) $payment['order_id'];
            $expectedAmount = Money::fromDecimal((string) $payment['order_total'], (string) $payment['order_currency']);
            $receivedAmount = Money::fromDecimal($event->amount, $event->currency);

            if ($event->status === PaymentStatus::Succeeded && !$expectedAmount->equals($receivedAmount)) {
                $this->logger->error('Montant webhook incohérent', [
                    'order_id' => $orderId,
                    'expected' => $expectedAmount->toDecimal(),
                    'received' => $receivedAmount->toDecimal(),
                ]);
                $this->insertHistory(
                    $orderId,
                    (string) $payment['order_status'],
                    (string) $payment['order_status'],
                    null,
                    "Alerte : montant reçu ({$receivedAmount->formatUsd()}) différent du total ({$expectedAmount->formatUsd()})."
                );
                $this->pdo->commit();
                return;
            }

            $updPay = $this->pdo->prepare(<<<'SQL'
                UPDATE payments
                SET status = :status,
                    raw_payload = :payload,
                    paid_at = CASE WHEN :is_paid THEN now() ELSE paid_at END
                WHERE id = :id
            SQL);
            $isPaid = $event->status === PaymentStatus::Succeeded;
            $updPay->execute([
                'status' => $event->status->value,
                'payload' => json_encode($event->rawPayload, JSON_UNESCAPED_UNICODE),
                'is_paid' => $isPaid ? 1 : 0,
                'id' => (int) $payment['id'],
            ]);

            if ($isPaid && $payment['order_status'] === OrderStatus::PendingPayment->value) {
                $this->pdo->prepare("UPDATE orders SET status = 'confirmed', expires_at = NULL WHERE id = :id")
                    ->execute(['id' => $orderId]);
                $this->insertHistory($orderId, OrderStatus::PendingPayment->value, OrderStatus::Confirmed->value, null, 'Paiement Mobile Money confirmé par webhook.');
            } elseif ($event->status === PaymentStatus::Failed && $payment['order_status'] === OrderStatus::PendingPayment->value) {
                $this->transitionStatusInternal($orderId, OrderStatus::Cancelled, null, 'Paiement Mobile Money échoué.');
            }

            $this->pdo->commit();
        } catch (\Throwable $e) {
            $this->pdo->rollBack();
            throw $e;
        }

        if ($event->status === PaymentStatus::Succeeded) {
            $order = $this->orders->findByOrderNumber($event->orderNumber);
            if ($order) {
                $this->notifications->sendOrderConfirmation($order);
            }
        }
    }

    /**
     * Admin status transition with stock commit/release and audit log.
     */
    public function transitionStatus(int $orderId, OrderStatus $nextStatus, int $actorUserId, ?string $note = null, ?string $ip = null): void
    {
        $this->pdo->beginTransaction();
        try {
            $order = $this->transitionStatusInternal($orderId, $nextStatus, $actorUserId, $note);
            $this->auditLogs->record($actorUserId, 'order_status_change', 'order', $orderId, [
                'from' => $order['status'],
                'to' => $nextStatus->value,
                'note' => $note,
            ], $ip);
            $this->pdo->commit();
        } catch (\Throwable $e) {
            $this->pdo->rollBack();
            throw $e;
        }

        $updated = $this->orders->findById($orderId);
        if ($updated) {
            $this->notifications->sendStatusUpdate($updated, $nextStatus->label());
        }
    }

    /**
     * Cancels expired unpaid Mobile Money orders (run by bin/expire-orders.php).
     */
    public function expirePendingOrders(): int
    {
        $stmt = $this->pdo->query(<<<'SQL'
            SELECT id FROM orders
            WHERE status = 'pending_payment'
              AND expires_at IS NOT NULL
              AND expires_at < now()
        SQL);
        $ids = array_map('intval', $stmt->fetchAll(PDO::FETCH_COLUMN));

        $count = 0;
        foreach ($ids as $orderId) {
            $this->pdo->beginTransaction();
            try {
                // Re-check under lock: a webhook may have confirmed the payment
                // after the initial candidate query but before this worker runs.
                $lock = $this->pdo->prepare('SELECT status, expires_at FROM orders WHERE id = :id FOR UPDATE');
                $lock->execute(['id' => $orderId]);
                $current = $lock->fetch();
                if (!$current
                    || $current['status'] !== OrderStatus::PendingPayment->value
                    || $current['expires_at'] === null
                    || new \DateTimeImmutable((string) $current['expires_at']) >= new \DateTimeImmutable()
                ) {
                    $this->pdo->commit();
                    continue;
                }

                $this->transitionStatusInternal($orderId, OrderStatus::Cancelled, null, 'Expiration automatique après 30 minutes sans paiement.');
                $this->pdo->commit();
                $count++;
            } catch (\Throwable $e) {
                if ($this->pdo->inTransaction()) $this->pdo->rollBack();
                $this->logger->error('Erreur expiration commande', ['order_id' => $orderId, 'error' => $e->getMessage()]);
            }
        }

        return $count;
    }

    /**
     * @return array<string, mixed>
     */
    private function transitionStatusInternal(int $orderId, OrderStatus $nextStatus, ?int $actorUserId, ?string $note): array
    {
        $stmt = $this->pdo->prepare('SELECT * FROM orders WHERE id = :id FOR UPDATE');
        $stmt->execute(['id' => $orderId]);
        $order = $stmt->fetch();

        if (!$order) {
            throw new \RuntimeException('Commande introuvable.');
        }

        $currentStatus = OrderStatus::from((string) $order['status']);
        if (!$currentStatus->canTransitionTo($nextStatus)) {
            throw new \InvalidArgumentException(
                "Transition invalide : {$currentStatus->label()} → {$nextStatus->label()}."
            );
        }

        $items = $this->orders->getItems($orderId);

        // Stock lifecycle rules (TRD Section 4)
        if ($nextStatus === OrderStatus::Shipped && in_array($currentStatus, [OrderStatus::Confirmed, OrderStatus::Preparing], true)) {
            foreach ($items as $item) {
                $this->stock->commitShipment((int) $item['variant_id'], (int) $item['quantity'], $orderId, $actorUserId);
            }
        } elseif ($nextStatus === OrderStatus::Cancelled) {
            if (in_array($currentStatus, [OrderStatus::PendingPayment, OrderStatus::Confirmed, OrderStatus::Preparing], true)) {
                foreach ($items as $item) {
                    $this->stock->releaseReservation((int) $item['variant_id'], (int) $item['quantity'], $orderId, $actorUserId);
                }
            } elseif ($currentStatus === OrderStatus::Shipped) {
                foreach ($items as $item) {
                    $this->stock->restockReturn((int) $item['variant_id'], (int) $item['quantity'], $orderId, $actorUserId);
                }
            }
        } elseif ($nextStatus === OrderStatus::Refunded && $currentStatus === OrderStatus::Delivered) {
            foreach ($items as $item) {
                $this->stock->restockReturn((int) $item['variant_id'], (int) $item['quantity'], $orderId, $actorUserId);
            }
        }

        $upd = $this->pdo->prepare('UPDATE orders SET status = :status WHERE id = :id');
        $upd->execute(['status' => $nextStatus->value, 'id' => $orderId]);

        $this->insertHistory($orderId, $currentStatus->value, $nextStatus->value, $actorUserId, $note);

        return $order;
    }

    private function insertHistory(int $orderId, ?string $fromStatus, string $toStatus, ?int $changedBy, ?string $note): void
    {
        $stmt = $this->pdo->prepare(<<<'SQL'
            INSERT INTO order_status_history (order_id, from_status, to_status, changed_by, note)
            VALUES (:order_id, :from_status, :to_status, :changed_by, :note)
        SQL);
        $stmt->execute([
            'order_id' => $orderId,
            'from_status' => $fromStatus,
            'to_status' => $toStatus,
            'changed_by' => $changedBy,
            'note' => $note,
        ]);
    }

    private function generateOrderNumber(): string
    {
        return 'NAD-' . date('ymd') . '-' . strtoupper(bin2hex(random_bytes(2)));
    }
}
