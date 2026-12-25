<?php

use App\Domain\Booking\Notifications;
use App\Domain\Booking\Reservations;
use App\Domain\Catalog\DemoCatalog;
use App\Domain\Concierge\Knowledge;
use App\Domain\Demo\Sandbox;
use App\Domain\Operations\Visits;
use App\Models\User;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schedule;
use Illuminate\Support\Facades\Schema;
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

Artisan::command('villora:demo-catalog', function () {
    if (! app()->environment('local')) {
        $this->error('Katalog demo hanya tersedia di lingkungan lokal.');

        return 1;
    }
    $owner = User::where('email', 'demo@example.test')->first();
    if (! $owner) {
        $this->error('Jalankan php artisan villora:demo terlebih dahulu.');

        return 1;
    }
    $accounts = app(DemoCatalog::class)->seed($owner);
    $this->info('Katalog demo Aruna dan Sagara tersedia. Kata sandi akun M0 tetap sama.');
    foreach ($accounts as $email => $password) {
        $this->line("$email — $password");
    }
    $this->line('Catat kata sandi akun baru secara lokal. Akun yang sudah ada tidak direset.');
})->purpose('Buat katalog sintetis dua bisnis dan akun staf lokal');

Artisan::command('villora:staff {email} {name}', function () {
    if (! app()->environment('local')) {
        $this->error('Provisioning ini hanya tersedia di lingkungan lokal.');

        return 1;
    }
    $data = validator(['email' => Str::lower($this->argument('email')), 'name' => $this->argument('name')], [
        'email' => ['required', 'email', 'max:254', 'unique:users,email'],
        'name' => ['required', 'string', 'max:120'],
    ])->validate();
    $password = Str::random(22);
    User::create([...$data, 'password' => $password]);
    $this->info('Akun lokal dibuat tanpa keanggotaan. Pemilik dapat menambahkannya melalui menu Tim.');
    $this->line("Kata sandi lokal: $password");
})->purpose('Provisioning akun staf lokal tanpa hak bisnis');

Artisan::command('villora:tick', function () {
    Reservations::expire();
    Visits::nightly();
    Notifications::deliver();
    $this->info('Notifikasi perlu ditinjau: '.DB::table('outbox')->whereNull('sent_at')->where('attempts', '>=', 5)->count());
})->purpose('Lepas hold kedaluwarsa dan proses notifikasi');
if (! app()->environment('demo')) {
    Schedule::command('villora:tick')->everyMinute()->withoutOverlapping(5);
}

Artisan::command('villora:index-faq', function () {
    if (DB::table('pg_extension')->where('extname', 'vector')->exists() && ! Schema::hasColumn('concierge_chunks', 'features')) {
        DB::statement('ALTER TABLE concierge_chunks ADD COLUMN features vector(256)');
    }
    DB::table('concierge_documents')->whereNull('archived_at')->orderBy('id')->each(fn ($doc) => Knowledge::index($doc));
})->purpose('Indeks ulang FAQ publik per properti setelah perubahan model atau aktivasi pgvector');

if (app()->environment('demo')) {
    Artisan::command('villora:prune-tours', function () {
        Sandbox::guard();
        foreach (DB::table('pg_namespace')->where('nspname', 'like', 'tour%')->pluck('nspname') as $key) {
            if (! Sandbox::valid($key) || (int) substr($key, 5, 10) > time() - 7200) {
                continue;
            }
            DB::transaction(function () use ($key) {
                DB::select('select pg_advisory_xact_lock(hashtext(?))', [$key]);
                Sandbox::drop($key);
            });
            Sandbox::clearFiles($key);
        }
    });
    Schedule::command('villora:prune-tours')->everyTenMinutes()->withoutOverlapping(10);
}
