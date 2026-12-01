<?php

namespace App\Providers;

use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->bind(
            \Filament\Auth\Http\Responses\Contracts\LogoutResponse::class,
            \App\Http\Responses\FilamentLogoutResponse::class,
        );
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // Daftarkan observer audit otomatis untuk seluruh model manajemen panel
        foreach (array_keys(\App\Observers\AuditActivityObserver::MODEL_META) as $modelClass) {
            $modelClass::observe(\App\Observers\AuditActivityObserver::class);
        }

        // Berikan akses penuh secara implisit kepada super_admin untuk semua Gate & Policy
        Gate::before(function ($user, $ability) {
            return $user->hasRole('super_admin') ? true : null;
        });

        // 1. Bagikan SchoolSetting ke tampilan publik Blade menggunakan cache singleton
        view()->composer(['pages.*', 'components.layouts.*'], function ($view) {
            try {
                $view->with('schoolSetting', \App\Models\SchoolSetting::current());
            } catch (\Throwable $e) {
                // Abaikan jika tabel belum dimigrasi
            }
        });

        // 2. Paksa penggunaan HTTPS di lingkungan produksi / PaaS
        if (config('app.env') === 'production' || request()->header('x-forwarded-proto') === 'https') {
            URL::forceScheme('https');
        }
    }
}
