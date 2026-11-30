<?php

declare(strict_types=1);

namespace App\Gateways;

interface MailerInterface
{
    public function send(string $to, string $subject, string $body, ?int $orderId = null): void;
}
