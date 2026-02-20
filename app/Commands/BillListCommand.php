<?php

namespace App\Commands;

use App\Models\Bill;
use App\Models\BillPayment;
use App\Services\BillService;
use Illuminate\Support\Carbon;
use LaravelZero\Framework\Commands\Command;

class BillListCommand extends Command
{
    protected $signature = 'bill:list
        {--month= : Month to list bills for (YYYY-MM, defaults to current month)}';

    protected $description = 'List all bills and their payment status for a given month';

    public function handle(BillService $billService): int
    {
        $monthOption = $this->option('month') ?: now()->format('Y-m');

        if (! preg_match('/^\d{4}-\d{2}$/', $monthOption)) {
            $this->error('Month must be in YYYY-MM format (e.g. 2026-02).');

            return self::FAILURE;
        }

        [$year, $month] = explode('-', $monthOption);
        $year = (int) $year;
        $month = (int) $month;

        $bills = $billService->getBillsWithStatus($year, $month);

        if ($bills->isEmpty()) {
            $this->info('No bills found. Create one with: bill:create');

            return self::SUCCESS;
        }

        $this->line("Bills for <info>{$monthOption}</info>");
        $this->newLine();

        $rows = $bills->map(function (Bill $bill) use ($year, $month) {
            /** @var BillPayment|null $payment */
            $payment = $bill->payments->first();
            $dueDate = $bill->dueDateFor($year, $month);

            if ($bill->isFixed()) {
                $amountDisplay = number_format($bill->amount, 2);
            } else {
                $amountDisplay = $payment && $payment->amount > 0
                    ? number_format($payment->amount, 2)
                    : 'Variable';
            }

            $status = $this->formatStatus($payment, $dueDate);
            $paidAt = $payment?->paid_at?->format('Y-m-d H:i') ?? '-';

            return [
                $bill->name,
                $amountDisplay,
                $dueDate->format('Y-m-d'),
                $status,
                $paidAt,
            ];
        });

        $this->table(
            ['Name', 'Amount', 'Due Date', 'Status', 'Paid At'],
            $rows->toArray()
        );

        return self::SUCCESS;
    }

    private function formatStatus(?BillPayment $payment, Carbon $dueDate): string
    {
        if ($payment && $payment->isPaid()) {
            return '<fg=green>Paid</>';
        }

        if (now()->startOfDay()->gt($dueDate->startOfDay())) {
            return '<fg=red>Overdue</>';
        }

        return '<fg=yellow>Unpaid</>';
    }
}
