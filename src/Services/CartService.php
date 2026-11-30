<?php

declare(strict_types=1);

namespace App\Services;

use App\Repositories\CartRepository;
use App\Repositories\SettingsRepository;
use App\Support\Money;

final class CartService
{
    public const COOKIE_NAME = 'nad_cart_token';

    public function __construct(
        private readonly CartRepository $carts,
        private readonly SettingsRepository $settings,
    ) {
    }

    public function getOrCreateToken(): string
    {
        if (!empty($_COOKIE[self::COOKIE_NAME]) && preg_match('/^[a-f0-9]{32,64}$/', (string) $_COOKIE[self::COOKIE_NAME])) {
            return (string) $_COOKIE[self::COOKIE_NAME];
        }
        if (!empty($_SESSION[self::COOKIE_NAME]) && is_string($_SESSION[self::COOKIE_NAME])) {
            return $_SESSION[self::COOKIE_NAME];
        }

        $token = bin2hex(random_bytes(24));
        $_SESSION[self::COOKIE_NAME] = $token;
        if (!headers_sent()) {
            setcookie(self::COOKIE_NAME, $token, [
                'expires' => time() + (86400 * 30),
                'path' => '/',
                'httponly' => true,
                'secure' => ((!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') || (($_ENV['APP_ENV'] ?? 'local') === 'production')),
                'samesite' => 'Lax',
            ]);
        }
        return $token;
    }

    /**
     * @return array{
     *   cart_id: int,
     *   items: list<array<string, mixed>>,
     *   item_count: int,
     *   subtotal: string,
     *   subtotal_cdf: string,
     *   usd_cdf_rate: int
     * }
     */
    public function getSummary(?int $userId = null): array
    {
        $token = $this->getOrCreateToken();
        $cartId = $this->carts->getOrCreateCartId($token, $userId);
        $items = $this->carts->getItems($cartId);

        $subtotal = Money::zero('USD');
        $count = 0;
        $rate = $this->settings->getUsdCdfRate();

        foreach ($items as &$item) {
            $qty = (int) $item['quantity'];
            $available = max(0, (int) $item['available_qty']);
            if ($available <= 0) {
                $qty = 0;
                $this->carts->setItemQuantity($cartId, (int) $item['variant_id'], 0);
                $item['quantity'] = 0;
                $item['unavailable'] = true;
            } elseif ($qty > $available) {
                $qty = $available;
                $this->carts->setItemQuantity($cartId, (int) $item['variant_id'], $qty);
                $item['quantity'] = $qty;
            }
            if ($qty === 0) {
                $item['line_total'] = '0.00';
                $item['line_total_usd'] = '$0.00';
                $item['line_total_cdf'] = '0 FC';
                continue;
            }
            $unit = Money::fromDecimal((string) $item['unit_price']);
            $lineTotal = $unit->multiply($qty);
            $subtotal = $subtotal->add($lineTotal);
            $count += $qty;
            $item['line_total'] = $lineTotal->toDecimal();
            $item['line_total_usd'] = $lineTotal->formatUsd();
            $item['line_total_cdf'] = $lineTotal->formatCdf($rate);
        }
        unset($item);
        $items = array_values(array_filter(
            $items,
            static fn (array $item): bool => (int) $item['quantity'] > 0
        ));

        return [
            'cart_id' => $cartId,
            'items' => $items,
            'item_count' => $count,
            'subtotal' => $subtotal->toDecimal(),
            'subtotal_usd' => $subtotal->formatUsd(),
            'subtotal_cdf' => $subtotal->formatCdf($rate),
            'usd_cdf_rate' => $rate,
        ];
    }

    public function add(int $variantId, int $quantity = 1, ?int $userId = null): void
    {
        if ($quantity < 1) {
            throw new \InvalidArgumentException('La quantité doit être d\'au moins 1.');
        }

        $variant = $this->carts->findVariant($variantId);
        if (!$variant || !$variant['is_active']) {
            throw new \RuntimeException('Article introuvable ou indisponible.');
        }

        $available = (int) $variant['available_qty'];
        if ($available <= 0) {
            throw new \RuntimeException('Cette taille/couleur est actuellement épuisée.');
        }

        $token = $this->getOrCreateToken();
        $cartId = $this->carts->getOrCreateCartId($token, $userId);
        $existing = $this->carts->getItemQuantity($cartId, $variantId);
        $newQty = $existing + $quantity;

        if ($newQty > $available) {
            throw new \RuntimeException("Stock insuffisant : il ne reste que {$available} exemplaire(s) disponible(s).");
        }

        $this->carts->setItemQuantity($cartId, $variantId, $newQty);
    }

    public function updateQuantity(int $variantId, int $quantity, ?int $userId = null): void
    {
        $token = $this->getOrCreateToken();
        $cartId = $this->carts->getOrCreateCartId($token, $userId);

        if ($quantity <= 0) {
            $this->carts->setItemQuantity($cartId, $variantId, 0);
            return;
        }

        $variant = $this->carts->findVariant($variantId);
        if (!$variant) {
            throw new \RuntimeException('Variante introuvable.');
        }

        $available = (int) $variant['available_qty'];
        if ($quantity > $available) {
            throw new \RuntimeException("Stock disponible insuffisant (max : {$available}).");
        }

        $this->carts->setItemQuantity($cartId, $variantId, $quantity);
    }

    public function clear(?int $userId = null): void
    {
        $token = $this->getOrCreateToken();
        $cartId = $this->carts->getOrCreateCartId($token, $userId);
        $this->carts->clear($cartId);
    }
}
