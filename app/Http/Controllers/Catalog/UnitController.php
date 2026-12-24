<?php

namespace App\Http\Controllers\Catalog;

use App\Domain\Catalog\CatalogAudit;
use App\Domain\Identity\TenantAccess;
use App\Models\Amenity;
use App\Models\Media;
use App\Models\Property;
use App\Models\Rate;
use App\Models\Unit;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class UnitController extends CatalogController
{
    public function create(Request $request, string $tenant, string $property): Response
    {
        $a = $this->access($request, 'edit');
        $p = $a->property($property);

        return $this->page($request, $a, 'Unit', ['property' => $p, 'unit' => null, 'amenities' => Amenity::orderBy('name')->get(), 'today' => now($p->timezone)->toDateString()]);
    }

    public function show(Request $request, string $tenant, string $unit): Response
    {
        $a = $this->access($request, 'view');
        $u = $a->unit($unit);
        $p = $a->property($u->property_id);

        return $this->page($request, $a, 'Unit', [
            'property' => $p,
            'unit' => [
                ...$u->toArray(),
                'amenity_ids' => $u->amenities()->pluck('amenities.id'),
                'media' => $u->media()->orderBy('sort_order')->orderBy('id')->get()->map(fn ($m) => [
                    'id' => $m->id, 'alt' => $m->alt,
                    'url' => route('catalog.media.show', [$tenant, $u->id, $m->id], false),
                ]),
                'blocks' => $a->editsCatalog() ? DB::table('blocks')->where('tenant_id', $a->tenant->id)->where('unit_id', $u->id)->whereNull('released_at')->orderBy('start_date')->get(['id', 'start_date', 'end_date', 'reason']) : [],
                'rates' => $u->rates()->where('tenant_id', $a->tenant->id)->orderBy('stay_date')->paginate(20),
            ],
            'amenities' => Amenity::orderBy('name')->get(),
            'today' => now($p->timezone)->toDateString(),
        ]);
    }

    public function store(Request $request, string $tenant, string $property): RedirectResponse
    {
        $a = $this->access($request, 'edit');
        $p = $a->property($property);
        $data = $this->validateUnit($request, $p);
        $u = DB::transaction(function () use ($a, $p, $data) {
            $unit = Unit::create([...$data['fields'], 'tenant_id' => $a->tenant->id, 'property_id' => $p->id]);
            $this->syncAmenities($a, $unit, $data['amenities']);
            CatalogAudit::record($a, 'unit.created', $unit);

            return $unit;
        });

        return to_route('catalog.units.show', [$tenant, $u->id]);
    }

    public function update(Request $request, string $tenant, string $unit): RedirectResponse
    {
        $a = $this->access($request, 'edit');
        $u = $a->unit($unit);
        $data = $this->validateUnit($request, $a->property($u->property_id), $u);
        DB::transaction(function () use ($a, $u, $data) {
            $locked = Unit::whereKey($u->id)->lockForUpdate()->firstOrFail();
            $locked->update($data['fields']);
            $this->syncAmenities($a, $locked, $data['amenities']);
            CatalogAudit::record($a, 'unit.updated', $locked);
        });

        return back();
    }

    public function publication(Request $request, string $tenant, string $unit): RedirectResponse
    {
        $a = $this->access($request, 'edit');
        $u = $a->unit($unit);
        $data = $request->validate(['published' => ['required', 'boolean']]);
        DB::transaction(function () use ($a, $u, $data) {
            $p = Property::whereKey($u->property_id)->lockForUpdate()->firstOrFail();
            $locked = Unit::whereKey($u->id)->lockForUpdate()->firstOrFail();
            if ($data['published'] && ($p->publication_status !== 'published' || ! $p->policyVersions()->where('effective_at', '<=', now())->exists())) {
                throw ValidationException::withMessages(['published' => 'Properti dan kebijakan harus terbit sebelum unit.']);
            }
            $locked->update(['published_at' => $data['published'] ? ($locked->published_at ?? now()) : null]);
            CatalogAudit::record($a, 'unit.publication', $locked, ['published' => (bool) $data['published']]);
        });

        return back();
    }

    public function rate(Request $request, string $tenant, string $unit): RedirectResponse
    {
        $a = $this->access($request, 'edit');
        $u = $a->unit($unit);
        $data = $request->validate(['stay_date' => ['required', 'date_format:Y-m-d'], 'amount_idr' => ['required', 'integer', 'min:1', 'max:100000000000']]);
        DB::transaction(function () use ($a, $u, $data) {
            Unit::whereKey($u->id)->lockForUpdate()->firstOrFail();
            $rate = Rate::updateOrCreate(['tenant_id' => $a->tenant->id, 'unit_id' => $u->id, 'stay_date' => $data['stay_date']], ['amount_idr' => $data['amount_idr']]);
            CatalogAudit::record($a, 'rate.saved', $rate, ['amount_idr' => (int) $data['amount_idr'], 'stay_date' => $data['stay_date']]);
        });

        return back();
    }

    public function removeRate(Request $request, string $tenant, string $unit, string $rate): RedirectResponse
    {
        $a = $this->access($request, 'edit');
        $u = $a->unit($unit);
        DB::transaction(function () use ($a, $u, $rate) {
            Unit::whereKey($u->id)->lockForUpdate()->firstOrFail();
            $r = Rate::where('tenant_id', $a->tenant->id)->where('unit_id', $u->id)->whereKey($rate)->firstOrFail();
            CatalogAudit::record($a, 'rate.removed', $r, ['stay_date' => $r->stay_date]);
            $r->delete();
        });

        return back();
    }

    public function upload(Request $request, string $tenant, string $unit): RedirectResponse
    {
        $a = $this->access($request, 'edit');
        $u = $a->unit($unit);
        $data = $request->validate([
            'photo' => ['required', 'image', 'mimes:jpg,jpeg,png,webp', 'max:5120', 'dimensions:max_width=6000,max_height=6000'],
            'alt' => ['required', 'string', 'max:180'],
        ]);
        $file = $data['photo'];
        $key = $file->store('catalog/'.$a->tenant->id.'/'.$u->id, 'local');
        if ($key === false) {
            throw ValidationException::withMessages(['photo' => 'Foto gagal disimpan.']);
        }
        try {
            DB::transaction(function () use ($a, $u, $file, $key, $data) {
                Unit::whereKey($u->id)->lockForUpdate()->firstOrFail();
                if ($u->media()->count() >= 12) {
                    throw ValidationException::withMessages(['photo' => 'Maksimal 12 foto per unit.']);
                }
                $m = Media::create(['tenant_id' => $a->tenant->id, 'unit_id' => $u->id, 'object_key' => $key, 'alt' => $data['alt'], 'mime_type' => $file->getMimeType(), 'sort_order' => (int) $u->media()->max('sort_order') + 1]);
                CatalogAudit::record($a, 'media.uploaded', $m);
            });
        } catch (\Throwable $e) {
            Storage::disk('local')->delete($key);
            throw $e;
        }

        return back();
    }

    public function media(Request $request, string $tenant, string $unit, string $media): StreamedResponse
    {
        $a = $this->access($request, 'view');
        $u = $a->unit($unit);
        $m = $u->media()->where('tenant_id', $a->tenant->id)->whereKey($media)->firstOrFail();
        abort_unless(Storage::disk('local')->exists($m->object_key), 404);

        return Storage::disk('local')->response($m->object_key, null, ['Content-Type' => $m->mime_type, 'Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff']);
    }

    public function removePhoto(Request $request, string $tenant, string $unit, string $media): RedirectResponse
    {
        $a = $this->access($request, 'edit');
        $u = $a->unit($unit);
        $key = DB::transaction(function () use ($a, $u, $media) {
            Unit::whereKey($u->id)->lockForUpdate()->firstOrFail();
            $m = $u->media()->where('tenant_id', $a->tenant->id)->whereKey($media)->firstOrFail();
            CatalogAudit::record($a, 'media.removed', $m);
            $m->delete();

            return $m->object_key;
        });
        Storage::disk('local')->delete($key);

        return back();
    }

    private function validateUnit(Request $request, Property $property, ?Unit $unit = null): array
    {
        $data = $request->validate([
            'code' => ['required', 'string', 'max:30', 'regex:/^[A-Z0-9_-]+$/', Rule::unique('units')->where('property_id', $property->id)->ignore($unit?->id)],
            'name' => ['required', 'string', 'max:120'],
            'description' => ['nullable', 'string', 'max:3000'],
            'max_guests' => ['required', 'integer', 'between:1,50'],
            'base_rate_idr' => ['required', 'integer', 'min:1', 'max:100000000000'],
            'active_from' => ['required', 'date_format:Y-m-d'],
            'active_until' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:active_from'],
            'amenity_ids' => ['present', 'array', 'max:50'],
            'amenity_ids.*' => ['uuid', 'distinct', Rule::exists('amenities', 'id')],
        ]);
        $amenities = $data['amenity_ids'];
        unset($data['amenity_ids']);

        return ['fields' => $data, 'amenities' => $amenities];
    }

    private function syncAmenities(TenantAccess $a, Unit $u, array $ids): void
    {
        $u->amenities()->syncWithPivotValues($ids, ['tenant_id' => $a->tenant->id]);
    }
}
