<?php

namespace App\Models;

use App\Casts\MoneyCast;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

class Bill extends Model
{
    protected $fillable = [
        'name',
        'amount',
        'due_day',
        'gmail_query',
        'issuer',
    ];

    protected $casts = [
        'amount' => MoneyCast::class ,
        'due_day' => 'integer',
    ];

    public function payments(): HasMany
    {
        return $this->hasMany(BillPayment::class);
    }

    public function isFixed(): bool
    {
        return $this->amount !== null;
    }

    public function hasGmailQuery(): bool
    {
        return !empty($this->gmail_query);
    }

    public function hasIssuer(): bool
    {
        return !empty($this->issuer);
    }

    public function dueDateFor(int $year, int $month): Carbon
    {
        return Carbon::create($year, $month, $this->due_day, 0, 0, 0);
    }
}