<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;

/** Allow the request when the user holds any of the listed modules. */
class Can
{
    public function handle(Request $request, Closure $next, string ...$modules)
    {
        abort_unless(collect($modules)->contains(fn ($m) => $request->user()->allowed($m)), 403, 'You do not have access to this section.');

        return $next($request);
    }
}
