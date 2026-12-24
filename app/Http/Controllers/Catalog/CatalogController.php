<?php

namespace App\Http\Controllers\Catalog;

use App\Domain\Identity\TenantAccess;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

abstract class CatalogController extends Controller
{
    protected function access(Request $request, ?string $ability = null): TenantAccess
    {
        $access = $request->attributes->get(TenantAccess::class);
        if ($ability) {
            Gate::authorize('catalog.'.$ability, $access);
        }

        return $access;
    }

    protected function page(Request $request, TenantAccess $access, string $page, array $props = []): Response
    {
        return Inertia::render($page, [
            'workspace' => [
                'name' => $access->tenant->name,
                'slug' => $access->tenant->slug,
                'role' => $access->membership->role,
                'canView' => $access->readsCatalog(),
                'canEdit' => $access->editsCatalog(),
                'isOwner' => $access->owner(),
                'user' => $request->user()->only('name', 'email'),
            ],
            ...$props,
        ]);
    }
}
