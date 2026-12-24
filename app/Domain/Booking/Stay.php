<?php

namespace App\Domain\Booking;

use App\Models\Tenant;
use App\Models\Unit;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class Stay
{
    public static function nights(string $start, string $end, int $limit = 30): array
    {
        $first = CarbonImmutable::parse($start, 'UTC');
        $length = (int) $first->diffInDays(CarbonImmutable::parse($end, 'UTC'), false);
        if ($length < 1 || $length > $limit) {
            throw ValidationException::withMessages(['check_out' => "Pilih rentang 1–$limit malam."]);
        }

        return array_map(fn ($i) => $first->addDays($i)->toDateString(), range(0, $length - 1));
    }

    public static function catalog(Tenant $site)
    {
        return Unit::where('units.tenant_id', $site->id)->whereNotNull('published_at')->where('safety_hold', false)
            ->whereHas('property', fn ($p) => $p->where('tenant_id', $site->id)->where('publication_status', 'published')->whereHas('policyVersions', fn ($q) => $q->where('effective_at', '<=', now())))
            ->whereRaw('(active_until IS NULL OR active_until >= (SELECT (CAST(? AS timestamptz) AT TIME ZONE timezone)::date FROM properties WHERE properties.id=units.property_id))', [now()->toIso8601String()])
            ->with(['property.policyVersions' => fn ($q) => $q->where('effective_at', '<=', now())->orderByDesc('version')->limit(1), 'media' => fn ($q) => $q->orderBy('sort_order'), 'amenities']);
    }

    public static function calendar(Unit $u, string $start, string $end)
    {
        return DB::table('allocations')->where('tenant_id', $u->tenant_id)->where('unit_id', $u->id)->where('stay_date', '>=', $start)->where('stay_date', '<', $end);
    }

    public static function price(Unit $unit, array $dates, int $guests, bool $availabilityChecked = false): ?array
    {
        if ($guests > $unit->max_guests) {
            return null;
        }
        if (! $dates) {
            return [];
        }
        $first = $dates[0];
        $last = end($dates);
        if ($first < now($unit->property->timezone)->toDateString() || $first < $unit->active_from || ($unit->active_until && $last > $unit->active_until)) {
            return null;
        }
        if (! $availabilityChecked && self::calendar($unit, $first, CarbonImmutable::parse($last)->addDay()->toDateString())->exists()) {
            return null;
        }
        $rates = ($unit->relationLoaded('rates') ? $unit->rates : $unit->rates()->whereIn('stay_date', $dates))->pluck('amount_idr', 'stay_date');

        return array_map(fn ($date) => ['date' => $date, 'price_idr' => (int) ($rates[$date] ?? $unit->base_rate_idr)], $dates);
    }
}
