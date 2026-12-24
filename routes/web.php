<?php

use App\Http\Controllers\SessionController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;

Route::redirect('/', '/dashboard');

Route::middleware('guest')->group(function () {
    Route::get('/login', [SessionController::class, 'create'])->name('login');
    Route::post('/login', [SessionController::class, 'store'])->middleware('throttle:30,1');
});

Route::middleware('auth')->group(function () {
    Route::get('/dashboard', fn (Request $request) => Inertia::render('Dashboard', [
        'user' => $request->user()->only('name', 'email'),
    ]))->name('dashboard');
    Route::post('/logout', [SessionController::class, 'destroy'])->name('logout');
});
