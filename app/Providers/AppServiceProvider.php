<?php

namespace App\Providers;

use App\Models\SystemSetting;
use App\Models\User;
use App\Services\SqliteMigrationBackup;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Database\Events\MigrationsStarted;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->singleton(SqliteMigrationBackup::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        RateLimiter::for('login', function (Request $request): Limit {
            $email = Str::transliterate(Str::lower($request->string('email')->toString()));

            return Limit::perMinute(5)->by($email.'|'.$request->ip());
        });

        Gate::define('manage-ltia-presentations', fn (User $user): bool => $user->status === 'Active'
            && ($user->hasRole('Administrator') || $user->hasRole('Barangay Secretary'))
        );

        Event::listen(MigrationsStarted::class, function (MigrationsStarted $event): void {
            if (! app()->environment('testing') && $event->method === 'up' && ! ($event->options['pretend'] ?? false)) {
                app(SqliteMigrationBackup::class)->backup();
            }
        });
        if (Schema::hasTable('system_settings')) {
            SystemSetting::setDefaults();
        }

        View::composer('layouts.topbar', function (\Illuminate\View\View $view): void {
            $switchAccountsEnabled = in_array(config('app.env'), ['local', 'testing'], true);
            $switchAccounts = $switchAccountsEnabled
                ? User::query()
                    ->where('status', 'Active')
                    ->whereIn('role', array_keys(config('barangay.roles')))
                    ->orderBy('name')
                    ->get(['id', 'name', 'email', 'role'])
                : collect();

            $view->with(compact('switchAccountsEnabled', 'switchAccounts'));
        });

        View::composer('*', function ($view) {
            $defaultSettings = [
                'name' => config('barangay.defaults.barangay_name'),
                'address' => config('barangay.defaults.barangay_address'),
                'contact' => config('barangay.defaults.barangay_contact'),
                'email' => config('barangay.defaults.barangay_email'),
            ];

            if (Schema::hasTable('system_settings')) {
                $defaultSettings = [
                    'name' => SystemSetting::value('barangay_name', config('barangay.defaults.barangay_name')),
                    'address' => SystemSetting::value('barangay_address', config('barangay.defaults.barangay_address')),
                    'contact' => SystemSetting::value('barangay_contact', config('barangay.defaults.barangay_contact')),
                    'email' => SystemSetting::value('barangay_email', config('barangay.defaults.barangay_email')),
                ];
            }

            $view->with('systemSettings', $defaultSettings);
            $view->with('caseStatuses', config('barangay.statuses'));
            $view->with('roleOptions', array_keys(config('barangay.roles')));
        });
    }
}
