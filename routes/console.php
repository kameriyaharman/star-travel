<?php

use App\Services\LeadService;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('crm:tick', fn () => app(LeadService::class)->tick())->purpose('Share waiting leads, move trip stages and send reminders');

Schedule::command('crm:tick')->everyMinute()->withoutOverlapping(5);
