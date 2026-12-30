<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class VendorBill extends Model
{
    protected $guarded = ['id'];

    protected $casts = [
        'amount' => 'float',
        'matches' => 'array',
        'service_from' => 'date:Y-m-d',
        'service_to' => 'date:Y-m-d',
    ];

    public function supplier()
    {
        return $this->belongsTo(Supplier::class);
    }

    public function payable()
    {
        return $this->belongsTo(Payable::class);
    }

    public function trip()
    {
        return $this->belongsTo(Trip::class);
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }
}
