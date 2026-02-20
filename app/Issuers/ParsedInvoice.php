<?php

namespace App\Issuers;

use Illuminate\Support\Carbon;

class ParsedInvoice
{
    public function __construct(
        public readonly ?Carbon $dueDate = null,
        public readonly ?float $amount = null,
        public readonly ?string $pixCode = null,
        public readonly ?string $pixCopyPaste = null,
        public readonly array $metadata = [],
    ) {}

    /**
     * Merge two ParsedInvoice instances. Non-null values from $other
     * take precedence, allowing email + PDF results to be combined.
     */
    public function merge(ParsedInvoice $other): self
    {
        return new self(
            dueDate: $other->dueDate ?? $this->dueDate,
            amount: $other->amount ?? $this->amount,
            pixCode: $other->pixCode ?? $this->pixCode,
            pixCopyPaste: $other->pixCopyPaste ?? $this->pixCopyPaste,
            metadata: array_merge($this->metadata, $other->metadata),
        );
    }

    /**
     * Whether any meaningful data was extracted.
     */
    public function hasData(): bool
    {
        return $this->dueDate !== null
            || $this->amount !== null
            || $this->pixCode !== null
            || $this->pixCopyPaste !== null
            || ! empty($this->metadata);
    }

    /**
     * Convert to an array suitable for storing in the metadata JSON column.
     */
    public function toMetadataArray(): array
    {
        $data = [];

        if ($this->dueDate) {
            $data['actual_due_date'] = $this->dueDate->toDateString();
        }
        if ($this->amount !== null) {
            $data['actual_amount'] = $this->amount;
        }
        if ($this->pixCode) {
            $data['pix_code'] = $this->pixCode;
        }
        if ($this->pixCopyPaste) {
            $data['pix_copy_paste'] = $this->pixCopyPaste;
        }

        return array_merge($data, $this->metadata);
    }
}