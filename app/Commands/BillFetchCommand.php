<?php

namespace App\Commands;

use App\Issuers\IssuerRegistry;
use App\Issuers\ParsedInvoice;
use App\Models\Bill;
use App\Models\BillPayment;
use App\Services\BillPaymentService;
use App\Services\BillService;
use App\Services\GmailService;
use Illuminate\Support\Carbon;
use LaravelZero\Framework\Commands\Command;

class BillFetchCommand extends Command
{
    protected $signature = 'bill:fetch
        {bill? : Bill name or ID}';

    protected $description = 'Fetch billing emails from Gmail for a specific bill';

    public function handle(
        GmailService $gmailService,
        BillService $billService,
        IssuerRegistry $issuerRegistry,
        BillPaymentService $billPaymentService,
    ): int {
        if (! $gmailService->isConfigured()) {
            $this->error('Gmail IMAP credentials not configured.');
            $this->newLine();
            $this->line('<comment>To set up Gmail integration:</comment>');
            $this->line('  1. Enable 2-Step Verification on your Google account');
            $this->line('  2. Generate an App Password at https://myaccount.google.com/apppasswords');
            $this->line('  3. Set <info>GMAIL_USERNAME</info> and <info>GMAIL_APP_PASSWORD</info> in your <comment>.env</comment> file');

            return self::FAILURE;
        }

        $bill = $this->resolveBill();

        if (! $bill) {
            return self::FAILURE;
        }

        if (! $bill->hasGmailQuery()) {
            $this->error("Bill '{$bill->name}' has no Gmail search query configured.");
            $this->line('Set one with: <info>bill-tracker bill:create --gmail-query="from:sender@example.com"</info>');

            return self::FAILURE;
        }

        // Resolve the issuer (if configured)
        $issuer = $bill->hasIssuer() ? $issuerRegistry->get($bill->issuer) : null;

        $fromDate = $this->resolveFromDate();

        $this->line('<info>Bill:</info>  ' . $bill->name);
        $this->line('<info>Query:</info> ' . $bill->gmail_query . ' after:' . $fromDate->format('Y/m/d'));
        if ($issuer) {
            $this->line('<info>Issuer:</info> ' . $issuer->name());
        }
        $this->line('<info>From:</info>  ' . $fromDate->toDateString() . ' (most recent due date − 2 days)');
        $this->newLine();

        try {
            $messages = $gmailService->searchMessages($bill, $fromDate, config('gmail.max_results', 25));
        } catch (\Exception $e) {
            $this->error('Gmail IMAP error: ' . $e->getMessage());

            return self::FAILURE;
        }

        if ($messages->count() === 0) {
            $this->line('No messages found.');

            return self::SUCCESS;
        }

        $rows = [];
        foreach ($messages as $message) {
            $rows[] = [
                $message->getSubject()?->toString() ?? 'N/A',
                $message->getDate()?->toString() ?? 'N/A',
                $message->getFrom()?->toString() ?? 'N/A',
                $message->hasAttachments() ? '✓' : '',
            ];
        }

        $this->table(['Subject', 'Date', 'From', 'Attachments'], $rows);
        $this->line($messages->count() . ' message(s) found.');
        $this->newLine();

        // Download attachments and process with issuer
        $invoicesDir = $this->resolveInvoicesDir($bill);
        $savedCount = 0;

        foreach ($messages as $message) {
            $emailDate = $message->getDate()?->toDate();
            if (! $emailDate) {
                continue;
            }

            $payment = $this->resolvePayment($bill, $billService, Carbon::parse($emailDate));

            // Parse email body with issuer
            $emailParsed = null;
            if ($issuer) {
                $htmlBody = $message->getHTMLBody() ?? $message->getTextBody() ?? '';
                if ($htmlBody) {
                    $emailParsed = $issuer->parseEmail($htmlBody);
                }
            }

            // Download PDF attachments
            $invoicePath = null;
            if ($message->hasAttachments()) {
                $saved = $gmailService->saveAttachments($message, $invoicesDir);

                if (! empty($saved)) {
                    if (count($saved) > 1) {
                        $choices = array_map(fn ($path) => basename($path), $saved);
                        $chosen = $this->choice('Multiple PDFs found. Which is the invoice?', $choices);
                        $invoicePath = $saved[array_search($chosen, $choices)];
                    } else {
                        $invoicePath = $saved[0];
                    }

                    $relativePath = str_replace(storage_path('app') . DIRECTORY_SEPARATOR, '', $invoicePath);
                    $payment->update(['invoice' => $relativePath]);

                    $savedCount += count($saved);
                    $this->line('<info>Saved:</info> ' . basename($invoicePath) . ' → ' . $bill->name . ' (' . $payment->due_date->format('Y-m') . ')');
                }
            }

            // Parse PDF with issuer
            $pdfParsed = null;
            if ($issuer && $invoicePath) {
                $pdfParsed = $issuer->parsePdf($invoicePath);
            }

            // Merge and apply issuer data
            if ($issuer && ($emailParsed || $pdfParsed)) {
                $merged = $emailParsed ?? new ParsedInvoice();
                if ($pdfParsed) {
                    $merged = $merged->merge($pdfParsed);
                }

                if ($merged->hasData()) {
                    $billPaymentService->updateFromParsedInvoice($payment, $merged);

                    $this->line('<comment>Issuer data extracted:</comment>');
                    $metaArray = $merged->toMetadataArray();
                    foreach ($metaArray as $key => $value) {
                        $this->line("  {$key}: {$value}");
                    }
                }
            }
        }

        if ($savedCount > 0) {
            $this->newLine();
            $this->info("{$savedCount} attachment(s) saved to {$invoicesDir}");
        }

        return self::SUCCESS;
    }

