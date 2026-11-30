<?php

declare(strict_types=1);

namespace App\Gateways;

use App\Domain\PaymentStatus;
use Psr\Http\Message\ServerRequestInterface;

interface PaymentGatewayInterface
{
    /**
     * @param array<string, mixed> $order
     */
    public function initiate(array $order, string $phone, string $operator): PaymentResult;

    public function parseWebhook(ServerRequestInterface $request): WebhookEvent;

    public function status(string $providerRef): PaymentStatus;
}
