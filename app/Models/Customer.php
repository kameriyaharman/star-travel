<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Customer extends Model
{
    protected $guarded = ['id'];

    protected $casts = [
        'dob' => 'date:Y-m-d',
    ];

    public function trips()
    {
        return $this->hasMany(Trip::class);
    }
}
