<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('users', function (Blueprint $t) {
            $t->id();
            $t->string('name');
            $t->string('email')->unique();
            $t->string('password');
            $t->string('phone', 20)->nullable();
            $t->string('role', 30)->default('sales_exec');
            $t->string('team', 5)->default('both'); // b2b | b2c | both
            $t->boolean('active')->default(true);
            $t->boolean('available')->default(true);
            $t->boolean('takes_leads')->default(false);
            $t->unsignedInteger('max_workload')->default(0); // 0 = no limit
            $t->unsignedBigInteger('assign_seq')->default(0); // round-robin position
            $t->rememberToken();
            $t->timestamps();
        });

        Schema::create('sessions', function (Blueprint $t) {
            $t->string('id')->primary();
            $t->foreignId('user_id')->nullable()->index();
            $t->string('ip_address', 45)->nullable();
            $t->text('user_agent')->nullable();
            $t->longText('payload');
            $t->integer('last_activity')->index();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sessions');
        Schema::dropIfExists('users');
    }
};
