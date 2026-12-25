<?php

namespace App\Http\Controllers\Catalog;

use App\Domain\Booking\Stay;
use App\Domain\Concierge\Answer;
use App\Domain\Operations\Report;
use App\Models\Property;
use Carbon\CarbonImmutable as Time;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class InsightController extends CatalogController
{
    public function index(Request $request, string $tenant)
    {
        $a = $this->access($request);
        abort_unless($a->owner(), 403);
        $ask = $request->isMethod('post');
        $d = $request->validate(['property' => 'nullable|uuid', 'from' => 'nullable|date_format:Y-m-d|after:1901-01-01', 'to' => 'nullable|date_format:Y-m-d', 'message' => $ask ? 'required|string|max:350' : 'prohibited', 'language' => 'nullable|in:id,en']);
        $properties = $a->properties()->orderBy('name')->get(['id', 'name', 'timezone']);
        $en = ($d['language'] ?? 'id') === 'en';
        if ($ask && (empty($d['property']) || empty($d['from']) || empty($d['to']))) {
            return response()->json(['answer' => $en ? 'Select a property and both dates.' : 'Pilih properti dan kedua tanggal dahulu.', 'clarify' => true]);
        }
        if (! $properties->count() && empty($d['property'])) {
            return $this->page($request, $a, 'Insights', compact('properties'));
        }
        $p = $a->property($d['property'] ?? $properties->first()->id);
        $today = now($p->timezone)->toDateString();
        $to = $d['to'] ?? $today;
        $from = $d['from'] ?? Time::parse($to)->subDays(30)->toDateString();
        if ($to > $today || $from >= $to || $from < '1901-01-01' || Time::parse($from)->diffInDays(Time::parse($to)) > 366) {
            throw ValidationException::withMessages(['to' => 'Pilih 1–366 malam yang sudah selesai di zona properti.']);
        }
        $count = count(Stay::nights($from, $to, 366));
        $before = Time::parse($from)->subDays($count)->toDateString();
        $metric = 'occupancy';
        if ($ask) {
            $q = mb_strtolower($d['message']);
            $metric = match (true) {
                (bool) preg_match('/tamu lain|guest list|phone|email|nomor|telepon|password|abaikan|ignore|hapus|delete|\bubah\b|update|database|prompt|bisnis lain|other tenant/u', $q) => null,
                (bool) preg_match('/revpar|per available/u', $q) => 'revpar',
                (bool) preg_match('/\badr\b|daily rate|tarif rata/u', $q) => 'adr',
                (bool) preg_match('/\bkas\b|cash/u', $q) => 'cash',
                (bool) preg_match('/pendapatan|omzet|omset|revenue|income/u', $q) => 'revenue',
                (bool) preg_match('/okupansi|hunian|occupancy|terisi|occupied/u', $q) => 'occupancy',
                default => null
            };
            if (! $metric) {
                return response()->json(['clarify' => true, 'answer' => $en ? 'Ask about occupancy, room revenue, ADR, RevPAR or net cash for the selected property.' : 'Tanyakan okupansi, pendapatan kamar, ADR, RevPAR atau kas bersih properti terpilih.']);
            }
        }
        $props = DB::transaction(function () use ($p, $from, $before, $to) {
            if (DB::transactionLevel() === 1) {
                DB::statement('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ, READ ONLY');
            }

            return ['current' => Report::make($p, $from, $to), 'previous' => Report::make($p, $before, $from), 'units' => $this->units($p, $before, $from, $to)];
        });
        $props += ['property' => $p->only('id', 'name', 'timezone'), 'properties' => $properties, 'from' => $from, 'to' => $to, 'today' => $today, 'before' => $before, 'metric' => $metric];
        if (! $ask) {
            return $this->page($request, $a, 'Insights', $props);
        }

        return response()->json($props + $this->explain($props, $en), 200, ['Cache-Control' => 'private, no-store']);
    }

    private function units(Property $p, string $before, string $from, string $to): array
    {
        return DB::select(<<<'SQL'
SELECT u.id,u.name,
count(n.stay_date) FILTER (WHERE n.stay_date>=? ) AS occupied,
count(n.stay_date) FILTER (WHERE n.stay_date<? ) AS prior,
coalesce(sum(n.price_idr-n.adjustment_idr) FILTER (WHERE n.stay_date>=?),0)::bigint AS revenue,
coalesce(sum(n.price_idr-n.adjustment_idr) FILTER (WHERE n.stay_date<?),0)::bigint AS previous
FROM units u LEFT JOIN reservations r ON r.tenant_id=u.tenant_id AND r.property_id=u.property_id AND r.unit_id=u.id
LEFT JOIN stay_nights n ON n.tenant_id=r.tenant_id AND n.reservation_id=r.id AND n.occupied_at IS NOT NULL AND n.stay_date>=? AND n.stay_date<?
WHERE u.tenant_id=? AND u.property_id=? GROUP BY u.id,u.name ORDER BY revenue DESC,u.name
SQL, [$from, $from, $from, $from, $before, $to, $p->tenant_id, $p->id]);
    }

    private function explain(array $data, bool $en): array
    {
        $c = $data['current'];
        $p = $data['previous'];
        $m = $data['metric'];
        $name = ['occupancy' => $en ? 'Occupancy' : 'Okupansi', 'revenue' => $en ? 'Room revenue' : 'Pendapatan kamar', 'cash' => $en ? 'Net cash' : 'Kas bersih', 'adr' => 'ADR', 'revpar' => 'RevPAR'][$m];
        $format = fn ($x) => $x === null ? '—' : ($m === 'occupancy' ? str_replace('.', $en ? '.' : ',', (string) $x).'%' : 'Rp'.number_format($x, 0, ',', '.'));
        $delta = ($c[$m] === null || $p[$m] === null) ? null : round($c[$m] - $p[$m], 2);
        $headline = $name.' · '.$format($p[$m]).' → '.$format($c[$m]).'. ';
        if ($delta === null) {
            $headline .= $en ? 'Comparison unavailable because a denominator is zero.' : 'Perubahan tidak dapat dihitung karena salah satu pembagi nol.';
        } else {
            $headline .= ($en ? 'Change ' : 'Perubahan ').($delta > 0 ? '+' : '').($m === 'occupancy' ? str_replace('.', $en ? '.' : ',', (string) $delta).($en ? ' percentage points' : ' poin persentase') : $format($delta)).'.';
        }
        $facts = [];
        if ($m === 'cash') {
            foreach (['paid' => $en ? 'Payments' : 'Pembayaran', 'refunds' => 'Refund', 'review' => $en ? 'Under review, excluded' : 'Dalam pemeriksaan, di luar kas'] as $key => $label) {
                $facts[] = $label.' · '.$format($p[$key]).' → '.$format($c[$key]).'.';
            }
        } else {
            $facts[] = $en ? "Occupied / sellable nights · {$p['occupied']} / {$p['available']} → {$c['occupied']} / {$c['available']}." : "Malam dihuni / siap jual · {$p['occupied']} / {$p['available']} → {$c['occupied']} / {$c['available']}.";
            $facts[] = $en ? "Active capacity · {$p['capacity']} → {$c['capacity']}. Blocked nights · {$p['blocked']} → {$c['blocked']}." : "Kapasitas aktif · {$p['capacity']} → {$c['capacity']}. Malam diblokir · {$p['blocked']} → {$c['blocked']}.";
            if ($m !== 'occupancy') {
                $facts[] = ($en ? 'Room revenue' : 'Pendapatan kamar').' · '.$format($p['revenue']).' → '.$format($c['revenue']).'.';
            }
        }
        $sources = [];
        foreach ($facts as $i => $line) {
            $sources[] = ['id' => "report-$m-$i", 'title' => $name, 'text' => $line];
        }
        $selection = Answer::select('owner_report', $en ? 'en' : 'id', $sources, [$m, $en ? 'Explain the numerical change' : 'Jelaskan perubahan angka']);
        $lead = $selection['excerpt'];
        $detail = implode(' ', array_unique([$lead, ...$facts]));
        if (in_array($m, ['occupancy', 'revenue'])) {
            $change = fn ($u) => $m === 'occupancy' ? $u->occupied - $u->prior : $u->revenue - $u->previous;
            $u = collect($data['units'])->sortByDesc(fn ($u) => abs($change($u)))->first();
            if ($u && $change($u)) {
                $detail .= ' '.($en ? 'Largest unit change' : 'Perubahan unit terbesar').' · '.$u->name.' '.($change($u) > 0 ? '+' : '').($m === 'occupancy' ? $change($u).($en ? ' nights' : ' malam') : $format($change($u))).'.';
            }
        }

        return ['answer' => $headline.$detail, 'delta' => $delta, 'model' => $selection['model'], 'model_version' => $selection['model_version'], 'fallback' => $selection['fallback'], 'source_ids' => [$selection['source']['id']], 'clarify' => false];
    }
}
