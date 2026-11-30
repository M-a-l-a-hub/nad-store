<?php

declare(strict_types=1);

namespace App\Support;

use App\Domain\OrderStatus;
use App\Domain\PaymentMethod;
use App\Domain\PaymentStatus;
use App\Domain\UserRole;
use Twig\Extension\AbstractExtension;
use Twig\TwigFilter;
use Twig\TwigFunction;

final class ViewHelpers extends AbstractExtension
{
    public function __construct(
        private readonly Csrf $csrf,
    ) {
    }

    public function getFunctions(): array
    {
        return [
            new TwigFunction('csrf_field', [$this, 'csrfField'], ['is_safe' => ['html']]),
            new TwigFunction('csrf_token', fn (): string => $this->csrf->getToken()),
            new TwigFunction('img_srcset', [$this, 'imgSrcset']),
            new TwigFunction('whatsapp_url', [$this, 'whatsappUrl']),
        ];
    }

    public function getFilters(): array
    {
        return [
            new TwigFilter('usd', [$this, 'formatUsd']),
            new TwigFilter('cdf', [$this, 'formatCdf']),
            new TwigFilter('status_label', [$this, 'statusLabel']),
            new TwigFilter('status_badge', [$this, 'statusBadge']),
            new TwigFilter('payment_label', [$this, 'paymentLabel']),
            new TwigFilter('payment_status_label', [$this, 'paymentStatusLabel']),
            new TwigFilter('role_label', [$this, 'roleLabel']),
        ];
    }

    public function csrfField(): string
    {
        $token = htmlspecialchars($this->csrf->getToken(), ENT_QUOTES, 'UTF-8');
        return '<input type="hidden" name="_csrf" value="' . $token . '">';
    }

    public function formatUsd(string|int|float|null $amount): string
    {
        if ($amount === null || $amount === '') {
            return '$0.00';
        }
        return Money::fromDecimal($amount)->formatUsd();
    }

    public function formatCdf(string|int|float|null $amount, int $rate = 2850): string
    {
        if ($amount === null || $amount === '') {
            return '0 FC';
        }
        return Money::fromDecimal($amount)->formatCdf($rate);
    }

    public function statusLabel(string $status): string
    {
        return OrderStatus::tryFrom($status)?->label() ?? $status;
    }

    public function statusBadge(string $status): string
    {
        return OrderStatus::tryFrom($status)?->badgeClass() ?? 'bg-neutral-100 text-neutral-700';
    }

    public function paymentLabel(string $method): string
    {
        return PaymentMethod::tryFrom($method)?->label() ?? $method;
    }

    public function paymentStatusLabel(string $status): string
    {
        return PaymentStatus::tryFrom($status)?->label() ?? $status;
    }

    public function roleLabel(string $role): string
    {
        return UserRole::tryFrom($role)?->label() ?? $role;
    }

    public function imgSrcset(string $url): string
    {
        if (!str_ends_with($url, '.webp')) {
            return '';
        }
        $base = substr($url, 0, -5);
        $parts = [];
        foreach ([400, 800, 1200] as $w) {
            $candidate = $base . '-' . $w . '.webp';
            $parts[] = $candidate . ' ' . $w . 'w';
        }
        return implode(', ', $parts);
    }

    public function whatsappUrl(string $phone, string $message): string
    {
        $clean = preg_replace('/\D+/', '', $phone) ?? '';
        return 'https://wa.me/' . $clean . '?text=' . rawurlencode($message);
    }
}
