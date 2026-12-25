<?php

namespace App\Domain\Demo;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;

final class Sandbox
{
    public static function guard(): void
    {
        abort_unless(app()->environment('demo') && config('session.driver') === 'file' && config('cache.default') === 'file' && DB::selectOne('select current_database() as db')->db === 'villora_demo', 503);
    }

    public static function valid(string $key): bool
    {
        return preg_match('/^tour_[0-9]{10}_[a-f0-9]{32}$/D', $key) === 1;
    }

    public static function activate(string $key): void
    {
        self::guard();
        abort_unless(self::valid($key), 403);
        DB::statement("SET search_path TO $key");
        config(['filesystems.disks.local.root' => storage_path('app/private/'.$key)]);
        Storage::forgetDisk('local');
    }

    public static function fresh(?string $old): string
    {
        $key = 'tour_'.time().'_'.bin2hex(random_bytes(16));
        self::activate($key);
        try {
            DB::transaction(function () use ($key, $old) {
                DB::statement("CREATE SCHEMA $key");
                foreach (glob(database_path('migrations/*.php')) as $file) {
                    (require $file)->up();
                }
                Scenario::seed();
                if ($old) {
                    self::drop($old);
                }
            });
        } catch (\Throwable $e) {
            Storage::disk('local')->deleteDirectory('catalog');
            throw $e;
        }
        if ($old) {
            self::clearFiles($old);
        }

        return $key;
    }

    public static function drop(string $key): void
    {
        self::guard();
        abort_unless(self::valid($key), 403);
        DB::statement("DROP SCHEMA IF EXISTS $key CASCADE");
    }

    public static function clearFiles(string $key): void
    {
        self::guard();
        abort_unless(self::valid($key), 403);
        File::deleteDirectory(storage_path('app/private/'.$key));
    }
}
