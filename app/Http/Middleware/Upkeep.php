<?php

namespace App\Http\Middleware;

use App\Services\LeadService;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;

/**
 * Shared hosting may have no cron. Ordinary traffic then drives lead distribution,
 * trip stages and reminders, at most once a minute and after the response is sent.
 */
class Upkeep
{
    public function handle(Request $request, Closure $next)
    {
        if ($request->user() && ! $request->user()->active) {
            auth()->logout();
            abort(401, 'This login has been deactivated.');
        }

        return $next($request);
    }

    public function terminate(): void
    {
        if (! app()->runningUnitTests() && Cache::add('crm-tick', 1, 60)) {
            rescue(fn () => app(LeadService::class)->tick());
        }
    }
}
