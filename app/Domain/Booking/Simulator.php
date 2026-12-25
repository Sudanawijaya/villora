<?php

namespace App\Domain\Booking;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;

final class Simulator
{
    public static function start(object $r, string $method): array
    {
        abort_unless(app()->environment('local', 'testing', 'demo'), 403);
        abort_unless($r->status === 'held', 409, 'Waktu pembayaran telah habis.');
        abort_if(DB::table('payments')->where('reservation_id', $r->id)->where('status', 'pending')->exists(), 409, 'Cek status pembayaran sebelumnya.');
        $id = (string) Str::uuid();
        DB::table('payments')->insert(['id' => $id, 'tenant_id' => $r->tenant_id, 'reservation_id' => $r->id, 'merchant_ref' => $id, 'method' => $method, 'amount_idr' => $r->total_idr, 'status' => 'pending', 'created_at' => now()]);
        Reservations::log($r, 'payment_started');

        return ['merchant_ref' => $id, 'url' => '/booking/'.$r->id];
    }

    public static function actions(object $p): array
    {
        if (! app()->environment('local', 'testing', 'demo') || $p->status !== 'pending') {
            return [];
        }
        $urls = [];
        foreach (['success', 'failed'] as $outcome) {
            $urls[$outcome] = URL::temporarySignedRoute('simulator', now()->addHour(), ['payment' => $p->id, 'event' => (string) Str::uuid(), 'outcome' => $outcome, 'amount' => $p->amount_idr, 'currency' => 'IDR'], false);
        }

        return $urls;
    }

    // Only called after the local simulator signature and guest session have been checked.
    public static function receive(object $r, object $p, array $event): array
    {
        $hash = hash('sha256', json_encode($event));
        $old = DB::table('payment_events')->where('event_id', $event['event'])->first();
        if ($old) {
            abort_unless(hash_equals($old->payload_hash, $hash), 409);

            return ['disposition' => $old->disposition];
        }
        $result = 'ignored';
        if ($event['amount'] != $p->amount_idr || $p->amount_idr != $r->total_idr || $event['currency'] !== 'IDR') {
            $result = 'mismatch';
        } elseif ($event['outcome'] === 'success') {
            if ($p->status === 'success') {
                $result = 'duplicate';
            } elseif ($r->status !== 'held' || $p->status !== 'pending') {
                $result = 'review';
            } else {
                $result = 'confirmed';
                DB::table('payments')->where('id', $p->id)->update(['status' => 'success', 'paid_at' => now()]);
                DB::table('reservations')->where('id', $r->id)->update(['status' => 'confirmed']);
                Reservations::log($r, 'confirmed', null, true);
            }
        } elseif ($p->status === 'pending') {
            $result = 'failed';
            DB::table('payments')->where('id', $p->id)->update(['status' => 'failed']);
            Reservations::log($r, 'payment_failed');
        }
        if (in_array($result, ['review', 'mismatch'])) {
            DB::table('payments')->where('id', $p->id)->update(['reconciliation_status' => 'review']);
            Reservations::log($r, 'review');
        }
        DB::table('payment_events')->insert(['event_id' => $event['event'], 'payment_id' => $p->id, 'tenant_id' => $r->tenant_id, 'payload_hash' => $hash, 'disposition' => $result, 'created_at' => now()]);

        return ['disposition' => $result];
    }
}
