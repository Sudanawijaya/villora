<?php

namespace App\Domain\Booking;

use App\Models\Property;
use App\Models\Tenant;
use App\Models\Unit;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class Reservations
{
    public static function log(object $r, string $kind, ?string $actor = null, bool $notify = false): void
    {
        DB::table('audit_events')->insert(['id' => Str::uuid(), 'tenant_id' => $r->tenant_id, 'actor_id' => $actor, 'action' => 'reservation.'.$kind, 'entity_type' => 'Reservation', 'entity_id' => $r->id, 'safe_changes' => '{}', 'occurred_at' => now(), 'request_id' => Str::uuid()]);
        if ($notify) {
            DB::table('outbox')->insertOrIgnore(['event_key' => $r->id.':'.$kind, 'tenant_id' => $r->tenant_id, 'reservation_id' => $r->id, 'kind' => $kind, 'next_attempt_at' => now()]);
        }
    }

    public static function release(object $r, string $status, array $changes = []): void
    {
        DB::table('allocations')->where('tenant_id', $r->tenant_id)->where('reservation_id', $r->id)->delete();
        DB::table('payments')->where('reservation_id', $r->id)->where('status', 'pending')->update(['status' => 'expired']);
        DB::table('reservations')->where('id', $r->id)->update(['status' => $status, ...$changes]);
        $r->status = $status;
    }

    public static function expire(?string $unit = null): void
    {
        $due = DB::table('reservations')->where('status', 'held')->where('expires_at', '<=', now())->when($unit, fn ($q) => $q->where('unit_id', $unit))->orderBy('unit_id')->get(['id', 'unit_id']);
        foreach ($due as $item) {
            DB::transaction(fn () => self::locked($item->id));
        }
    }

    public static function locked(string $id): object
    {
        $unit = DB::table('reservations')->where('id', $id)->value('unit_id');
        Unit::whereKey($unit)->lockForUpdate()->firstOrFail();
        $r = DB::table('reservations')->where('id', $id)->lockForUpdate()->firstOrFail();
        if ($r->status === 'held' && now()->gte($r->expires_at)) {
            self::release($r, 'expired');
            self::log($r, 'expired', null, true);
        }

        return $r;
    }

    public static function hold(object $q, array $data): array
    {
        $site = Tenant::whereKey($q->tenant_id)->where('status', 'active')->firstOrFail();
        Property::whereKey($q->property_id)->lockForUpdate()->firstOrFail();
        $unit = Stay::catalog($site)->lockForUpdate()->findOrFail($q->unit_id);
        abort_if(now()->gte($q->expires_at), 410, 'Penawaran berakhir. Periksa harga kembali.');
        abort_if(DB::table('reservations')->where('quote_id', $q->id)->exists(), 409, 'Penawaran sudah digunakan.');
        self::expire($unit->id);
        $nights = Stay::price($unit, Stay::nights($q->check_in, $q->check_out), $q->guests_count);
        abort_unless($nights, 409, 'Tanggal sudah terisi atau kapasitas berubah.');
        $policy = $unit->property->policyVersions->first();
        $total = array_sum(array_column($nights, 'price_idr'));
        if ($nights != json_decode($q->nightly_rates, true) || $policy->id !== $q->policy_id) {
            $new = (string) Str::uuid();
            DB::table('quotes')->insert([...((array) $q), 'id' => $new, 'nightly_rates' => json_encode($nights), 'total_idr' => $total, 'policy_id' => $policy->id, 'created_at' => now(), 'expires_at' => now()->addMinutes(5)]);

            return ['changed' => true, 'old_total' => $q->total_idr, 'new_total' => $total, 'url' => '/checkout/'.$new];
        }
        abort_unless($data['accepted_policy_version'] == $policy->version, 409, 'Tinjau kembali kebijakan.');
        $guest = (string) Str::uuid();
        $id = (string) Str::uuid();
        $expires = now()->addMinutes(15);
        DB::table('guests')->insert(['id' => $guest, 'tenant_id' => $q->tenant_id, ...$data['guest']]);
        $scope = ['tenant_id' => $q->tenant_id, 'unit_id' => $unit->id];
        $code = 'VL-'.strtoupper(Str::random(10));
        $r = (object) [...$scope, 'id' => $id, 'property_id' => $q->property_id, 'quote_id' => $q->id, 'guest_id' => $guest, 'code' => $code, 'session_hash' => $q->session_hash, 'check_in' => $q->check_in, 'check_out' => $q->check_out, 'guests_count' => $q->guests_count, 'total_idr' => $total, 'policy_snapshot' => json_encode([...$policy->only('version', 'house_rules', 'cancellation_terms'), 'refund_hours' => 48]), 'arrival_at' => CarbonImmutable::parse($q->check_in.' '.$unit->property->check_in_time, $unit->property->timezone)->utc(), 'expires_at' => $expires, 'created_at' => now(), 'status' => 'held'];
        DB::table('reservations')->insert((array) $r);
        foreach ($nights as $night) {
            $key = ['tenant_id' => $q->tenant_id, 'reservation_id' => $id, 'stay_date' => $night['date']];
            DB::table('stay_nights')->insert([...$key, 'price_idr' => $night['price_idr']]);
            DB::table('allocations')->insert([...$key, 'unit_id' => $unit->id]);
        }
        self::log($r, 'held', null, true);

        return ['id' => $id, 'code' => $code, 'status' => 'held', 'expires_at' => $expires->toISOString(), 'url' => '/booking/'.$id];
    }

    public static function refundAmount(object $r): int
    {
        return $r->status === 'confirmed' && now()->lte(CarbonImmutable::parse($r->arrival_at)->subHours(json_decode($r->policy_snapshot)->refund_hours)) ? (int) $r->total_idr : 0;
    }

    public static function cancel(object $r, array $data, ?string $actor): array
    {
        abort_unless(in_array($r->status, ['held', 'confirmed']), 409, 'Status reservasi telah berubah.');
        $amount = self::refundAmount($r);
        abort_if($amount != (int) $data['expected_refund'], 409, 'Nilai refund berubah. Muat ulang rincian.');
        if ($amount) {
            $payment = DB::table('payments')->where('reservation_id', $r->id)->where('status', 'success')->firstOrFail();
            DB::table('refunds')->insert(['id' => Str::uuid(), 'tenant_id' => $r->tenant_id, 'payment_id' => $payment->id, 'amount_idr' => $amount, 'status' => 'requested', 'created_at' => now()]);
        }
        self::release($r, 'cancelled', ['cancel_reason' => $data['reason'], 'cancelled_at' => now()]);
        self::log($r, 'cancelled', $actor, true);

        return ['status' => 'cancelled', 'refund_idr' => $amount];
    }
}
