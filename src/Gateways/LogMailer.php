<?php

declare(strict_types=1);

namespace App\Gateways;

use PDO;
use Psr\Log\LoggerInterface;

final class LogMailer implements MailerInterface
{
    public function __construct(
        private readonly PDO $pdo,
        private readonly LoggerInterface $logger,
    ) {
    }

    public function send(string $to, string $subject, string $body, ?int $orderId = null): void
    {
        $stmt = $this->pdo->prepare(
            'INSERT INTO notifications_log (order_id, channel, recipient, subject, body, status) VALUES (:order_id, :channel, :recipient, :subject, :body, :status)'
        );
        $stmt->execute([
            'order_id' => $orderId,
            'channel' => 'email',
            'recipient' => $to,
            'subject' => $subject,
            'body' => $body,
            'status' => 'logged',
        ]);

        $this->logger->info('Email simulé — notification journalisée', [
            'order_id' => $orderId,
            'to' => $to,
            'subject' => $subject,
        ]);
    }
}
