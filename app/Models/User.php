<?php

namespace App\Models;

use App\Support\Settings;
use Illuminate\Foundation\Auth\User as Authenticatable;

class User extends Authenticatable
{
    public const ROLES = [
        'super_admin' => 'Director / Super Admin',
        'finance_manager' => 'Director / Finance Manager',
        'business_manager' => 'Business Manager',
        'ops_manager' => 'Operations Manager',
        'sales_exec' => 'Sales Executive',
        'data_operator' => 'Data Operator',
    ];

    protected $guarded = ['id'];

    protected $hidden = ['password', 'remember_token', 'assign_seq'];

    protected $casts = [
        'password' => 'hashed',
        'active' => 'boolean',
        'available' => 'boolean',
        'takes_leads' => 'boolean',
    ];

    public function brands()
    {
        return $this->belongsToMany(Brand::class);
    }

    public function permissions(): array
    {
        if ($this->role === 'super_admin') {
            return Settings::MODULES;
        }

        return array_values(Settings::get('permissions')[$this->role] ?? []);
    }

    public function allowed(string $module): bool
    {
        return in_array($module, $this->permissions(), true);
    }

    /** Sales executives work only on the trips assigned to them. */
    public function ownTripsOnly(): bool
    {
        return ! $this->allowed('all_trips');
    }
}
