<?php

namespace App\Providers;

use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Gate;
use App\Models\Currency;
use App\Models\User;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Facades\View;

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
        Schema::defaultStringLength(191);

        if (config('app.env') === 'production') {
            URL::forceScheme('https');
        }

        Gate::define('manage-inventory', function (User $user) {
            if ($user->role === 'admin') {
                return true;
            }
            if ($user->role === 'manager') {
                return $user->tenant?->roleCan('manager', 'manage_inventory') ?? true;
            }
            return false;
        });

        Gate::define('manage-settings', function (User $user) {
            return $user->role === 'admin';
        });

        Gate::define('manage-users', function (User $user) {
            if (in_array($user->role, ['superadmin', 'admin'], true)) {
                return true;
            }
            if ($user->role === 'manager') {
                return $user->tenant?->roleCan('manager', 'manage_users') ?? true;
            }
            return false;
        });

        Gate::define('view-reports', function (User $user) {
            if (in_array($user->role, ['admin', 'accountant'], true)) {
                return true;
            }
            if ($user->role === 'manager') {
                return $user->tenant?->roleCan('manager', 'view_operational_reports') ?? true;
            }
            return false;
        });

        Gate::define('view-financials', function (User $user) {
            if (in_array($user->role, ['admin', 'accountant'], true)) {
                return true;
            }
            if ($user->role === 'manager') {
                return $user->tenant?->roleCan('manager', 'view_financial_statements') ?? false;
            }
            return false;
        });

        Gate::define('delete-financial-records', function (User $user) {
            if ($user->role === 'admin') {
                return true;
            }
            if ($user->role === 'manager') {
                return $user->tenant?->roleCan('manager', 'delete_sales_expenses') ?? false;
            }
            return false;
        });

        Gate::define('manage-saas', function (User $user) {
            return $user->role === 'superadmin';
        });

        View::composer('*', function ($view) {
            if (!array_key_exists('baseCurrency', $view->getData()) && auth()->check()) {
                $view->with('baseCurrency', Currency::activeForTenant());
            }
        });
    }
}
