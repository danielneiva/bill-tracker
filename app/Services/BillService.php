<?php

namespace App\Services;

use App\Models\Bill;
use App\Models\BillPayment;
use Illuminate\Support\Collection;

class BillService
{
    public function getBillsWithStatus(int $year, int $month): Collection
    {
        $bills = Bill::all();

        foreach ($bills as $bill) {
            $this->getOrCreatePayment($bill, $year, $month);
        }

        return Bill::with(['payments' => function ($query) use ($year, $month) {
            $query->whereYear('due_date', $year)->whereMonth('due_date', $month);
        }])->get();
    }

    public function getOrCreatePayment(Bill $bill, int $year, int $month): BillPayment
    {
        $dueDate = $bill->dueDateFor($year, $month);

        return BillPayment::firstOrCreate(
            ['bill_id' => $bill->id, 'due_date' => $dueDate],
            ['amount' => $bill->amount ?? 0]
        );
    }

    public function markAsPaid(BillPayment $payment, float $amount, ?string $notes = null): BillPayment
    {
        $payment->update([
            'amount' => $amount,
            'paid_at' => now(),
            'notes' => $notes,
        ]);

        return $payment->fresh();
    }
}
