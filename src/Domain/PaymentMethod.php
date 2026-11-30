<?php

declare(strict_types=1);

namespace App\Domain;

enum PaymentMethod: string
{
    case Mpesa = 'mpesa';
    case AirtelMoney = 'airtel_money';
    case OrangeMoney = 'orange_money';
    case Card = 'card';
    case Cod = 'cod';

    public function label(): string
    {
        return match ($this) {
            self::Mpesa => 'M-Pesa (Vodacom)',
            self::AirtelMoney => 'Airtel Money',
            self::OrangeMoney => 'Orange Money',
            self::Card => 'Carte bancaire (Visa / Mastercard)',
            self::Cod => 'Paiement à la livraison',
        };
    }

    public function shortLabel(): string
    {
        return match ($this) {
            self::Mpesa => 'M-Pesa',
            self::AirtelMoney => 'Airtel Money',
            self::OrangeMoney => 'Orange Money',
            self::Card => 'Carte',
            self::Cod => 'À la livraison',
        };
    }

    public function isMobileMoney(): bool
    {
        return match ($this) {
            self::Mpesa, self::AirtelMoney, self::OrangeMoney => true,
            default => false,
        };
    }
}
