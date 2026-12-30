<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * One amount owed to a supplier. "paid" counts verified payments only, while
 * "in_verification" reserves money already sent so it cannot be settled twice.
 */
class Payable extends Model
{
    protected $guarded = ['id'];

    protected $casts = [
        'amount' => 'float',
        'paid' => 'float',
        'in_verification' => 'float',
        'service_date' => 'date:Y-m-d',
        'due_date' => 'date:Y-m-d',
        'opening' => 'boolean',
        'disputed' => 'boolean',
    ];

    protected $appends = ['balance', 'state'];

    protected static function booted(): void
    {
        static::addGlobalScope('totals', function (Builder $q) {
            $sum = fn ($status) => PaymentAllocation::selectRaw('coalesce(sum(payment_allocations.amount),0)')
                ->join('payments', 'payments.id', '=', 'payment_allocations.payment_id')
                ->whereColumn('payment_allocations.payable_id', 'payables.id')
                ->where('payments.status', $status);
            $q->select('payables.*')->selectSub($sum('verified'), 'paid')->selectSub($sum('pending'), 'in_verification');
        });
    }

    public function supplier()
    {
        return $this->belongsTo(Supplier::class);
    }

    public function booking()
    {
        return $this->belongsTo(Booking::class);
    }

    public function trip()
    {
        return $this->belongsTo(Trip::class);
    }

    public function allocations()
    {
        return $this->hasMany(PaymentAllocation::class);
    }

    public function getBalanceAttribute(): float
    {
        return round($this->amount - ($this->paid ?? 0), 2);
    }

    /** What may still be settled: excludes payments waiting for verification. */
    public function payableNow(): float
    {
        return round($this->amount - ($this->paid ?? 0) - ($this->in_verification ?? 0), 2);
    }

    public function getStateAttribute(): string
    {
        return match (true) {
            $this->disputed => 'disputed',
            $this->balance <= 0 => 'paid',
            ($this->in_verification ?? 0) > 0 => 'verification',
            ($this->paid ?? 0) > 0 => 'partial',
            $this->due_date && $this->due_date->isFuture() => 'upcoming',
            default => 'unpaid',
        };
    }
}
