<?php

declare(strict_types=1);

namespace App\Gateways;

use App\Domain\PaymentStatus;
use Psr\Http\Message\ServerRequestInterface;

final class SandboxMobileMoneyGateway implements PaymentGatewayInterface
{
    public function __construct(
        private readonly string $webhookSecret,
    ) {
    }

    public function initiate(array $order, string $phone, string $operator): PaymentResult
    {
        $ref = 'MM-' . strtoupper(substr($operator, 0, 3)) . '-' . strtoupper(bin2hex(random_bytes(6)));
        return new PaymentResult(
            provider: 'sandbox',
            providerRef: $ref,
            status: PaymentStatus::Pending,
            message: sprintf(
                'MODE DÉMONSTRATION : aucune demande USSD réelle n’a été envoyée pour %s (%s).',
                $phone,
                strtoupper(str_replace('_', ' ', $operator))
            ),
        );
    }

    public function parseWebhook(ServerRequestInterface $request): WebhookEvent
    {
        $rawBody = (string) $request->getBody();
        $signature = $request->getHeaderLine('X-Webhook-Signature');

        $expected = hash_hmac('sha256', $rawBody, $this->webhookSecret);
        if ($signature === '' || !hash_equals($expected, $signature)) {
            throw new \RuntimeException('Signature webhook invalide.');
        }

        $payload = json_decode($rawBody, true);
        if (!is_array($payload)) {
            throw new \RuntimeException('Charge utile webhook JSON invalide.');
        }

        $status = match ($payload['status'] ?? '') {
            'succeeded', 'paid', 'success' => PaymentStatus::Succeeded,
            'failed', 'cancelled' => PaymentStatus::Failed,
            'refunded' => PaymentStatus::Refunded,
            default => PaymentStatus::Pending,
        };

        return new WebhookEvent(
            providerRef: (string) ($payload['provider_ref'] ?? ''),
            orderNumber: (string) ($payload['order_number'] ?? ''),
            status: $status,
            amount: (string) ($payload['amount'] ?? '0.00'),
            currency: strtoupper((string) ($payload['currency'] ?? 'USD')),
            rawPayload: $payload,
        );
    }

    public function status(string $providerRef): PaymentStatus
    {
        return PaymentStatus::Pending;
    }

    public function signPayload(string $jsonPayload): string
    {
        return hash_hmac('sha256', $jsonPayload, $this->webhookSecret);
    }
}
