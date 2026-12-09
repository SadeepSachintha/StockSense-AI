<?php

use App\Http\Middleware\RequireSaasAdmin;
use App\Http\Middleware\RequireTenantContext;
use App\Http\Middleware\RequireTenantRole;
use App\Http\Middleware\ResolveTenantContext;
use App\Http\Middleware\SecurityHeaders;
use App\Http\Middleware\VerifyApiCsrf;
use App\Http\Middleware\VerifySubscriptionTier;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Session\Middleware\StartSession;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->append(SecurityHeaders::class);

        $middleware->web(append: [
            ResolveTenantContext::class,
        ]);

        $middleware->api(
            prepend: [
                EncryptCookies::class,
                AddQueuedCookiesToResponse::class,
                StartSession::class,
            ],
            append: [
                VerifyApiCsrf::class,
                ResolveTenantContext::class,
            ],
        );

        $middleware->alias([
            'tier' => VerifySubscriptionTier::class,
            'tenant.auth' => RequireTenantContext::class,
            'tenant.role' => RequireTenantRole::class,
            'saas.admin' => RequireSaasAdmin::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        //
    })->create();
