<?php

namespace App\Http\Controllers;

use App\Domain\Booking\Reservations;
use App\Domain\Booking\Stay;
use App\Models\Amenity;
use App\Models\Tenant;
use App\Models\Unit;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

class StayController extends Controller
{
    private function site(string $slug): Tenant
    {
        return Tenant::where('slug', $slug)->where('status', 'active')->firstOrFail();
    }

    private function filters(Request $r, bool $required = false): array
    {
        $data = $r->validate([
            'check_in' => [$required ? 'required' : 'nullable', 'required_with:check_out', 'date_format:Y-m-d', 'after:1900-01-01', 'before:9999-01-01'],
            'check_out' => [$required ? 'required' : 'nullable', 'required_with:check_in', 'date_format:Y-m-d', 'before:9999-01-01'],
            'guests' => ['sometimes', 'integer', 'between:1,50'],
            'amenities' => ['sometimes', 'array', 'max:50'], 'amenities.*' => ['string', 'distinct', 'exists:amenities,code'],
            'property' => ['nullable', 'uuid'], 'budget' => ['nullable', 'integer', 'between:1,3000000000000'],
            'month' => ['nullable', 'date_format:Y-m', 'after:1900-01', 'before:9999-01'],
        ]);
        $data += ['guests' => 2, 'amenities' => []];

        return [$data, empty($data['check_in']) ? [] : Stay::nights($data['check_in'], $data['check_out'])];
    }

    private function card(Tenant $site, Unit $u, ?array $nights): array
    {
        $p = $u->property;

        return [...$u->only('id', 'name', 'description', 'max_guests', 'base_rate_idr', 'active_from', 'active_until'),
            'property' => $p->only('id', 'name', 'address', 'timezone', 'check_in_time', 'check_out_time'),
            'photos' => $u->media->map(fn ($m) => ['alt' => $m->alt, 'url' => "/stay/$site->slug/units/$u->id/photos/$m->id"]),
            'amenities' => $u->amenities->pluck('name'), 'nights' => $nights, 'total_idr' => $nights ? array_sum(array_column($nights, 'price_idr')) : null];
    }

    public function index(Request $r, string $slug)
    {
        Reservations::expire();
        $site = $this->site($slug);
        [$filters,$dates] = $this->filters($r, $r->is('api/*'));
        $properties = $site->properties()->where('publication_status', 'published')->orderBy('name')->get(['id', 'name', 'timezone']);
        $selected = $properties->firstWhere('id', $filters['property'] ?? '');
        if (! empty($filters['property']) && ! $selected) {
            abort(404);
        }
        $today = $properties->map(fn ($p) => now($p->timezone)->toDateString())->min() ?? now('Asia/Makassar')->toDateString();
        if ($selected) {
            $today = now($selected->timezone)->toDateString();
        }
        if ($dates && $dates[0] < $today) {
            throw ValidationException::withMessages(['check_in' => 'Tanggal masuk sudah lewat.']);
        }
        $query = Stay::catalog($site)->where('max_guests', '>=', $filters['guests']);
        if ($selected) {
            $query->where('property_id', $selected->id);
        }
        foreach ($filters['amenities'] as $code) {
            $query->whereHas('amenities', fn ($q) => $q->where('code', $code));
        }
        if ($dates) {
            $query->whereDoesntHave('allocations', fn ($q) => $q->where('tenant_id', $site->id)->whereIn('stay_date', $dates))
                ->with(['rates' => fn ($q) => $q->where('tenant_id', $site->id)->whereIn('stay_date', $dates)]);
        }
        $units = $query->get()->map(function ($u) use ($dates, $filters, $site) {
            $nights = Stay::price($u, $dates, $filters['guests'], availabilityChecked: true);
            if ($nights === null) {
                return null;
            }
            $row = $this->card($site, $u, $nights);
            $row['price'] = $row['total_idr'] ?? $row['base_rate_idr'];

            return ! empty($filters['budget']) && $row['price'] > $filters['budget'] ? null : $row;
        })->filter()->sortBy([['max_guests', 'asc'], ['price', 'asc'], ['name', 'asc']])->values();
        if ($r->is('api/*')) {
            return response()->json(['units' => $units, 'currency' => 'IDR']);
        }

        return Inertia::render('Stay', ['site' => $site->only('name', 'slug'), 'units' => $units, 'properties' => $properties, 'filters' => $filters, 'today' => $today, 'options' => Amenity::orderBy('name')->get(['name', 'code'])]);
    }

    public function detail(Request $r, string $slug, string $unit)
    {
        Reservations::expire();
        $site = $this->site($slug);
        $u = Stay::catalog($site)->findOrFail($unit);
        [$filters,$dates] = $this->filters($r);
        $today = now($u->property->timezone)->toDateString();
        $month = CarbonImmutable::parse(($filters['month'] ?? substr($dates[0] ?? $today, 0, 7)).'-01', 'UTC');

        return Inertia::render('Villa', ['site' => $site->only('name', 'slug'), 'villa' => $this->card($site, $u, Stay::price($u, $dates, $filters['guests'])), 'policy' => $u->property->policyVersions->first()->only('house_rules', 'cancellation_terms'), 'filters' => $filters, 'today' => $today, 'month' => $month->format('Y-m'), 'blocked' => Stay::calendar($u, $month->toDateString(), $month->addMonth()->toDateString())->pluck('stay_date')]);
    }

    public function photo(string $slug, string $unit, string $photo)
    {
        $m = Stay::catalog($this->site($slug))->findOrFail($unit)->media()->findOrFail($photo);
        abort_unless(Storage::disk('local')->exists($m->object_key), 404);

        return Storage::disk('local')->response($m->object_key, null, ['Content-Type' => $m->mime_type, 'Cache-Control' => 'no-store', 'X-Content-Type-Options' => 'nosniff']);
    }

    public function quote(Request $r)
    {
        Reservations::expire();
        $r->validate(['slug' => 'required|string|max:80', 'unit_id' => 'required|uuid', 'guests' => 'required|integer']);
        [$filters,$dates] = $this->filters($r, true);
        $site = $this->site($r->slug);

        return DB::transaction(function () use ($r, $site, $dates, $filters) {
            $u = Stay::catalog($site)->lockForUpdate()->findOrFail($r->unit_id);
            if ($dates[0] < now($u->property->timezone)->toDateString()) {
                throw ValidationException::withMessages(['check_in' => 'Tanggal masuk sudah lewat.']);
            }
            $nights = Stay::price($u, $dates, $filters['guests']);
            if (! $nights) {
                return response()->json(['error' => ['code' => 'UNIT_UNAVAILABLE', 'message' => 'Unit tidak tersedia untuk pilihan ini.', 'request_id' => Str::uuid()]], 409);
            }
            $id = (string) Str::uuid();
            $expires = now()->addMinutes(5);
            $total = array_sum(array_column($nights, 'price_idr'));
            DB::table('quotes')->insert(['id' => $id, 'tenant_id' => $site->id, 'property_id' => $u->property_id, 'unit_id' => $u->id, 'check_in' => $filters['check_in'], 'check_out' => $filters['check_out'], 'guests_count' => $filters['guests'], 'policy_id' => $u->property->policyVersions->first()->id, 'nightly_rates' => json_encode($nights), 'total_idr' => $total, 'session_hash' => hash('sha256', $r->session()->getId()), 'created_at' => now(), 'expires_at' => $expires]);

            return response()->json(['quote_id' => $id, 'total_idr' => $total, 'nights' => $nights, 'currency' => 'IDR', 'expires_at' => $expires], 201);
        });
    }
}
