<?php

namespace App\Http\Controllers\Catalog;

use App\Models\Membership;
use App\Models\Unit;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class WorkspaceController extends CatalogController
{
    public function chooser(Request $request): Response
    {
        $businesses = Membership::query()->where('user_id', $request->user()->id)
            ->where('status', 'active')->whereHas('tenant', fn ($q) => $q->where('status', 'active'))
            ->with('tenant:id,name,slug')->get()->map(fn ($m) => [
                'name' => $m->tenant->name, 'slug' => $m->tenant->slug, 'role' => $m->role,
            ]);

        return Inertia::render('Dashboard', ['user' => $request->user()->only('name', 'email'), 'businesses' => $businesses]);
    }

    public function home(Request $request): Response
    {
        $a = $this->access($request);
        $properties = [];
        $counts = null;
        if ($a->readsCatalog()) {
            $query = $a->properties();
            $properties = (clone $query)->withCount(['units', 'units as published_units_count' => fn ($q) => $q->whereNotNull('published_at')])->orderBy('name')->limit(6)->get();
            $units = Unit::where('tenant_id', $a->tenant->id)->whereIn('property_id', (clone $query)->select('id'));
            $counts = [
                'properties' => $query->count(),
                'units' => (clone $units)->count(),
                'published' => (clone $units)->whereNotNull('published_at')
                    ->whereHas('property', fn ($q) => $q->where('publication_status', 'published'))->count(),
            ];
        }

        return $this->page($request, $a, 'Workspace', compact('properties', 'counts'));
    }
}
