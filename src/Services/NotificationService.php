<?php

declare(strict_types=1);

namespace App\Services;

use App\Gateways\MailerInterface;
use App\Gateways\SmsWhatsAppInterface;
use App\Support\Money;

final class NotificationService
{
    public function __construct(
        private readonly MailerInterface $mailer,
        private readonly SmsWhatsAppInterface $smsWhatsApp,
    ) {
    }

    /**
     * Sends immediate confirmation via email + SMS/WhatsApp (PRD C-12).
     *
     * @param array<string, mixed> $order
     */
    public function sendOrderConfirmation(array $order): void
    {
        $orderId = (int) $order['id'];
        $number = (string) $order['order_number'];
        $total = Money::fromDecimal((string) $order['total'])->formatUsd();
        $name = (string) $order['customer_name'];
        $phone = (string) $order['customer_phone'];
        $commune = (string) ($order['commune'] ?? 'Kinshasa');

        $smsBody = sprintf(
            "NAD'STORE : Bonjour %s, votre commande %s (%s) est enregistrée. Livraison prévue à %s sous 24-48h.",
            $name,
            $number,
            $total,
            $commune
        );
        $this->smsWhatsApp->sendSms($phone, $smsBody, $orderId);
        $this->smsWhatsApp->sendWhatsApp($phone, $smsBody, $orderId);

        if (!empty($order['customer_email'])) {
            $subject = "NAD'STORE — Confirmation de votre commande {$number}";
            $emailBody = "Bonjour {$name},\n\n"
                . "Nous avons bien reçu votre commande {$number} d'un montant total de {$total}.\n"
                . "Commune de livraison : {$commune}\n"
                . "Vous pouvez suivre l'avancement à tout moment sur notre page Suivi de commande.\n\n"
                . "L'équipe NAD'STORE Kinshasa";
            $this->mailer->send((string) $order['customer_email'], $subject, $emailBody, $orderId);
        }
    }

    /**
     * @param array<string, mixed> $order
     */
    public function sendStatusUpdate(array $order, string $newStatusLabel): void
    {
        $orderId = (int) $order['id'];
        $number = (string) $order['order_number'];
        $phone = (string) $order['customer_phone'];
        $msg = "NAD'STORE : Votre commande {$number} est désormais « {$newStatusLabel} ».";

        $this->smsWhatsApp->sendWhatsApp($phone, $msg, $orderId);
        if (!empty($order['customer_email'])) {
            $this->mailer->send(
                (string) $order['customer_email'],
                "NAD'STORE — Mise à jour commande {$number}",
                $msg,
                $orderId
            );
        }
    }
}
