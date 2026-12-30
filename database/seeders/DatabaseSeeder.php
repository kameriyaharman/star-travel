<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

/** First run: creates the director login. Set DEMO_DATA=true to load the full client demo instead. */
class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        if (User::exists()) {
            $this->command?->info('Users already exist, nothing to seed.');

            return;
        }
        if (config('crm.demo_data')) {
            \Illuminate\Support\Facades\DB::transaction(fn () => $this->call(DemoSeeder::class));

            return;
        }
        $password = config('crm.admin_password') ?: Str::password(14, symbols: false);
        $email = config('crm.admin_email');
        User::create(['name' => config('crm.admin_name'), 'email' => $email, 'role' => 'super_admin', 'password' => $password]);
        $this->command?->warn("Admin login: $email".(config('crm.admin_password') ? '' : " / $password"));
    }
}
