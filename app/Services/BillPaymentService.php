<?php

namespace App\Services;

use App\Issuers\ParsedInvoice;
use App\Models\BillPayment;

class BillPaymentService
{
    /**
     * Update a payment's fields.
     */
    public function updatePayment(BillPayment $payment, array $data): BillPayment
    {
        $payment->update($data);

        return $payment->fresh();
    }

    /**
     * Apply issuer-extracted data to a payment.
     */
    public function updateFromParsedInvoice(BillPayment $payment, ParsedInvoice $parsed): BillPayment
    {
        $data = [];

        if ($parsed->amount !== null) {
            $data['amount'] = $parsed->amount;
        }

        // Store all extracted data as metadata
        $existing = $payment->metadata ?? [];
        $data['metadata'] = array_merge($existing, $parsed->toMetadataArray());

        return $this->updatePayment($payment, $data);
    }

    /**
     * Mark a payment as paid.
     */
    public function markAsPaid(BillPayment $payment, float $amount, ?string $notes = null): BillPayment
    {
        return $this->updatePayment($payment, [
            'amount' => $amount,
            'paid_at' => now(),
            'notes' => $notes,
        ]);
    }
}