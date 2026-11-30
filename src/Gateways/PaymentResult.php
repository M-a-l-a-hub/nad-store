<?php

declare(strict_types=1);

namespace App\Gateways;

use App\Domain\PaymentStatus;

final readonly class PaymentResult
{
    public function __construct(
        public string $provider,
        public string $providerRef,
        public PaymentStatus $status,
        public string $message,
        public ?string $redirectUrl = null,
    ) {
    }
}
