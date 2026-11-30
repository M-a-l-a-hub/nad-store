<?php

declare(strict_types=1);

namespace App\Domain;

enum OrderStatus: string
{
    case PendingPayment = 'pending_payment';
    case Confirmed = 'confirmed';
    case Preparing = 'preparing';
    case Shipped = 'shipped';
    case Delivered = 'delivered';
    case Cancelled = 'cancelled';
    case Refunded = 'refunded';

    public function label(): string
    {
        return match ($this) {
            self::PendingPayment => 'En attente de paiement',
            self::Confirmed => 'Confirmée',
            self::Preparing => 'En préparation',
            self::Shipped => 'Expédiée',
            self::Delivered => 'Livrée',
            self::Cancelled => 'Annulée',
            self::Refunded => 'Remboursée',
        };
    }

    public function badgeClass(): string
    {
        return match ($this) {
            self::PendingPayment => 'bg-amber-100 text-amber-800 border border-amber-200',
            self::Confirmed => 'bg-blue-100 text-blue-800 border border-blue-200',
            self::Preparing => 'bg-indigo-100 text-indigo-800 border border-indigo-200',
            self::Shipped => 'bg-purple-100 text-purple-800 border border-purple-200',
            self::Delivered => 'bg-emerald-100 text-emerald-800 border border-emerald-200',
            self::Cancelled => 'bg-neutral-200 text-neutral-700 border border-neutral-300',
            self::Refunded => 'bg-rose-100 text-rose-800 border border-rose-200',
        };
    }

    /**
     * @return list<self>
     */
    public function allowedNextStatuses(): array
    {
        return match ($this) {
            self::PendingPayment => [self::Confirmed, self::Cancelled],
            self::Confirmed => [self::Preparing, self::Cancelled],
            self::Preparing => [self::Shipped, self::Cancelled],
            self::Shipped => [self::Delivered, self::Cancelled],
            self::Delivered => [self::Refunded],
            self::Cancelled => [],
            self::Refunded => [],
        };
    }

    public function canTransitionTo(self $next): bool
    {
        return in_array($next, $this->allowedNextStatuses(), true);
    }
}
