<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Brand extends Model
{
    protected $guarded = ['id'];

    protected $casts = [
        'active' => 'boolean',
        'google_spend' => 'float',
        'meta_spend' => 'float',
    ];

    public function users()
    {
        return $this->belongsToMany(User::class);
    }
}
