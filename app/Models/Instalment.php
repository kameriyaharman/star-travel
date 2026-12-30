<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Instalment extends Model
{
    protected $guarded = ['id'];

    protected $casts = [
        'amount' => 'float',
        'due_date' => 'date:Y-m-d',
    ];

    public function trip()
    {
        return $this->belongsTo(Trip::class);
    }
}
