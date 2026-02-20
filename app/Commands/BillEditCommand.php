<?php

namespace App\Commands;

use App\Models\Bill;
use App\Models\BillPayment;
use App\Services\BillPaymentService;
use App\Services\BillService;
use LaravelZero\Framework\Commands\Command;

class BillEditCommand extends Command
{
    protected $signature = 'bill:edit
        {bill? : Bill name or ID}
        {--month= : Month to edit (YYYY-MM, defaults to current month)}';

    protected $description = 'Edit a bill payment (amount, due date, notes)';

    public function handle(BillService $billService, BillPaymentService $billPaymentService): int
    {
        $monthOption = $this->option('month') ?: now()->format('Y-m');

        if (!preg_match('/^\d{4}-\d{2}$/', $monthOption)) {
            $this->error('Month must be in YYYY-MM format (e.g. 2026-02).');

            return self::FAILURE;
        }

        [$year, $month] = explode('-', $monthOption);
        $year = (int)$year;
        $month = (int)$month;

        $bill = $this->resolveBill();

        if (!$bill) {
            return self::FAILURE;
        }

        $payment = $billService->getOrCreatePayment($bill, $year, $month);

        $this->info("Editing payment for '{$bill->name}' ({$monthOption})");
        $this->line("  Current amount: " . ($payment->amount > 0 ? number_format($payment->amount, 2) : 'not set'));
        $this->line("  Current due date: " . $payment->due_date->format('Y-m-d'));
        $this->line("  Status: " . ($payment->isPaid() ? 'Paid' : 'Unpaid'));
        if ($payment->notes) {
            $this->line("  Notes: {$payment->notes}");
        }
        if ($payment->metadata) {
            $this->line("  Metadata: " . json_encode($payment->metadata, JSON_PRETTY_PRINT));
        }
        $this->newLine();

        // Ask what to edit
        $fields = ['amount', 'notes', 'done'];
        $updates = [];

        while (true) {
            $field = $this->choice('What would you like to edit?', $fields, count($fields) - 1);

            if ($field === 'done') {
                break;
            }

            match ($field) {
                    'amount' => $updates['amount'] = (float)$this->ask(
                    'New amount',
                    $payment->amount > 0 ? number_format($payment->amount, 2, '.', '') : null
                ),
                    'notes' => $updates['notes'] = $this->ask('New notes', $payment->notes),
                };
        }

        if (empty($updates)) {
            $this->line('No changes made.');

            return self::SUCCESS;
        }

        $billPaymentService->updatePayment($payment, $updates);

        $this->newLine();
        $this->info("Payment for '{$bill->name}' ({$monthOption}) updated.");
        foreach ($updates as $key => $value) {
            $this->line("  {$key}: {$value}");
        }

        return self::SUCCESS;
    }

    private function resolveBill(): ?Bill
    {
        $billArg = $this->argument('bill');

        if ($billArg !== null) {
            $bill = Bill::where('name', 'like', "%{$billArg}%")
                ->orWhere('id', is_numeric($billArg) ? (int)$billArg : null)
                ->first();

            if (!$bill) {
                $this->error("Bill '{$billArg}' not found.");

                return null;
            }

            return $bill;
        }

        $bills = Bill::all();

        if ($bills->isEmpty()) {
            $this->error('No bills found. Create one with: bill:create');

            return null;
        }

        $choices = $bills->pluck('name')->values()->toArray();
        $chosen = $this->choice('Which bill do you want to edit?', $choices);

        return Bill::where('name', $chosen)->first();
    }
}