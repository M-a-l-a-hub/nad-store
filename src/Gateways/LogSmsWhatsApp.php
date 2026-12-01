<?php

declare(strict_types=1);

namespace App\Gateways;

use PDO;
use Psr\Log\LoggerInterface;

final class LogSmsWhatsApp implements SmsWhatsAppInterface
{
    public function __construct(
        private readonly PDO $pdo,
        private readonly LoggerInterface $logger,
    ) {
    }

    public function sendSms(string $phone, string $message, ?int $orderId = null): void
    {
        $this->record('sms', $phone, $message, $orderId);
    }

    public function sendWhatsApp(string $phone, string $message, ?int $orderId = null): void
    {
        $this->record('whatsapp', $phone, $message, $orderId);
    }

    private function record(string $channel, string $phone, string $message, ?int $orderId): void
    {
        $stmt = $this->pdo->prepare(
            'INSERT INTO notifications_log (order_id, channel, recipient, body, status) VALUES (:order_id, :channel, :recipient, :body, :status)'
        );
        $stmt->execute([
            'order_id' => $orderId,
            'channel' => $channel,
            'recipient' => $phone,
            'body' => $message,
            'status' => 'logged',
        ]);

        $this->logger->info(strtoupper($channel) . ' simulé — notification journalisée', [
            'order_id' => $orderId,
            'phone' => $phone,
        ]);
    }
}
