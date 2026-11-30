<?php

declare(strict_types=1);

use App\Domain\OrderStatus;
use App\Support\Money;

require dirname(__DIR__) . '/vendor/autoload.php';

$checks = 0;
$assert = static function (bool $condition, string $message) use (&$checks): void {
    $checks++;
    if (!$condition) {
        fwrite(STDERR, "ÉCHEC : {$message}\n");
        exit(1);
    }
};

$assert(Money::fromDecimal('12.34')->add(Money::fromDecimal('0.66'))->toDecimal() === '13.00', 'addition monétaire exacte');
$assert(Money::fromDecimal('19.99')->multiply(3)->toDecimal() === '59.97', 'multiplication monétaire exacte');
$assert(Money::fromDecimal('100.00')->percentage('15')->toDecimal() === '15.00', 'calcul de remise');
$assert(Money::fromDecimal('12.50')->formatCdf(2800) === '35 000 FC', 'conversion CDF arrondie');
$assert(OrderStatus::PendingPayment->canTransitionTo(OrderStatus::Confirmed), 'transition paiement vers confirmation');
$assert(!OrderStatus::Delivered->canTransitionTo(OrderStatus::Preparing), 'transition de statut invalide rejetée');

fwrite(STDOUT, "OK — {$checks} vérifications réussies.\n");
