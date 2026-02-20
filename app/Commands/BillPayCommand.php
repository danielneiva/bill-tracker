<?php

namespace App\Commands;

use App\Models\Bill;
use App\Services\BillPaymentService;
use App\Services\BillService;
use LaravelZero\Framework\Commands\Command;

class BillPayCommand extends Command
{
    protected $signature = 'bill:pay
        {bill? : Bill name or ID}
        {--amount= : Amount paid}
        {--notes= : Optional notes}';

    protected $description = 'Mark a bill as paid for the current month';

    public function handle(BillService $billService, BillPaymentService $billPaymentService): int
    {
        $year = now()->year;
        $month = now()->month;

        $bill = $this->resolveBill($billService, $year, $month);

        if (! $bill) {
            return self::FAILURE;
        }

        $payment = $billService->getOrCreatePayment($bill, $year, $month);

        if ($payment->isPaid()) {
            $paidAt = $payment->paid_at->format('Y-m-d H:i');
            $this->warn("Bill '{$bill->name}' was already paid on {$paidAt}.");
            if (! $this->confirm('Mark as paid again?', false)) {
                $this->line('Aborted.');

                return self::SUCCESS;
            }
        }

        $amount = $this->resolveAmount($bill);

        if ($amount === null) {
            return self::FAILURE;
        }

        $notes = $this->option('notes') ?: null;

        $billPaymentService->markAsPaid($payment, $amount, $notes);

        $this->info("Bill '{$bill->name}' marked as paid: $".number_format($amount, 2).'.');

        return self::SUCCESS;
    }

    private function resolveBill(BillService $billService, int $year, int $month): ?Bill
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

        $bills = $billService->getBillsWithStatus($year, $month);
        $unpaid = $bills->filter(fn (Bill $b) => ! $b->payments->first()?->isPaid());

        if ($unpaid->isEmpty()) {
            $this->info('All bills are paid for this month!');

            return null;
        }

        $choices = $unpaid->pluck('name')->values()->toArray();
        $chosen = $this->choice('Which bill do you want to pay?', $choices);

        return Bill::where('name', $chosen)->first();
    }

    private function resolveAmount(Bill $bill): ?float
    {
        $amountOption = $this->option('amount');

        if ($amountOption !== null) {
            if (! is_numeric($amountOption) || (float) $amountOption <= 0) {
                $this->error('Amount must be a positive number.');

                return null;
            }

            return (float) $amountOption;
        }

        if ($bill->isFixed()) {
            $default = number_format($bill->amount, 2);
            $input = $this->ask("Amount paid (default: {$default})", $default);
        } else {
            $input = $this->ask('Amount paid');
        }

        if (! is_numeric($input) || (float) $input <= 0) {
            $this->error('Amount must be a positive number.');

            return null;
        }

        return (float) $input;
    }
}