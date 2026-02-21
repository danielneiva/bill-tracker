<?php

namespace App\Models;

use App\Casts\MoneyCast;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class BillPayment extends Model
{
    protected $fillable = [
        'bill_id',
        'amount',
        'due_date',
        'paid_at',
        'notes',
        'invoice',
        'metadata',
    ];

    protected $casts = [
        'amount' => MoneyCast::class ,
        'due_date' => 'date',
        'paid_at' => 'datetime',
        'metadata' => 'array',
    ];

    public function bill(): BelongsTo
    {
        return $this->belongsTo(Bill::class);
    }

    public function isPaid(): bool
    {
        return $this->paid_at !== null;
    }
}