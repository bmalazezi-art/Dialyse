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
        // Abilities are shared to React as auth.can (HandleInertiaRequests) – keep both in sync.
        Gate::define('view-roster', fn (User $user) => $user->isAdmin() || $user->isDoctor());
        Gate::define('manage-roster', fn (User $user) => $user->isAdmin());
        Gate::define('manage-master-data', fn (User $user) => $user->isAdmin());
        Gate::define('decide-requests', fn (User $user) => $user->isAdmin());
        Gate::define('submit-requests', fn (User $user) => $user->isStaff() && $user->employee !== null);
    }
}
