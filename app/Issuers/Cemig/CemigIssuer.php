<?php

namespace App\Issuers\Cemig;

use App\Issuers\IssuerContract;
use App\Issuers\ParsedInvoice;
use Illuminate\Support\Carbon;
use Symfony\Component\Process\Process;

class CemigIssuer implements IssuerContract
{
    public function slug(): string
    {
        return 'cemig';
    }

    public function name(): string
    {
        return 'CEMIG';
    }

    public function pdfPassword(): ?string
    {
        return env('CEMIG_PDF_PASSWORD');
    }

    public function parseEmail(string $html): ParsedInvoice
    {
        return new ParsedInvoice(
            dueDate: $this->extractDueDate($html),
            amount: $this->extractAmount($html),
            pixCopyPaste: $this->extractPixCopyPaste($html),
            metadata: array_filter([
                'consumption_kwh' => $this->extractConsumption($html),
            ]),
        );
    }

    public function parsePdf(string $pdfPath): ParsedInvoice
    {
        $text = $this->extractPdfText($pdfPath);

        if (! $text) {
            return new ParsedInvoice();
        }

        return new ParsedInvoice(
            dueDate: $this->extractDueDateFromPdf($text),
            amount: $this->extractAmountFromPdf($text),
            metadata: array_filter([
                'consumption_kwh' => $this->extractConsumptionFromPdf($text),
                'barcode' => $this->extractBarcodeFromPdf($text),
                'billing_reference' => $this->extractBillingReference($text),
            ]),
        );
    }

    // ─── PDF text extraction via pdftotext ────────────────────────────

    /**
     * Extract text from PDF using pdftotext command.
     * Handles password-protected PDFs via the -upw flag.
     */
    private function extractPdfText(string $pdfPath): ?string
    {
        if (! file_exists($pdfPath)) {
            return null;
        }

        $command = ['pdftotext'];

        $password = $this->pdfPassword();
        if ($password) {
            $command[] = '-upw';
            $command[] = $password;
        }

        $command[] = $pdfPath;
        $command[] = '-'; // output to stdout

        $process = new Process($command);
        $process->setTimeout(15);
        $process->run();

        if (! $process->isSuccessful()) {
            return null;
        }

        return $process->getOutput();
    }

    // ─── PDF-specific extraction methods ──────────────────────────────

    /**
     * CEMIG PDF format: the due date appears as DD/MM/YYYY on its own line,
     * right after the billing month (e.g. "JAN/2026\n\n11/02/2026").
     */
    private function extractDueDateFromPdf(string $text): ?Carbon
    {
        // Match DD/MM/YYYY — the first occurrence is the due date
        if (preg_match('/\b(\d{2}\/\d{2}\/\d{4})\b/', $text, $matches)) {
            try {
                return Carbon::createFromFormat('d/m/Y', $matches[1])->startOfDay();
            } catch (\Exception) {
                return null;
            }
        }

        return null;
    }

    /**
     * CEMIG PDF: "TOTAL\n\n148,49" — the amount follows TOTAL.
     * Also confirmed near PIX section as "R$148,49".
     */
    private function extractAmountFromPdf(string $text): ?float
    {
        // Primary: TOTAL followed by amount
        if (preg_match('/TOTAL\s+(\d{1,6},\d{2})\b/', $text, $matches)) {
            return $this->parseDecimal($matches[1]);
        }

        // Fallback: R$ amount near PIX section
        if (preg_match('/R\$\s*(\d{1,6},\d{2})/', $text, $matches)) {
            return $this->parseDecimal($matches[1]);
        }

        return null;
    }

    /**
     * CEMIG PDF: "kWh\n\n117" — consumption in kWh.
     * The first kWh value after "Energia Elétrica" is the current month's consumption.
     */
    private function extractConsumptionFromPdf(string $text): ?int
    {
        // Pattern: "kWh" followed by digits (the consumption)
        if (preg_match('/Energia\s+El[eé]trica\s+kWh\s+(\d{1,5})/i', $text, $matches)) {
            return (int) $matches[1];
        }

        // Fallback: first kWh value in the document
        if (preg_match('/kWh\s+(\d{1,5})\b/', $text, $matches)) {
            return (int) $matches[1];
        }

        return null;
    }

    /**
     * CEMIG PDF barcode: "83680000001-7 48490138003-6 32124150911-6 08141857329-1"
     * pdftotext may insert line breaks between groups.
     */
    private function extractBarcodeFromPdf(string $text): ?string
    {
        // Normalize whitespace (pdftotext adds line breaks mid-barcode)
        $normalized = preg_replace('/\s+/', ' ', $text);

        // Pattern: 4 groups of digits separated by hyphens and spaces
        if (preg_match('/(\d{11}-\d\s+\d{11}-\d\s+\d{11}-\d\s+\d{11}-\d)/', $normalized, $matches)) {
            return trim($matches[1]);
        }

        return null;
    }

    /**
     * CEMIG PDF billing reference: "Janeiro/2026" or "Dezembro/2025"
     */
    private function extractBillingReference(string $text): ?string
    {
        $months = 'Janeiro|Fevereiro|Mar[çc]o|Abril|Maio|Junho|Julho|Agosto|Setembro|Outubro|Novembro|Dezembro';
        if (preg_match('/(' . $months . ')\/(\d{4})/i', $text, $matches)) {
            return $matches[0];
        }

        return null;
    }

    // ─── Email-specific extraction methods ────────────────────────────

    /**
     * Extract due date from CEMIG email HTML.
     * Looks for patterns like "Vencimento: 11/02/2026"
     */
    private function extractDueDate(string $html): ?Carbon
    {
        if (preg_match('/vencimento[^0-9]{0,30}(\d{2}\/\d{2}\/\d{4})/i', $html, $matches)) {
            try {
                return Carbon::createFromFormat('d/m/Y', $matches[1])->startOfDay();
            } catch (\Exception) {
                return null;
            }
        }

        return null;
    }

    /**
     * Extract total amount from CEMIG email HTML.
     */
    private function extractAmount(string $html): ?float
    {
        if (preg_match('/(?:valor|total)[^0-9R$]{0,30}R?\$?\s*(\d{1,6}[.,]\d{2})/i', $html, $matches)) {
            return $this->parseDecimal($matches[1]);
        }

        if (preg_match('/R\$\s*(\d{1,6}[.,]\d{2})/', $html, $matches)) {
            return $this->parseDecimal($matches[1]);
        }

        return null;
    }

    /**
     * Extract PIX copia e cola from CEMIG email HTML.
     */
    private function extractPixCopyPaste(string $html): ?string
    {
        if (preg_match('/(?:pix|copia\s*e?\s*cola)[^a-zA-Z0-9]{0,50}((?:\d{26,}|[0-9A-Za-z]{50,}))/i', $html, $matches)) {
            return trim($matches[1]);
        }

        return null;
    }

    /**
     * Extract energy consumption in kWh from CEMIG email HTML.
     */
    private function extractConsumption(string $html): ?int
    {
        if (preg_match('/(\d{1,5})\s*kWh/i', $html, $matches)) {
            return (int) $matches[1];
        }

        return null;
    }

    // ─── Helpers ──────────────────────────────────────────────────────

    /**
     * Parse Brazilian decimal format (1.234,56 → 1234.56).
     */
    private function parseDecimal(string $value): float
    {
        $value = str_replace('.', '', $value);   // remove thousands separator
        $value = str_replace(',', '.', $value);  // convert decimal comma

        return (float) $value;
    }
}