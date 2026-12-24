<?php

use App\Models\User;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Str;

Artisan::command('villora:demo {--reset : Buat kata sandi demo baru}', function () {
    if (! app()->environment('local')) {
        $this->error('Akun demo hanya tersedia di lingkungan lokal.');

        return 1;
    }

    $user = User::firstOrNew(['email' => 'demo@example.test']);
    if ($user->exists && ! $this->option('reset')) {
        $this->info('Akun sudah ada. Gunakan php artisan villora:demo --reset jika diperlukan.');

        return 0;
    }

    $password = Str::random(22);
    $user->fill(['name' => 'Ayu Demo', 'password' => $password])->save();
    $this->info("Email: {$user->email}");
    $this->line("Kata sandi demo lokal: {$password}");
})->purpose('Buat akun demo lokal dengan kata sandi acak');
