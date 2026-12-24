<?php

namespace App\Providers;

use App\Policies\CatalogPolicy;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        Gate::define('catalog.view', [CatalogPolicy::class, 'view']);
        Gate::define('catalog.edit', [CatalogPolicy::class, 'edit']);
        Gate::define('catalog.administer', [CatalogPolicy::class, 'administer']);
    }
}
