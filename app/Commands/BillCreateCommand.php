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

class BillCreateCommand extends Command
{
    protected $signature = 'bill:create
        {--name= : Name of the bill}
        {--amount= : Fixed amount (leave blank for variable)}
        {--due-day= : Day of month the bill is due (1-28)}
        {--gmail-query= : Gmail search query for fetching invoices (e.g. from:billing@netflix.com)}
        {--issuer= : Issuer slug (e.g. cemig, enel) for structured data extraction}';

    protected $description = 'Create a new recurring bill';

    public function handle(GmailService $gmailService, BillService $billService, IssuerRegistry $issuerRegistry): int
    {
        $name = $this->option('name') ?: $this->ask('Bill name');

        if (! $name) {
            $this->error('Bill name is required.');

            return self::FAILURE;
        }

        $amountInput = $this->option('amount');
        if ($amountInput === null) {
            $amountInput = $this->ask('Fixed amount (leave blank for variable)');
        }
        $amount = ($amountInput !== null && $amountInput !== '') ? (float) $amountInput : null;

        $dueDay = $this->option('due-day') ?: $this->ask('Due day of month (1-28)');

        if (! is_numeric($dueDay) || (int) $dueDay < 1 || (int) $dueDay > 28) {
            $this->error('Due day must be a number between 1 and 28.');

            return self::FAILURE;
        }

        $gmailQuery = $this->option('gmail-query');
        if ($gmailQuery === null) {
            $gmailQuery = $this->ask('Gmail search query (leave blank to skip)', '') ?: null;
        }

        // Resolve issuer
        $issuerSlug = $this->option('issuer');
        if ($issuerSlug === null && ! empty($issuerRegistry->slugs())) {
            $choices = array_merge(['(none)'], $issuerRegistry->slugs());
            $chosen = $this->choice('Issuer (for data extraction)', $choices, 0);
            $issuerSlug = $chosen === '(none)' ? null : $chosen;
        }

        if ($issuerSlug !== null && ! $issuerRegistry->get($issuerSlug)) {
            $this->error("Unknown issuer '{$issuerSlug}'. Available: " . implode(', ', $issuerRegistry->slugs()));

            return self::FAILURE;
        }

        $bill = Bill::create([
            'name'        => $name,
            'amount'      => $amount,
            'due_day'     => (int) $dueDay,
            'gmail_query' => $gmailQuery,
            'issuer'      => $issuerSlug,
        ]);

        $amountDisplay = $amount !== null ? number_format($amount, 2) : 'variable';
        $this->info("Bill '{$name}' created (amount: {$amountDisplay}, due day: {$dueDay}).");
        if ($gmailQuery) {
            $this->line("Gmail query: {$gmailQuery}");
        }
        if ($issuerSlug) {
            $this->line("Issuer: {$issuerSlug}");
        }

        // If a Gmail query is configured, fetch historical emails
        if ($gmailQuery && $gmailService->isConfigured()) {
            $this->newLine();
            $this->importHistoricalEmails($bill, $gmailService, $billService, $issuerRegistry, app(BillPaymentService::class));
        }

        return self::SUCCESS;
    }

    /**
     * Fetch all emails matching the bill's query (no date filter),
     * create BillPayments, download invoices, and let the user
     * mark which payments are still unpaid.
     */
    private function importHistoricalEmails(
        Bill $bill,
        GmailService $gmailService,
        BillService $billService,
        IssuerRegistry $issuerRegistry,
        BillPaymentService $billPaymentService,
    ): void {
        $this->line('<comment>Fetching historical emails...</comment>');

        try {
            $messages = $gmailService->searchMessages($bill);
        } catch (\Exception $e) {
            $this->error('Gmail IMAP error: '.$e->getMessage());

            return;
        }

        if ($messages->count() === 0) {
            $this->line('No historical emails found.');

            return;
        }

        $this->info($messages->count().' email(s) found.');

        // Resolve issuer (if configured)
        $issuer = $bill->hasIssuer() ? $issuerRegistry->get($bill->issuer) : null;

        // Create bill payments, download attachments, and run issuer parsing
        $invoicesDir = $this->resolveInvoicesDir($bill);
        $payments = [];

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

                    $relativePath = str_replace(storage_path('app').DIRECTORY_SEPARATOR, '', $invoicePath);
                    $payment->update(['invoice' => $relativePath]);

                    $this->line('<info>Saved:</info> '.basename($invoicePath).' → '.$payment->due_date->format('Y-m'));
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
                    $this->line('<comment>  ↳ Issuer data:</comment> '
                        . ($merged->amount !== null ? 'R$ '.number_format($merged->amount, 2) : '')
                        . ($merged->metadata['consumption_kwh'] ?? null ? ' | '.$merged->metadata['consumption_kwh'].' kWh' : '')
                    );
                }
            }

            // Collect unique payments (avoid duplicates if multiple emails map to same cycle)
            $payments[$payment->id] = $payment->fresh();
        }

        if (empty($payments)) {
            return;
        }

        $this->newLine();
        $this->info(count($payments).' billing cycle(s) found:');

        // Show payment summary
        $rows = [];
        foreach ($payments as $payment) {
            $amount = $payment->amount > 0 ? number_format($payment->amount, 2) : '-';
            $kwh = $payment->metadata['consumption_kwh'] ?? '-';
            $rows[] = [$payment->due_date->format('Y-m-d'), $amount, $kwh, $payment->invoice ? '✓' : ''];
        }
        $this->table(['Due Date', 'Amount', 'kWh', 'Invoice'], $rows);

        // Ask about unpaid bills
        $hasUnpaid = $this->confirm('Are there any unpaid bills from these?', false);

        if (! $hasUnpaid) {
            // Mark all as paid
            foreach ($payments as $payment) {
                $payment->update(['paid_at' => now()]);
            }
            $this->info('All '.count($payments).' payment(s) marked as paid.');

            return;
        }

        // Let the user mark unpaid ones
        $this->line('Select the <comment>unpaid</comment> bills (enter numbers separated by commas):');

        $choices = [];
        $paymentList = array_values($payments);
        foreach ($paymentList as $i => $payment) {
            $choices[] = $payment->due_date->format('Y-m-d')
                .($payment->invoice ? ' (has invoice)' : '');
        }

        // Use choice with multi-select: list all billing cycles, user picks the unpaid ones
        $unpaidChoices = [];
        foreach ($paymentList as $i => $payment) {
            $label = $payment->due_date->format('Y-m-d');
            $isUnpaid = $this->confirm("  Is {$label} unpaid?", false);
            if ($isUnpaid) {
                $unpaidChoices[] = $payment->id;
            }
        }

        // Mark paid/unpaid
        $paidCount = 0;
        $unpaidCount = 0;

        foreach ($payments as $payment) {
            if (in_array($payment->id, $unpaidChoices)) {
                // Leave as unpaid (paid_at stays null)
                $unpaidCount++;
            } else {
                $payment->update(['paid_at' => now()]);
                $paidCount++;
            }
        }

        $this->newLine();
        $this->info("{$paidCount} payment(s) marked as paid, {$unpaidCount} left as unpaid.");
    }

    private function resolveInvoicesDir(Bill $bill): string
    {
        $safeName = preg_replace('/[^a-zA-Z0-9_-]/', '_', strtolower($bill->name));

        return storage_path('app/invoices/'.$safeName);
    }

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