<?php

namespace App\Issuers\Cemig;

use App\Issuers\IssuerContract;
use App\Issuers\ParsedInvoice;
use Illuminate\Support\Carbon;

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
        // PDF parsing will be implemented when smalot/pdfparser is added
        return new ParsedInvoice();
    }

    /**
     * Extract due date from CEMIG email HTML.
     * Looks for patterns like "Vencimento: 11/02/2026" or "Data de vencimento"
     */
    private function extractDueDate(string $html): ?Carbon
    {
        // Pattern: DD/MM/YYYY near "vencimento"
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
     * Looks for patterns like "R$ 245,67" or "Valor: 245,67"
     */
    private function extractAmount(string $html): ?float
    {
        // Pattern: R$ followed by amount near "valor" or "total"
        if (preg_match('/(?:valor|total)[^0-9R$]{0,30}R?\$?\s*(\d{1,6}[.,]\d{2})/i', $html, $matches)) {
            $value = str_replace('.', '', $matches[1]); // remove thousands separator
            $value = str_replace(',', '.', $value);      // convert decimal comma

            return (float) $value;
        }

        // Fallback: any R$ amount
        if (preg_match('/R\$\s*(\d{1,6}[.,]\d{2})/', $html, $matches)) {
            $value = str_replace('.', '', $matches[1]);
            $value = str_replace(',', '.', $value);

            return (float) $value;
        }

        return null;
    }

    /**
     * Extract PIX copia e cola from CEMIG email HTML.
     */
    private function extractPixCopyPaste(string $html): ?string
    {
        // PIX Copia e Cola is a long string starting with specific patterns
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
}