    private function resolveBill(): ?Bill
    {
        $billArg = $this->argument('bill');

        if ($billArg !== null) {
            $bill = Bill::where('name', 'like', "%{$billArg}%")
                ->orWhere('id', is_numeric($billArg) ? (int) $billArg : null)
                ->first();

            if (! $bill) {
                $this->error("Bill '{$billArg}' not found.");

                return null;
            }

            return $bill;
        }

        $bills = Bill::whereNotNull('gmail_query')
            ->where('gmail_query', '!=', '')
            ->get();

        if ($bills->isEmpty()) {
            $this->error('No bills have a Gmail search query configured.');
            $this->line('Add one with: <info>bill-tracker bill:create --gmail-query="from:sender@example.com"</info>');

            return null;
        }

        $choices = $bills->pluck('name')->values()->toArray();
        $chosen = $this->choice('Which bill do you want to fetch emails for?', $choices);

        return Bill::where('name', $chosen)->first();
    }

    /**
     * Determine the earliest date to search from.
     */
    private function resolveFromDate(): Carbon
    {
        $lastDueDate = BillPayment::max('due_date');

        if ($lastDueDate) {
            return Carbon::parse($lastDueDate)->subDays(2)->startOfDay();
        }

        return now()->subDays(30)->startOfDay();
    }

    /**
     * Resolve the invoices directory for a bill.
     */
    private function resolveInvoicesDir(Bill $bill): string
    {
        $safeName = preg_replace('/[^a-zA-Z0-9_-]/', '_', strtolower($bill->name));

        return storage_path('app/invoices/' . $safeName);
    }

    /**
     * Find or create the BillPayment record for the billing cycle
     * that an email date falls into.
     */
    private function resolvePayment(Bill $bill, BillService $billService, Carbon $emailDate): BillPayment
    {
        $year = $emailDate->year;
        $month = $emailDate->month;

        if ($emailDate->day > $bill->due_day) {
            $next = $emailDate->copy()->addMonth();
            $year = $next->year;
            $month = $next->month;
        }

        return $billService->getOrCreatePayment($bill, $year, $month);
    }
}