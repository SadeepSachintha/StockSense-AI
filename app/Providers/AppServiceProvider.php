<?php

namespace App\Providers;

use App\Services\TenantManager;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Queue\Events\JobProcessing;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->singleton(TenantManager::class, function ($app) {
            return new TenantManager();
        });
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        RateLimiter::for('login', function (Request $request) {
            $username = strtolower((string) $request->input('username', ''));
            return Limit::perMinute(5)->by($username . '|' . $request->ip());
        });

        RateLimiter::for('api', function (Request $request) {
            $tenantId = app(TenantManager::class)->getTenantId() ?? 'anon';
            return Limit::perMinute(60)->by($tenantId . '|' . $request->ip());
        });

        RateLimiter::for('forecast', function (Request $request) {
            $tenantId = app(TenantManager::class)->getTenantId() ?? 'anon';
            return Limit::perMinute(15)->by($tenantId . '|' . $request->ip());
        });

        // Propagate and tear down tenant context across queued background jobs.
        Queue::createPayloadUsing(function () {
            $tenantId = app(TenantManager::class)->getTenantId();
            return $tenantId ? ['tenant_id' => $tenantId] : [];
        });

        Queue::before(function (JobProcessing $event) {
            $tenantManager = app(TenantManager::class);
            $tenantManager->clear();

            $payload = $event->job->payload();
            $tenantId = $payload['tenant_id'] ?? null;
            if (is_string($tenantId) && $tenantId !== '') {
                $tenantManager->setTenantId($tenantId);
            }
        });

        Queue::after(function () {
            app(TenantManager::class)->clear();
        });

        Queue::failing(function () {
            app(TenantManager::class)->clear();
        });
    }
}
