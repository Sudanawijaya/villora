<?php

namespace App\Http\Controllers\Catalog;

use App\Domain\Catalog\CatalogAudit;
use App\Domain\Identity\TenantAccess;
use App\Models\PolicyVersion;
use App\Models\Property;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Response;

class PropertyController extends CatalogController
{
    public function index(Request $request): Response
    {
        $a = $this->access($request, 'view');

        return $this->page($request, $a, 'Properties', [
            'properties' => $a->properties()->withCount('units')->orderBy('name')->paginate(12),
        ]);
    }

    public function show(Request $request, string $tenant, string $property): Response
    {
        $a = $this->access($request, 'view');
        $p = $a->property($property);
        $units = $p->units()->where('tenant_id', $a->tenant->id)->with(['amenities:id,name', 'media' => fn ($q) => $q->orderBy('sort_order')->orderBy('id')])->orderBy('name')->paginate(12);
        $units->through(function ($unit) use ($a) {
            $data = $unit->only(['id', 'name', 'code', 'max_guests', 'base_rate_idr', 'published_at', 'cleaning_status']);
            $data['amenities'] = $unit->amenities->map->only(['id', 'name']);
            $data['image'] = $unit->media->first() ? route('catalog.media.show', [$a->tenant->slug, $unit->id, $unit->media->first()->id], false) : null;

            return $data;
        });

        return $this->page($request, $a, 'Property', [
            'property' => $p,
            'units' => $units,
            'policy' => $p->policyVersions()->where('tenant_id', $a->tenant->id)->where('effective_at', '<=', now())->orderByDesc('version')->first(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $a = $this->access($request, 'administer');
        $data = $this->validateProperty($request, $a);
        $property = DB::transaction(function () use ($a, $data) {
            $p = $a->tenant->properties()->create($data);
            CatalogAudit::record($a, 'property.created', $p);

            return $p;
        });

        return to_route('catalog.properties.show', [$a->tenant->slug, $property->id]);
    }

    public function update(Request $request, string $tenant, string $property): RedirectResponse
    {
        $a = $this->access($request, 'edit');
        $p = $a->property($property);
        $data = $this->validateProperty($request, $a, $p);
        DB::transaction(function () use ($a, $p, $data) {
            $p->update($data);
            CatalogAudit::record($a, 'property.updated', $p);
        });

        return back();
    }

    public function publication(Request $request, string $tenant, string $property): RedirectResponse
    {
        $a = $this->access($request, 'edit');
        $p = $a->property($property);
        $data = $request->validate(['published' => ['required', 'boolean']]);
        DB::transaction(function () use ($a, $p, $data) {
            $locked = Property::whereKey($p->id)->lockForUpdate()->firstOrFail();
            if ($data['published'] && ! $locked->policyVersions()->where('effective_at', '<=', now())->exists()) {
                throw ValidationException::withMessages(['published' => 'Terbitkan kebijakan properti terlebih dahulu.']);
            }
            $locked->update(['publication_status' => $data['published'] ? 'published' : 'draft']);
            CatalogAudit::record($a, 'property.publication', $locked, ['published' => (bool) $data['published']]);
        });

        return back();
    }

    public function policy(Request $request, string $tenant, string $property): RedirectResponse
    {
        $a = $this->access($request, 'edit');
        $p = $a->property($property);
        $data = $request->validate([
            'cancellation_terms' => ['required', 'string', 'max:3000'],
            'house_rules' => ['required', 'string', 'max:3000'],
        ]);
        DB::transaction(function () use ($a, $p, $data) {
            $locked = Property::whereKey($p->id)->lockForUpdate()->firstOrFail();
            $version = (int) $locked->policyVersions()->max('version') + 1;
            $policy = PolicyVersion::create([...$data, 'tenant_id' => $a->tenant->id, 'property_id' => $p->id, 'version' => $version, 'effective_at' => now()]);
            CatalogAudit::record($a, 'policy.published', $policy, ['version' => $version]);
        });

        return back();
    }

    private function validateProperty(Request $request, TenantAccess $access, ?Property $property = null): array
    {
        return $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'slug' => ['required', 'string', 'max:80', 'regex:/^[a-z0-9]+(?:-[a-z0-9]+)*$/', Rule::unique('properties')->where('tenant_id', $access->tenant->id)->ignore($property?->id)],
            'address' => ['required', 'string', 'max:500'],
            'timezone' => ['required', 'timezone', 'max:80'],
            'check_in_time' => ['required', 'date_format:H:i'],
            'check_out_time' => ['required', 'date_format:H:i'],
        ]);
    }
}
