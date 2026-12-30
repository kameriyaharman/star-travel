<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Agent extends Model
{
    protected $guarded = ['id'];

    protected $casts = [
        'active' => 'boolean',
        'markup_percent' => 'float',
        'commission_percent' => 'float',
    ];

    public function trips()
    {
        return $this->hasMany(Trip::class);
    }
}
