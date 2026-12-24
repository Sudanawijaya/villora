<?php

namespace App\Http\Middleware;

use App\Domain\Identity\TenantAccess;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class ResolveTenant
{
    public function handle(Request $request, Closure $next): Response
    {
        $request->attributes->set(TenantAccess::class, TenantAccess::resolve($request->user(), $request->route('tenant')));

        return $next($request);
    }
}
