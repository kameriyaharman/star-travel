<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Destination extends Model
{
    protected $guarded = ['id'];

    public function sightseeings()
    {
        return $this->hasMany(Sightseeing::class);
    }

    public function hotels()
    {
        return $this->hasMany(Hotel::class);
    }
}
