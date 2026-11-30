<?php

declare(strict_types=1);

namespace App\Support;

use App\Domain\OrderStatus;
use App\Domain\PaymentMethod;

final class DeliverySlipPdf
{
    /**
     * Generates a binary PDF delivery/picking slip for an order.
     *
     * @param array<string, mixed> $order
     * @param list<array<string, mixed>> $items
     */
    public function render(array $order, array $items): string
    {
        $pdf = new \FPDF('P', 'mm', 'A4');
        $pdf->AddPage();
        $pdf->SetMargins(16, 16, 16);

        // Header
        $pdf->SetFont('Helvetica', 'B', 18);
        $pdf->Cell(110, 9, self::latin1("NAD'STORE KINSHASA"), 0, 0);
        $pdf->SetFont('Helvetica', 'B', 12);
        $pdf->Cell(68, 9, self::latin1('BON DE PREPARATION & LIVRAISON'), 0, 1, 'R');

        $pdf->SetFont('Helvetica', '', 9);
        $pdf->SetTextColor(90, 90, 90);
        $pdf->Cell(110, 5, self::latin1('Boutique de mode en ligne - Kinshasa, RDC'), 0, 0);
        $pdf->Cell(68, 5, self::latin1('Commande #' . $order['order_number']), 0, 1, 'R');
        $pdf->Cell(110, 5, self::latin1('Contact : +243 810 000 000 | contact@nadstore.cd'), 0, 0);
        $pdf->Cell(68, 5, self::latin1('Date : ' . substr((string) $order['created_at'], 0, 16)), 0, 1, 'R');

        $pdf->Ln(4);
        $pdf->SetDrawColor(210, 200, 190);
        $pdf->Line(16, $pdf->GetY(), 194, $pdf->GetY());
        $pdf->Ln(6);

        // Customer & Order metadata
        $pdf->SetTextColor(17, 17, 17);
        $pdf->SetFont('Helvetica', 'B', 10);
        $pdf->Cell(92, 6, self::latin1('DESTINATAIRE'), 0, 0);
        $pdf->Cell(86, 6, self::latin1('PAIEMENT & STATUT'), 0, 1);

        $pdf->SetFont('Helvetica', '', 9.5);
        $statusLabel = OrderStatus::tryFrom((string) $order['status'])?->label() ?? (string) $order['status'];
        $methodLabel = PaymentMethod::tryFrom((string) $order['payment_method'])?->label() ?? (string) $order['payment_method'];

        $pdf->Cell(92, 5.5, self::latin1('Client : ' . $order['customer_name']), 0, 0);
        $pdf->Cell(86, 5.5, self::latin1('Statut : ' . $statusLabel), 0, 1);

        $pdf->Cell(92, 5.5, self::latin1('Telephone : ' . $order['customer_phone']), 0, 0);
        $pdf->Cell(86, 5.5, self::latin1('Mode : ' . $methodLabel), 0, 1);

        $pdf->Cell(92, 5.5, self::latin1('Commune : ' . ($order['commune'] ?? '')), 0, 0);
        $toCollect = ($order['payment_method'] === 'cod' && $order['status'] !== 'delivered')
            ? Money::fromDecimal((string) $order['total'])->formatUsd() . ' (a encaisser)'
            : 'Paye / Valide';
        $pdf->Cell(86, 5.5, self::latin1('Encaissement : ' . $toCollect), 0, 1);

        $pdf->MultiCell(178, 5.5, self::latin1('Adresse : ' . $order['address_line']));

        if (!empty($order['notes'])) {
            $pdf->SetFont('Helvetica', 'I', 9);
            $pdf->MultiCell(178, 5.5, self::latin1('Note client : ' . $order['notes']));
        }

        $pdf->Ln(5);

        // Items Table Header
        $pdf->SetFillColor(242, 236, 228);
        $pdf->SetFont('Helvetica', 'B', 9);
        $pdf->Cell(28, 8, 'SKU', 1, 0, 'L', true);
        $pdf->Cell(74, 8, 'Article', 1, 0, 'L', true);
        $pdf->Cell(32, 8, 'Variante', 1, 0, 'L', true);
        $pdf->Cell(14, 8, 'Qte', 1, 0, 'C', true);
        $pdf->Cell(30, 8, 'Sous-total', 1, 1, 'R', true);

        $pdf->SetFont('Helvetica', '', 9);
        foreach ($items as $item) {
            $unit = Money::fromDecimal((string) $item['unit_price']);
            $lineTotal = $unit->multiply((int) $item['quantity']);
            $pdf->Cell(28, 7.5, self::latin1((string) $item['sku']), 1, 0);
            $pdf->Cell(74, 7.5, self::latin1(mb_strimwidth((string) $item['product_name'], 0, 38, '...')), 1, 0);
            $pdf->Cell(32, 7.5, self::latin1($item['size'] . ' / ' . $item['color']), 1, 0);
            $pdf->Cell(14, 7.5, (string) $item['quantity'], 1, 0, 'C');
            $pdf->Cell(30, 7.5, self::latin1($lineTotal->formatUsd()), 1, 1, 'R');
        }

        $pdf->Ln(4);

        // Totals
        $subtotal = Money::fromDecimal((string) $order['subtotal']);
        $delivery = Money::fromDecimal((string) $order['delivery_fee']);
        $discount = Money::fromDecimal((string) $order['discount']);
        $total = Money::fromDecimal((string) $order['total']);
        $rate = (int) round((float) ($order['usd_cdf_rate'] ?? 2850));

        $pdf->SetFont('Helvetica', '', 9.5);
        $pdf->Cell(130, 6, '', 0, 0);
        $pdf->Cell(24, 6, 'Sous-total :', 0, 0, 'R');
        $pdf->Cell(24, 6, self::latin1($subtotal->formatUsd()), 0, 1, 'R');

        $pdf->Cell(130, 6, '', 0, 0);
        $pdf->Cell(24, 6, 'Livraison :', 0, 0, 'R');
        $pdf->Cell(24, 6, self::latin1($delivery->formatUsd()), 0, 1, 'R');

        if ($discount->cents() > 0) {
            $pdf->Cell(130, 6, '', 0, 0);
            $pdf->Cell(24, 6, 'Remise :', 0, 0, 'R');
            $pdf->Cell(24, 6, self::latin1('-' . $discount->formatUsd()), 0, 1, 'R');
        }

        $pdf->SetFont('Helvetica', 'B', 11);
        $pdf->Cell(130, 8, '', 0, 0);
        $pdf->Cell(24, 8, 'TOTAL :', 0, 0, 'R');
        $pdf->Cell(24, 8, self::latin1($total->formatUsd()), 0, 1, 'R');

        $pdf->SetFont('Helvetica', '', 8.5);
        $pdf->SetTextColor(100, 100, 100);
        $pdf->Cell(178, 5, self::latin1('Equivalent indicatif : ' . $total->formatCdf($rate) . ' (taux 1 USD = ' . $rate . ' FC)'), 0, 1, 'R');

        $pdf->Ln(12);
        $pdf->SetTextColor(17, 17, 17);
        $pdf->SetFont('Helvetica', '', 9);
        $pdf->Cell(89, 14, self::latin1('Signature Preparateur : _______________________'), 0, 0);
        $pdf->Cell(89, 14, self::latin1('Signature Client (Reception) : ___________________'), 0, 1);

        $pdf->Ln(4);
        $pdf->SetFont('Helvetica', 'I', 8);
        $pdf->SetTextColor(120, 120, 120);
        $pdf->Cell(178, 5, self::latin1("Retours acceptes sous 7 jours avec etiquette intacte. Merci de votre confiance — NAD'STORE."), 0, 1, 'C');

        return $pdf->Output('S');
    }

    private static function latin1(string $text): string
    {
        $converted = @iconv('UTF-8', 'ISO-8859-1//TRANSLIT', $text);
        return $converted !== false ? $converted : $text;
    }
}
