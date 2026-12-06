<?php

declare(strict_types=1);

namespace Emberlyn\Services;

use Emberlyn\Models\BillingEvent;
use Emberlyn\Models\Invoice;

/**
 * Phase 14 — Invoice generation + PDF download.
 */
final class InvoiceService
{
    /**
     * Create an invoice for a subscription cycle and write its PDF.
     */
    public static function generateForSubscription(int $subscriptionId, string $planCode, float $amount, string $cycle, string $periodStart, string $periodEnd, ?int $createdBy): array
    {
        $prefix = (string) config('monetization.billing.invoice_prefix', 'AYL');
        $taxRate = (float) config('monetization.billing.tax_rate', 0);
        $taxAmount = round($amount * $taxRate, 2);
        $total = round($amount + $taxAmount, 2);

        $invoice = Invoice::create([
            'subscription_id' => $subscriptionId,
            'invoice_number' => Invoice::nextNumber($prefix),
            'plan_code' => $planCode,
            'amount' => $total,
            'currency' => (string) config('monetization.currency', 'USD'),
            'tax_amount' => $taxAmount,
            'tax_rate' => $taxRate,
            'status' => 'issued',
            'period_start' => $periodStart,
            'period_end' => $periodEnd,
            'created_by' => $createdBy,
        ]);

        self::writePdf((int) $invoice['id']);
        BillingEvent::record('invoice.issued', $subscriptionId, null, ['invoice_id' => (int) $invoice['id'], 'amount' => $total]);

        return Invoice::findById((int) $invoice['id']) ?? $invoice;
    }

    public static function generateManual(int $subscriptionId, int $adminId): array
    {
        $subscription = \Emberlyn\Models\Subscription::findById($subscriptionId);
        if ($subscription === null) {
            abort(404, 'Subscription not found.', 'NOT_FOUND');
        }
        $cycle = $subscription['billing_cycle'] === 'yearly' ? 'yearly' : 'monthly';
        $amount = $cycle === 'yearly' ? (float) $subscription['yearly_price'] : (float) $subscription['monthly_price'];
        return self::generateForSubscription(
            $subscriptionId,
            (string) $subscription['plan_code'],
            $amount,
            $cycle,
            (string) $subscription['started_at'],
            (string) $subscription['expires_at'],
            $adminId
        );
    }

    public static function show(int $id): ?array
    {
        return Invoice::findById($id);
    }

    /**
     * @return array{items: array<int, array<string, mixed>>, total: int}
     */
    public static function list(?string $status = null, int $limit = 50, int $offset = 0): array
    {
        return Invoice::list($status, $limit, $offset);
    }

    /**
     * Write a minimal PDF invoice (pure PHP, no deps).
     */
    public static function writePdf(int $invoiceId): void
    {
        $invoice = Invoice::findById($invoiceId);
        if ($invoice === null) {
            return;
        }
        $dir = (string) config('monetization.billing.invoice_path', BASE_PATH . '/storage/finance/invoices');
        if (!is_dir($dir) && !mkdir($dir, 0775, true) && !is_dir($dir)) {
            return;
        }
        $path = rtrim($dir, '/') . '/' . $invoice['invoice_number'] . '.pdf';
        file_put_contents($path, self::pdfContent($invoice));
        Invoice::setPdfPath($invoiceId, $path);
    }

    /**
     * Public helper for smoke tests (no DB): builds PDF bytes from sample data.
     */
    public static function pdfContentForTest(): string
    {
        $invoice = [
            'invoice_number' => 'AYL-000001',
            'couple_id' => 1,
            'plan_code' => 'premium',
            'period_start' => '2026-01-01',
            'period_end' => '2026-01-31',
            'amount' => 4.99,
            'currency' => 'USD',
            'tax_amount' => 0,
            'tax_rate' => 0,
            'status' => 'issued',
        ];
        return self::pdfContent($invoice);
    }

    private static function pdfContent(array $invoice): string
    {
        $lines = [
            'BT /F1 18 Tf 50 780 Td (AYLAM INVOICE) Tj ET',
            'BT /F2 9 Tf 50 760 Td (' . self::esc((string) $invoice['invoice_number']) . ') Tj ET',
            'BT /F1 11 Tf 50 730 Td (Invoice for couple #' . (int) $invoice['couple_id'] . ') Tj ET',
            'BT /F1 11 Tf 50 710 Td (Plan: ' . self::esc((string) $invoice['plan_code']) . ') Tj ET',
            'BT /F1 11 Tf 50 690 Td (Period: ' . self::esc((string) $invoice['period_start']) . ' to ' . self::esc((string) $invoice['period_end']) . ') Tj ET',
            'BT /F1 11 Tf 50 670 Td (Amount: ' . number_format((float) $invoice['amount'], 2) . ' ' . self::esc((string) $invoice['currency']) . ') Tj ET',
            'BT /F1 11 Tf 50 650 Td (Tax: ' . number_format((float) $invoice['tax_amount'], 2) . ' at ' . number_format((float) $invoice['tax_rate'] * 100, 2) . '%) Tj ET',
            'BT /F1 12 Tf 50 620 Td (Status: ' . strtoupper(self::esc((string) $invoice['status'])) . ') Tj ET',
            'BT /F1 9 Tf 50 40 Td (Generated by Emberlyn - The moments between us.) Tj ET',
        ];
        $content = implode("\n", $lines);
        $objects = [
            "1 0 obj\n<< /Type /Catalog /Pages 2 0 R >>\nendobj\n",
            "2 0 obj\n<< /Type /Pages /Kids [3 0 R] /Count 1 >>\nendobj\n",
            "3 0 obj\n<< /Type /Page /Parent 2 0 R /MediaBox [0 0 612 792] /Contents 4 0 R /Resources << /Font << /F1 5 0 R /F2 6 0 R >> >> >>\nendobj\n",
            "4 0 obj\n<< /Length " . strlen($content) . " >>\nstream\n" . $content . "\nendstream\nendobj\n",
            "5 0 obj\n<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica-Bold >>\nendobj\n",
            "6 0 obj\n<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica >>\nendobj\n",
        ];
        $pdf = "%PDF-1.4\n";
        $offsets = [];
        foreach ($objects as $i => $obj) {
            $offsets[] = strlen($pdf);
            $pdf .= $obj;
        }
        $xref = strlen($pdf);
        $pdf .= "xref\n0 " . (count($objects) + 1) . "\n";
        $pdf .= "0000000000 65535 f \n";
        foreach ($offsets as $offset) {
            $pdf .= sprintf("%010d 00000 n \n", $offset);
        }
        $pdf .= "trailer\n<< /Size " . (count($objects) + 1) . " /Root 1 0 R >>\nstartxref\n" . $xref . "\n%%EOF";
        return $pdf;
    }

    private static function esc(string $s): string
    {
        $s = str_replace('\\', '\\\\', $s);
        $s = str_replace('(', '\\(', $s);
        $s = str_replace(')', '\\)', $s);
        return (string) preg_replace('/[^\x20-\x7E]/', '', $s);
    }
}
