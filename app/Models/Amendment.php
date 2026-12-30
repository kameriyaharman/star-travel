<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Amendment extends Model
{
    protected $guarded = ['id'];

    protected $casts = [
        'old_amount' => 'float',
        'new_amount' => 'float',
        'refund_due' => 'float',
    ];

    public function trip()
    {
        return $this->belongsTo(Trip::class);
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }
}
