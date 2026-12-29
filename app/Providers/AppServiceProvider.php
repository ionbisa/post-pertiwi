<?php

namespace App\Providers;

use App\Models\User;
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
        Gate::define('delete-products', fn (User $user) => $user->role === 'master_admin');
        Gate::define('manage-product-catalog', fn (User $user) => $user->role === 'master_admin');
        Gate::define('manage-accounts', fn (User $user) => $user->role === 'master_admin');
        Gate::define('manage-operations', fn (User $user) => in_array($user->role, ['master_admin', 'admin'], true));
    }
}
