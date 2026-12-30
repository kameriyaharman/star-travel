<?php

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Route;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
        then: function () {
            // First run on shared hosting without SSH. Off unless a long SETUP_KEY is in .env. No session: its table does not exist yet.
            Route::get('setup/{key}', function (string $key) {
                $want = (string) config('crm.setup_key');
                abort_unless(strlen($want) >= 20 && hash_equals($want, $key), 404);
                Artisan::call('migrate', ['--force' => true]);
                $out = Artisan::output();
                Artisan::call('db:seed', ['--force' => true]);

                return response($out.Artisan::output()."\nDone. Now empty SETUP_KEY in .env and sign in.", 200, ['Content-Type' => 'text/plain']);
            });
        },
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->alias(['can.any' => \App\Http\Middleware\Can::class, 'upkeep' => \App\Http\Middleware\Upkeep::class]);
        $middleware->validateCsrfTokens(except: ['api/hooks/*']);
        // Railway and most shared hosts terminate HTTPS in front of PHP.
        $middleware->trustProxies(at: '*');
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
    })->create();
