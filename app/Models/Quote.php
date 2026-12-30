<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Quote extends Model
{
    protected $guarded = ['id'];

    protected $casts = [
        'data' => 'array',
        'cost' => 'float',
        'markup' => 'float',
        'discount' => 'float',
        'tax' => 'float',
        'selling' => 'float',
        'last_viewed_at' => 'datetime',
        'sent_at' => 'datetime',
        'accepted_at' => 'datetime',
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
