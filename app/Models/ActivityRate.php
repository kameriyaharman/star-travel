<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ActivityRate extends Model
{
    protected $guarded = ['id'];

    protected $casts = [
        'price' => 'float',
    ];

    public function destination()
    {
        return $this->belongsTo(Destination::class);
    }

    public function supplier()
    {
        return $this->belongsTo(Supplier::class);
    }
}
