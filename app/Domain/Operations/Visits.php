<?php

namespace App\Domain\Operations;

use App\Domain\Booking\Reservations;
use App\Domain\Identity\TenantAccess;
use App\Models\Property;
use App\Models\Task;
use Carbon\CarbonImmutable as Time;
use Illuminate\Support\Facades\DB;

final class Visits
{
    public static function closeNights(object $r, Property $p): void
    {
        $start = Time::parse($r->checked_in_at)->setTimezone($p->timezone);
        $first = $start->toDateString();
        if ($start->format('H:i:s') < $p->check_out_time) {
            $first = $start->subDay()->toDateString();
        }
        DB::table('stay_nights')->where('tenant_id', $p->tenant_id)->where('reservation_id', $r->id)->whereNull('occupied_at')->where('stay_date', '>=', $first)->where('stay_date', '<', now($p->timezone)->toDateString())->update(['occupied_at' => now()]);
    }

    public static function nightly(): void
    {
        DB::table('reservations')->where('status', 'checked_in')->orderBy('id')->chunkById(100, function ($rows) {
            foreach ($rows as $row) {
                DB::transaction(function () use ($row) {
                    $r = Reservations::locked($row->id);
                    if ($r->status === 'checked_in') {
                        self::closeNights($r, Property::where('tenant_id', $r->tenant_id)->findOrFail($r->property_id));
                    }
                });
            }
        });
    }

    public static function change(TenantAccess $a, string $id, string $action, array $data): void
    {
        abort_unless($a->readsCatalog(), 403);
        $scoped = DB::table('reservations')->where('tenant_id', $a->tenant->id)->whereIn('property_id', $a->properties()->select('id'))->where('id', $id)->firstOrFail();
        DB::transaction(function () use ($a, $scoped, $action, $data) {
            $r = Reservations::locked($scoped->id);
            $u = $a->unit($r->unit_id);
            $p = $u->property;
            $actor = $a->membership->user_id;
            $current = now($p->timezone);
            $target = ['check-in' => 'checked_in', 'check-out' => 'checked_out', 'no-show' => 'no_show', 'late' => 'confirmed'][$action];
            if ($action === 'no-show') {
                abort_unless($a->owner(), 403);
            }
            if ($action !== 'late' && $r->status === $target) {
                return;
            }
            abort_unless($r->status === ($action === 'check-out' ? 'checked_in' : 'confirmed'), 409, 'Status kunjungan sudah berubah.');
            if (in_array($action, ['check-in', 'check-out'], true)) {
                abort_unless(DB::table('payments')->where('tenant_id', $r->tenant_id)->where('reservation_id', $r->id)->where('status', 'success')->where('amount_idr', $r->total_idr)->where('reconciliation_status', '!=', 'review')->where('currency', 'IDR')->exists(), 409, 'Pembayaran belum lengkap.');
            }
            $changes = ['status' => $target];
            if ($action === 'check-in') {
                abort_if(now()->lt($r->arrival_at) || $current->gte(Time::parse($r->check_out.' '.$p->check_out_time, $p->timezone)), 409, 'Di luar waktu check-in.');
                abort_unless($u->cleaning_status === 'ready' && ! $u->safety_hold, 409, 'Unit belum siap atau sedang diperbaiki.');
                abort_if(DB::table('reservations')->where('unit_id', $u->id)->where('status', 'checked_in')->exists(), 409, 'Tamu sebelumnya belum check-out.');

                $changes += ['checked_in_at' => now(), 'identity_verified_by' => $actor];
            } elseif ($action === 'check-out') {
                self::closeNights($r, $p);
                $changes['checked_out_at'] = now();
                $u->update(['cleaning_status' => 'dirty']);
                $next = DB::table('reservations')->where('tenant_id', $r->tenant_id)->where('unit_id', $u->id)->where('status', 'confirmed')->where('check_in', '>=', $r->check_out)->min('arrival_at');
                $deadline = now()->addHours(2);
                if ($next) {
                    $deadline = $deadline->min(Time::parse($next)->subMinutes(15));
                }
                Task::create(['tenant_id' => $r->tenant_id, 'unit_id' => $u->id, 'reservation_id' => $r->id, 'kind' => 'turnover', 'instructions' => 'Bersihkan unit, ganti linen dan periksa perlengkapan.', 'due_at' => $deadline]);
            } elseif ($action === 'no-show') {
                abort_if($current->lt(Time::parse($r->check_in, $p->timezone)->addDay()->setTime(6, 0)), 409, 'Belum pukul 06.00 hari berikutnya.');
                $changes['absence_reason'] = $data['note'];
                DB::table('allocations')->where('tenant_id', $r->tenant_id)->where('reservation_id', $r->id)->delete();
            } else {
                $changes['late_note'] = $data['note'];
            }
            DB::table('reservations')->where('id', $r->id)->update($changes);
            Reservations::log($r, $action, $actor);
        });
    }
}
