<?php

namespace App\Providers;

use App\Contracts\Olt\SnmpClientInterface;
use App\Contracts\Olt\SshClientInterface;
use App\Contracts\Olt\TelnetClientInterface;
use App\Models\Odp;
use App\Observers\OdpObserver;
use App\Services\Olt\Profiles\OltProfileRegistry;
use App\Services\Olt\Transports\SnmpClient;
use App\Services\Olt\Transports\SshClient;
use App\Services\Olt\Transports\TelnetClient;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->bind(SnmpClientInterface::class, SnmpClient::class);
        $this->app->bind(TelnetClientInterface::class, TelnetClient::class);
        $this->app->bind(SshClientInterface::class, SshClient::class);
        $this->app->singleton(OltProfileRegistry::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // Route model binding for ODP
        \Illuminate\Support\Facades\Route::bind('odp', function ($value) {
            return \App\Models\Odp::findOrFail($value);
        });

        // Route model binding for OLT
        \Illuminate\Support\Facades\Route::bind('olt', function ($value) {
            return \App\Models\Olt::findOrFail($value);
        });

        // Route model binding for ONU
        \Illuminate\Support\Facades\Route::bind('onu', function ($value) {
            return \App\Models\Onu::findOrFail($value);
        });

        // Route model binding for VLAN
        \Illuminate\Support\Facades\Route::bind('vlan', function ($value) {
            return \App\Models\VlanDatabase::findOrFail($value);
        });

        // Route model binding for SpeedProfile
        \Illuminate\Support\Facades\Route::bind('speedProfile', function ($value) {
            return \App\Models\SpeedProfile::findOrFail($value);
        });

        // Register ODP Observer
        Odp::observe(OdpObserver::class);
    }
}
