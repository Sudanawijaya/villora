<?php

namespace App\Domain\Booking;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;

final class Notifications
{
    public static function deliver(): void
    {
        $keys = DB::table('outbox')->whereNull('sent_at')->where('attempts', '<', 5)->where('next_attempt_at', '<=', now())->orderBy('next_attempt_at')->limit(50)->pluck('event_key');
        foreach ($keys as $key) {
            $item = DB::transaction(function () use ($key) {
                $item = DB::table('outbox')->where('event_key', $key)->whereNull('sent_at')->where('attempts', '<', 5)->where('next_attempt_at', '<=', now())->lockForUpdate()->first();
                if ($item) {
                    DB::table('outbox')->where('event_key', $key)->update(['attempts' => $item->attempts + 1, 'next_attempt_at' => now()->addMinutes(2 ** $item->attempts)]);
                }

                return $item;
            });
            if (! $item) {
                continue;
            }
            try {
                $r = DB::table('reservations')->where('tenant_id', $item->tenant_id)->where('id', $item->reservation_id)->firstOrFail();
                $email = DB::table('guests')->where('tenant_id', $r->tenant_id)->where('id', $r->guest_id)->value('email');
                $token = Str::random(64);
                DB::table('guest_links')->insert(['token_hash' => hash('sha256', $token), 'tenant_id' => $r->tenant_id, 'reservation_id' => $r->id, 'expires_at' => now()->addMinutes(30)]);
                $url = rtrim(config('app.url'), '/').'/guest-access#'.$token;
                Mail::raw("Villora · Simulasi $r->code · $item->kind\nBuka detail melalui tautan sekali pakai ini dalam 30 menit.\n$url", fn ($message) => $message->to($email)->subject('Villora · '.$r->code));
                DB::table('outbox')->where('event_key', $key)->update(['sent_at' => now()]);
            } catch (\Throwable) {
                logger()->warning('Villora notification deferred', ['event_key' => $key]);
            }
        }
    }
}
