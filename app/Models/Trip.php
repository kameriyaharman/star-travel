<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

class Trip extends Model
{
    public const OPEN = ['new', 'in_progress', 'quote_sent'];

    public const CONFIRMED = ['converted', 'on_trip', 'past'];

    protected $guarded = ['id'];

    protected $casts = [
        'start_date' => 'date:Y-m-d',
        'tags' => 'array',
        'package_amount' => 'float',
        'tax_amount' => 'float',
        'estimated_cost' => 'float',
        'commission' => 'float',
        'commission_paid' => 'float',
        'received_at' => 'datetime',
        'assigned_at' => 'datetime',
        'contacted_at' => 'datetime',
        'converted_at' => 'datetime',
    ];

    public function customer()
    {
        return $this->belongsTo(Customer::class);
    }

    public function brand()
    {
        return $this->belongsTo(Brand::class);
    }

    public function agent()
    {
        return $this->belongsTo(Agent::class);
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function quotes()
    {
        return $this->hasMany(Quote::class);
    }

    public function latestQuote()
    {
        return $this->hasOne(Quote::class)->latestOfMany('version');
    }

    public function enquiries()
    {
        return $this->hasMany(Enquiry::class);
    }

    public function assignments()
    {
        return $this->hasMany(Assignment::class);
    }

    public function tasks()
    {
        return $this->hasMany(Task::class);
    }

    public function activities()
    {
        return $this->hasMany(Activity::class);
    }

    public function bookings()
    {
        return $this->hasMany(Booking::class);
    }

    public function payments()
    {
        return $this->hasMany(Payment::class);
    }

    public function instalments()
    {
        return $this->hasMany(Instalment::class);
    }

    public function expenses()
    {
        return $this->hasMany(Expense::class);
    }

    public function amendments()
    {
        return $this->hasMany(Amendment::class);
    }

    public function scopeVisibleTo(Builder $q, User $user): void
    {
        if ($user->ownTripsOnly()) {
            $q->where('trips.user_id', $user->id);
        }
    }

    public function log(string $type, string $text, ?int $userId = null): Activity
    {
        return $this->activities()->create(['type' => $type, 'text' => $text, 'user_id' => $userId ?? auth()->id()]);
    }
}
