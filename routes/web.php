<?php

use App\Http\Controllers\Catalog\BlockController;
use App\Http\Controllers\Catalog\InsightController;
use App\Http\Controllers\Catalog\KnowledgeController;
use App\Http\Controllers\Catalog\OperationsController;
use App\Http\Controllers\Catalog\PropertyController;
use App\Http\Controllers\Catalog\TeamController;
use App\Http\Controllers\Catalog\UnitController;
use App\Http\Controllers\Catalog\WorkspaceController;
use App\Http\Controllers\ConciergeController;
use App\Http\Controllers\DemoController;
use App\Http\Controllers\ReservationController;
use App\Http\Controllers\SessionController;
use App\Http\Controllers\StayController;
use App\Http\Middleware\ResolveTenant;
use App\Models\Tenant;
use Illuminate\Support\Facades\Route;

Route::get('/', fn () => redirect(Tenant::where('slug', 'aruna-demo')->where('status', 'active')->exists() ? '/stay/aruna-demo' : '/dashboard'));
Route::get('/stay/{slug}', [StayController::class, 'index']);
Route::get('/stay/{slug}/search', [StayController::class, 'index']);
Route::get('/stay/{slug}/units/{unit}', [StayController::class, 'detail'])->whereUuid('unit');
Route::get('/stay/{slug}/units/{unit}/photos/{photo}', [StayController::class, 'photo'])->whereUuid(['unit', 'photo']);
Route::get('/api/v1/sites/{slug}/availability', [StayController::class, 'index'])->middleware('throttle:120,1');
Route::post('/api/v1/quotes', [StayController::class, 'quote'])->middleware('throttle:30,1');
foreach (['app/{tenant}', 'api/v1/sites/{tenant}'] as $prefix) {
    Route::middleware(['auth', ResolveTenant::class])->prefix($prefix)->group(function () {
        Route::post('units/{unit}/blocks', [BlockController::class, 'change'])->whereUuid('unit');
        Route::delete('units/{unit}/blocks/{block}', [BlockController::class, 'change'])->whereUuid(['unit', 'block']);
    });
}

Route::middleware('guest')->group(function () {
    Route::get('/login', [SessionController::class, 'create'])->name('login');
    Route::post('/login', [SessionController::class, 'store'])->middleware('throttle:30,1');
});

Route::middleware('auth')->group(function () {
    Route::get('/dashboard', [WorkspaceController::class, 'chooser'])->name('dashboard');
    Route::post('/logout', [SessionController::class, 'destroy'])->name('logout');

    Route::prefix('app/{tenant}')->middleware(ResolveTenant::class)->name('catalog.')->group(function () {
        Route::get('/', [WorkspaceController::class, 'home'])->name('home');
        Route::get('properties', [PropertyController::class, 'index'])->name('properties');
        Route::post('properties', [PropertyController::class, 'store'])->name('properties.store');
        Route::get('properties/{property}', [PropertyController::class, 'show'])->whereUuid('property')->name('properties.show');
        Route::patch('properties/{property}', [PropertyController::class, 'update'])->whereUuid('property');
        Route::post('properties/{property}/publication', [PropertyController::class, 'publication'])->whereUuid('property');
        Route::post('properties/{property}/policy', [PropertyController::class, 'policy'])->whereUuid('property');
        Route::get('properties/{property}/units/create', [UnitController::class, 'create'])->whereUuid('property');
        Route::post('properties/{property}/units', [UnitController::class, 'store'])->whereUuid('property');
        Route::get('units/{unit}', [UnitController::class, 'show'])->whereUuid('unit')->name('units.show');
        Route::patch('units/{unit}', [UnitController::class, 'update'])->whereUuid('unit');
        Route::post('units/{unit}/publication', [UnitController::class, 'publication'])->whereUuid('unit');
        Route::post('units/{unit}/rates', [UnitController::class, 'rate'])->whereUuid('unit');
        Route::delete('units/{unit}/rates/{rate}', [UnitController::class, 'removeRate'])->whereUuid(['unit', 'rate']);
        Route::post('units/{unit}/media', [UnitController::class, 'upload'])->whereUuid('unit');
        Route::get('units/{unit}/media/{media}', [UnitController::class, 'media'])->whereUuid(['unit', 'media'])->name('media.show');
        Route::delete('units/{unit}/media/{media}', [UnitController::class, 'removePhoto'])->whereUuid(['unit', 'media']);
        Route::get('team', [TeamController::class, 'index'])->name('team');
        Route::post('team', [TeamController::class, 'store']);
        Route::patch('team/{member}', [TeamController::class, 'update'])->whereUuid('member');
    });
});

Route::controller(ReservationController::class)->middleware('throttle:100,1')->group(function () {
    Route::get('/checkout/{id}', 'checkout')->whereUuid('id');
    Route::get('/booking/{id}', 'show')->whereUuid('id');
    Route::get('/stay/{slug}/bookings', 'history');
    Route::get('/guest-access', fn () => inertia('GuestAccess'));
    Route::post('/guest-access', 'redeem')->middleware('throttle:10,1');
    Route::post('/api/v1/reservations', 'create');
    Route::get('/api/v1/reservations/{id}', 'show')->whereUuid('id');
    Route::post('/api/v1/reservations/{id}/payments', 'payment')->whereUuid('id');
    Route::post('/api/v1/reservations/{id}/cancel', 'cancel')->whereUuid('id');
    Route::post('/api/v1/webhooks/payments/simulator/{payment}', 'webhook')->whereUuid('payment')->middleware('signed:relative')->name('simulator');
    Route::middleware(['auth', ResolveTenant::class])->prefix('app/{tenant}/reservations')->group(function () {
        Route::get('/', 'index');
        Route::get('/{id}', 'manage')->whereUuid('id');
        Route::post('/{id}/cancel', 'staffCancel')->whereUuid('id');
        Route::post('/{id}/reconcile', 'reconcile')->whereUuid('id');
        Route::post('/{id}/refund', 'refund')->whereUuid('id');
    });
});

Route::middleware(['auth', ResolveTenant::class])->prefix('app/{tenant}')->controller(OperationsController::class)->group(function () {
    Route::get('{section}', 'index')->whereIn('section', ['today', 'calendar', 'tasks', 'reports']);
    Route::post('reservations/{id}/{action}', 'visit')->whereUuid('id')->whereIn('action', ['check-in', 'check-out', 'late', 'no-show']);
    Route::post('units/{unit}/repair', 'repair')->whereUuid('unit');
    Route::patch('tasks/{id}', 'task')->whereUuid('id');
});

Route::post('/api/v1/concierge/messages', ConciergeController::class)->middleware('throttle:15,1');
Route::middleware(['auth', ResolveTenant::class])->prefix('app/{tenant}/properties/{property}/knowledge')->controller(KnowledgeController::class)->group(function () {
    Route::get('/', 'index');
    Route::post('/', 'publish');
    Route::delete('/{document}', 'publish')->whereUuid('document');
});

Route::middleware(['auth', ResolveTenant::class])->group(function () {
    Route::get('app/{tenant}/insights', [InsightController::class, 'index']);
    Route::post('api/v1/sites/{tenant}/insights/messages', [InsightController::class, 'index'])->middleware('throttle:15,1');
});

if (app()->environment('demo')) {
    Route::get('/demo', [DemoController::class, 'show']);
    Route::post('/demo/{action}', [DemoController::class, 'control'])->middleware('throttle:45,1,tour-control');
}
