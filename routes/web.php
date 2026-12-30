<?php

use App\Http\Controllers\AuthController;
use App\Http\Controllers\BookingController;
use App\Http\Controllers\ChatController;
use App\Http\Controllers\FileController;
use App\Http\Controllers\FinanceController;
use App\Http\Controllers\HookController;
use App\Http\Controllers\MasterController;
use App\Http\Controllers\QuoteController;
use App\Http\Controllers\ReportController;
use App\Http\Controllers\SettingsController;
use App\Http\Controllers\TripController;
use Illuminate\Support\Facades\Route;

Route::get('media/{path}', [FileController::class, 'media'])->where('path', '.*');

Route::prefix('api')->group(function () {
    // Public
    Route::post('login', [AuthController::class, 'login'])->middleware('throttle:10,1');
    Route::middleware('throttle:60,1')->group(function () {
        Route::get('guest/{token}', [QuoteController::class, 'guest']);
        Route::post('guest/{token}/accept', [QuoteController::class, 'guestAccept']);
        Route::get('guest/{token}/pdf', [QuoteController::class, 'guestPdf']);
    });
    Route::prefix('hooks')->middleware('throttle:120,1')->group(function () {
        Route::post('lead/{key}', [HookController::class, 'lead']);
        Route::post('booking/{key}', [HookController::class, 'booking']);
        Route::get('meta', [HookController::class, 'metaVerify']);
        Route::post('meta', [HookController::class, 'meta'])->withoutMiddleware('throttle:120,1');
    });

    Route::middleware(['auth', 'upkeep'])->group(function () {
        Route::get('me', [AuthController::class, 'me']);
        Route::post('logout', [AuthController::class, 'logout']);
        Route::put('profile', [AuthController::class, 'profile']);
        Route::get('alerts', [AuthController::class, 'alerts']);
        Route::post('alerts/read', [AuthController::class, 'readAlerts']);
        Route::get('find', [AuthController::class, 'find']);
        Route::get('files/{path}', [FileController::class, 'show'])->where('path', '.*');
        Route::post('photos', [FileController::class, 'photo'])->middleware('can.any:masters,quotes,organization');

        Route::get('dashboard', [ReportController::class, 'dashboard'])->middleware('can.any:leads,dashboard_all');

        Route::get('tasks', [TripController::class, 'tasks']);
        Route::post('tasks', [TripController::class, 'saveTask']);
        Route::post('tasks/{task}/done', [TripController::class, 'finishTask']);

        // A trip page is shared by sales, operations and finance.
        Route::middleware('can.any:leads,operations,finance')->group(function () {
            Route::get('trips', [TripController::class, 'index']);
            Route::get('trips/{trip}', [TripController::class, 'show']);
            Route::post('trips/{trip}/comment', [TripController::class, 'comment']);
        });

        Route::middleware('can.any:leads')->group(function () {
            Route::post('trips', [TripController::class, 'store']);
            Route::get('check-phone', [TripController::class, 'checkPhone']);
            Route::put('trips/{trip}', [TripController::class, 'update']);
            Route::post('trips/{trip}/stage', [TripController::class, 'stage']);
            Route::post('trips/{trip}/payments', [FinanceController::class, 'receive'])->middleware('can.any:leads,finance');
        });

        Route::middleware('can.any:assign')->group(function () {
            Route::post('assign', [TripController::class, 'assign']);
            Route::get('distribution', [TripController::class, 'distribution']);
            Route::post('distribution/run', [TripController::class, 'runDistribution']);
            Route::put('distribution/users/{user}', [TripController::class, 'availability']);
            Route::get('duplicates', [TripController::class, 'duplicates']);
            Route::post('duplicates/{enquiry}', [TripController::class, 'resolveDuplicate']);
            Route::post('import/leads', [TripController::class, 'import']);
        });

        Route::middleware('can.any:quotes')->group(function () {
            Route::get('quotes', [QuoteController::class, 'index']);
            Route::post('trips/{trip}/quotes', [QuoteController::class, 'store']);
            Route::get('library', [QuoteController::class, 'library']);
            Route::post('prices', [QuoteController::class, 'prices']);
            Route::get('quotes/{quote}', [QuoteController::class, 'show']);
            Route::put('quotes/{quote}', [QuoteController::class, 'update']);
            Route::post('quotes/{quote}/draft', [QuoteController::class, 'draft']);
            Route::post('quotes/{quote}/send', [QuoteController::class, 'send']);
            Route::post('quotes/{quote}/convert', [QuoteController::class, 'convert']);
            Route::post('quotes/{quote}/package', [QuoteController::class, 'savePackage']);
        });
        Route::get('quotes/{quote}/preview', [QuoteController::class, 'preview']);
        Route::get('quotes/{quote}/pdf', [QuoteController::class, 'pdf']);
        Route::get('trips/{trip}/invoice', [FinanceController::class, 'invoice']);
        Route::get('payments/{payment}/receipt', [FinanceController::class, 'receipt']);

        Route::middleware('can.any:communication')->prefix('chats')->group(function () {
            Route::get('/', [ChatController::class, 'index']);
            Route::post('start', [ChatController::class, 'start']);
            Route::post('manual', [ChatController::class, 'manual']);
            Route::get('{id}', [ChatController::class, 'show'])->whereNumber('id');
            Route::post('{id}/messages', [ChatController::class, 'send'])->whereNumber('id');
            Route::post('{id}/assign', [ChatController::class, 'assign'])->whereNumber('id');
        });

        Route::middleware('can.any:operations')->group(function () {
            Route::get('operations', [BookingController::class, 'dashboard']);
            Route::get('bookings', [BookingController::class, 'index']);
            Route::get('calendar', [BookingController::class, 'calendar']);
            Route::post('trips/{trip}/bookings', [BookingController::class, 'store']);
            Route::put('bookings/{booking}', [BookingController::class, 'update']);
            Route::post('bookings/{booking}/file', [BookingController::class, 'attach']);
            Route::get('bookings/{booking}/voucher', [BookingController::class, 'voucher']);
        });
        Route::middleware('can.any:operations,finance')->group(function () {
            Route::post('trips/{trip}/amend', [BookingController::class, 'amend']);
            Route::get('amendments', [BookingController::class, 'amendments']);
        });

        Route::middleware('can.any:finance')->prefix('finance')->group(function () {
            Route::get('summary', [FinanceController::class, 'summary']);
            Route::get('receivables', [FinanceController::class, 'receivables']);
            Route::post('trips/{trip}/payments', [FinanceController::class, 'receive']);
            Route::put('trips/{trip}/instalments', [FinanceController::class, 'instalments']);
            Route::post('trips/{trip}/commission', [FinanceController::class, 'payCommission']);
            Route::post('payments/{payment}/verify', [FinanceController::class, 'verify']);
            Route::post('payments/{payment}/proof', [FinanceController::class, 'addProof']);
            Route::get('suppliers', [FinanceController::class, 'suppliers']);
            Route::get('suppliers/{supplier}', [FinanceController::class, 'ledger']);
            Route::get('suppliers/{supplier}/statement', [FinanceController::class, 'statement']);
            Route::post('suppliers/{supplier}/settle', [FinanceController::class, 'settle']);
            Route::post('payables/{payable}/dispute', [FinanceController::class, 'dispute']);
            Route::post('opening', [FinanceController::class, 'opening']);
            Route::get('bills', [FinanceController::class, 'bills']);
            Route::post('bills/check', [FinanceController::class, 'checkBill']);
            Route::post('bills', [FinanceController::class, 'saveBill']);
            Route::post('bills/{bill}/review', [FinanceController::class, 'reviewBill']);
            Route::get('transactions', [FinanceController::class, 'transactions']);
            Route::get('expenses', [FinanceController::class, 'expenses']);
            Route::post('expenses', [FinanceController::class, 'saveExpense']);
            Route::delete('expenses/{expense}', [FinanceController::class, 'deleteExpense']);
        });

        Route::get('downloads', [ReportController::class, 'downloads'])->middleware('can.any:reports');
        Route::post('downloads', [ReportController::class, 'logDownload']);
        Route::get('activity', [ReportController::class, 'activity'])->middleware('can.any:reports');
        Route::get('reports/{name}', [ReportController::class, 'show'])->middleware('can.any:reports');

        Route::middleware('can.any:organization')->prefix('settings')->group(function () {
            Route::get('/', [SettingsController::class, 'show']);
            Route::post('users', [SettingsController::class, 'saveUser']);
            Route::put('users/{user}', [SettingsController::class, 'saveUser']);
            Route::post('integrations', [SettingsController::class, 'saveIntegration']);
            Route::put('integrations/{integration}', [SettingsController::class, 'saveIntegration']);
            Route::delete('integrations/{integration}', [SettingsController::class, 'deleteIntegration']);
            Route::post('whatsapp', [SettingsController::class, 'saveWhatsapp']);
            Route::put('whatsapp/{account}', [SettingsController::class, 'saveWhatsapp']);
            Route::delete('whatsapp/{account}', [SettingsController::class, 'deleteWhatsapp']);
            Route::put('{key}', [SettingsController::class, 'update']);
        });

        Route::get('masters/{name}', [MasterController::class, 'index']);
        Route::post('masters/{name}', [MasterController::class, 'save']);
        Route::post('masters/{name}/import', [MasterController::class, 'importRates']);
        Route::put('masters/{name}/{id}', [MasterController::class, 'save'])->whereNumber('id');
        Route::delete('masters/{name}/{id}', [MasterController::class, 'destroy'])->whereNumber('id');
    });

    Route::any('{any}', fn () => abort(404))->where('any', '.*');
});

Route::view('{any?}', 'app')->where('any', '(?!setup/).*')->name('login');
