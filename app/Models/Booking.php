<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Booking extends Model
{
    protected $guarded = ['id'];

    protected $casts = [
        'details' => 'array',
        'start_date' => 'date:Y-m-d',
        'end_date' => 'date:Y-m-d',
        'quoted_cost' => 'float',
        'actual_cost' => 'float',
        'extra_cost' => 'float',
        'customer_charge' => 'float',
        'confirmed_at' => 'datetime',
    ];

    public function trip()
    {
        return $this->belongsTo(Trip::class);
    }

    public function supplier()
    {
        return $this->belongsTo(Supplier::class);
    }

    public function hotel()
    {
        return $this->belongsTo(Hotel::class);
    }

    public function payable()
    {
        return $this->hasOne(Payable::class);
    }
}
