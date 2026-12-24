<?php

use App\Http\Controllers\Catalog\PropertyController;
use App\Http\Controllers\Catalog\TeamController;
use App\Http\Controllers\Catalog\UnitController;
use App\Http\Controllers\Catalog\WorkspaceController;
use App\Http\Controllers\SessionController;
use App\Http\Middleware\ResolveTenant;
use Illuminate\Support\Facades\Route;

Route::redirect('/', '/dashboard');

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
