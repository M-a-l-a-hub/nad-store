<?php

declare(strict_types=1);

namespace App\Support;

/**
 * Exact integer-cents monetary value object (never uses float arithmetic).
 */
final readonly class Money
{
    private function __construct(
        private int $cents,
        private string $currency = 'USD',
    ) {
    }

    public static function fromCents(int $cents, string $currency = 'USD'): self
    {
        return new self($cents, strtoupper($currency));
    }

    public static function zero(string $currency = 'USD'): self
    {
        return new self(0, strtoupper($currency));
    }

    public static function fromDecimal(string|int|float $amount, string $currency = 'USD'): self
    {
        $str = trim((string) $amount);
        if ($str === '' || !preg_match('/^-?\d+(\.\d+)?$/', $str)) {
            throw new \InvalidArgumentException("Montant invalide : {$str}");
        }

        $negative = str_starts_with($str, '-');
        if ($negative) {
            $str = substr($str, 1);
        }

        $parts = explode('.', $str, 2);
        $whole = (int) $parts[0];
        $frac = str_pad(substr($parts[1] ?? '0', 0, 2), 2, '0');
        $cents = ($whole * 100) + (int) $frac;

        if (isset($parts[1]) && strlen($parts[1]) > 2 && (int) $parts[1][2] >= 5) {
            $cents++;
        }

        return new self($negative ? -$cents : $cents, strtoupper($currency));
    }

    public function cents(): int
    {
        return $this->cents;
    }

    public function currency(): string
    {
        return $this->currency;
    }

    public function add(self $other): self
    {
        $this->assertSameCurrency($other);
        return new self($this->cents + $other->cents, $this->currency);
    }

    public function subtract(self $other): self
    {
        $this->assertSameCurrency($other);
        return new self($this->cents - $other->cents, $this->currency);
    }

    public function multiply(int $qty): self
    {
        return new self($this->cents * $qty, $this->currency);
    }

    public function percentage(string|int|float $percent): self
    {
        $bps = self::fromDecimal($percent)->cents(); // e.g., 15.50% -> 1550 basis-points*100
        // Round half up: (cents * bps + 5000) / 10000
        $raw = $this->cents * $bps;
        $rounded = intdiv($raw + ($raw >= 0 ? 5000 : -5000), 10000);
        return new self($rounded, $this->currency);
    }

    public function minZero(): self
    {
        return new self(max(0, $this->cents), $this->currency);
    }

    public function equals(self $other): bool
    {
        return $this->currency === $other->currency && $this->cents === $other->cents;
    }

    public function greaterThan(self $other): bool
    {
        $this->assertSameCurrency($other);
        return $this->cents > $other->cents;
    }

    public function toDecimal(): string
    {
        $abs = abs($this->cents);
        $whole = intdiv($abs, 100);
        $rem = $abs % 100;
        $sign = $this->cents < 0 ? '-' : '';
        return sprintf('%s%d.%02d', $sign, $whole, $rem);
    }

    public function formatUsd(): string
    {
        $abs = abs($this->cents);
        $whole = number_format(intdiv($abs, 100), 0, ',', ' ');
        $rem = $abs % 100;
        $sign = $this->cents < 0 ? '-' : '';
        return sprintf('%s$%s.%02d', $sign, $whole, $rem);
    }

    public function toCdfAmount(int $rate): int
    {
        if ($rate <= 0) {
            return 0;
        }
        $raw = $this->cents * $rate;
        return intdiv($raw + 50, 100);
    }

    public function formatCdf(int $rate): string
    {
        $cdf = $this->toCdfAmount($rate);
        // Round to nearest 100 CDF for clean Congolese retail display
        $rounded = (int) (round($cdf / 100) * 100);
        return number_format($rounded, 0, ',', ' ') . ' FC';
    }

    private function assertSameCurrency(self $other): void
    {
        if ($this->currency !== $other->currency) {
            throw new \InvalidArgumentException("Devise incompatible : {$this->currency} vs {$other->currency}");
        }
    }
}
