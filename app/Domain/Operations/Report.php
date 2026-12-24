<?php

namespace App\Domain\Operations;

use App\Models\Property;
use Carbon\CarbonImmutable as Time;
use Illuminate\Support\Facades\DB;

final class Report
{
    public static function make(Property $p, string $from, string $to): array
    {
        $start = Time::parse($from, $p->timezone)->utc();
        $end = Time::parse($to, $p->timezone)->utc();
        $today = now($p->timezone)->toDateString();
        $rows = DB::select(<<<'SQL'
WITH dates AS (SELECT generate_series(?::date, ?::date-1, interval '1 day')::date AS day),
inventory AS (SELECT day, count(u.id) AS capacity,count(DISTINCT b.unit_id) AS blocked
FROM dates LEFT JOIN units u ON u.tenant_id=? AND u.property_id=? AND u.active_from<=day AND (u.active_until IS NULL OR u.active_until>=day)
LEFT JOIN blocks b ON b.unit_id=u.id AND b.tenant_id=u.tenant_id AND day>=b.start_date AND day<b.end_date AND (b.released_at IS NULL OR (b.released_at AT TIME ZONE ?)::date>day)
GROUP BY day),
usage AS (SELECT n.stay_date, count(*) FILTER (WHERE n.occupied_at IS NOT NULL) AS occupied,
coalesce(sum(n.price_idr-n.adjustment_idr) FILTER (WHERE n.occupied_at IS NOT NULL),0)::bigint AS revenue,
count(*) FILTER (WHERE r.status IN ('confirmed','checked_in')) AS booked
FROM stay_nights n JOIN reservations r ON n.reservation_id=r.id AND n.tenant_id=r.tenant_id
WHERE r.tenant_id=? AND r.property_id=? AND n.stay_date>=? AND n.stay_date<? GROUP BY n.stay_date)
SELECT day,capacity,blocked,capacity-blocked AS available,coalesce(occupied,0) AS occupied,coalesce(revenue,0) AS revenue,coalesce(booked,0) AS booked
FROM inventory LEFT JOIN usage ON day=stay_date ORDER BY day
SQL, [$from, $to, $p->tenant_id, $p->id, $p->timezone, $p->tenant_id, $p->id, $from, $to]);
        $days = collect($rows);
        $past = $days->where('day', '<', $today);
        $future = $days->where('day', '>=', $today);
        $sold = $past->sum('occupied');
        $rooms = $past->sum('available');
        $revenue = $past->sum('revenue');
        $payments = DB::table('payments as pay')->join('reservations as r', 'r.id', '=', 'pay.reservation_id')->where('pay.tenant_id', $p->tenant_id)->where('r.property_id', $p->id);
        $paid = (int) (clone $payments)->where('pay.status', 'success')->where('pay.paid_at', '>=', $start)->where('pay.paid_at', '<', $end)->where('pay.reconciliation_status', '!=', 'review')->sum('pay.amount_idr');
        $retained = (int) (clone $payments)->where('pay.status', 'success')->where('pay.reconciliation_status', '!=', 'review')->where('r.status', 'no_show')->where('pay.paid_at', '>=', $start)->where('pay.paid_at', '<', $end)->sum('pay.amount_idr');
        $review = (int) (clone $payments)->where('pay.reconciliation_status', 'review')->where('pay.created_at', '>=', $start)->where('pay.created_at', '<', $end)->sum('pay.amount_idr');
        $refunds = (int) $payments->join('refunds as f', 'f.payment_id', '=', 'pay.id')->where('f.status', 'settled')->where('f.settled_at', '>=', $start)->where('f.settled_at', '<', $end)->sum('f.amount_idr');
        $ratio = fn ($x, $y, $factor = 1) => $y ? round($x * $factor / $y, $factor === 100 ? 2 : 0) : null;

        return ['retained' => $retained, 'rows' => $rows, 'capacity' => $past->sum('capacity'), 'blocked' => $past->sum('blocked'), 'available' => $rooms, 'occupied' => $sold, 'revenue' => $revenue, 'occupancy' => $ratio($sold, $rooms, 100), 'future' => $ratio($future->sum('booked'), $future->sum('available'), 100), 'adr' => $ratio($revenue, $sold), 'revpar' => $ratio($revenue, $rooms), 'paid' => $paid, 'refunds' => $refunds, 'cash' => $paid - $refunds, 'review' => $review];
    }
}
