<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class HotelRate extends Model
{
    protected $guarded = ['id'];

    protected $casts = [
        'from_date' => 'date:Y-m-d',
        'to_date' => 'date:Y-m-d',
        'double_rate' => 'float',
        'aweb' => 'float',
        'cweb' => 'float',
        'cwoeb' => 'float',
    ];

    public function hotel()
    {
        return $this->belongsTo(Hotel::class);
    }
}
