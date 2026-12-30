<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Hotel extends Model
{
    protected $guarded = ['id'];

    public function destination()
    {
        return $this->belongsTo(Destination::class);
    }

    public function supplier()
    {
        return $this->belongsTo(Supplier::class);
    }

    public function rates()
    {
        return $this->hasMany(HotelRate::class);
    }
}
