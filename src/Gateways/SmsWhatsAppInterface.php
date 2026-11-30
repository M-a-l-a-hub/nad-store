<?php

declare(strict_types=1);

namespace App\Gateways;

interface SmsWhatsAppInterface
{
    public function sendSms(string $phone, string $message, ?int $orderId = null): void;

    public function sendWhatsApp(string $phone, string $message, ?int $orderId = null): void;
}
