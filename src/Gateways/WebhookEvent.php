<?php

declare(strict_types=1);

namespace App\Gateways;

use App\Domain\PaymentStatus;

final readonly class WebhookEvent
{
    /**
     * @param array<string, mixed> $rawPayload
     */
    public function __construct(
        public string $providerRef,
        public string $orderNumber,
        public PaymentStatus $status,
        public string $amount,
        public string $currency,
        public array $rawPayload,
    ) {
    }
}
