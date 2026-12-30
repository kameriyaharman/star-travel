<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Package extends Model
{
    protected $guarded = ['id'];

    protected $casts = [
        'data' => 'array',
        'price_per_person' => 'float',
    ];

    public function destination()
    {
        return $this->belongsTo(Destination::class);
    }
}
