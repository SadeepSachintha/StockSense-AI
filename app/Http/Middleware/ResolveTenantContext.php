<?php

namespace App\Http\Middleware;

use App\Services\TenantManager;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class ResolveTenantContext
{
    protected TenantManager $tenantManager;

    public function __construct(TenantManager $tenantManager)
    {
        $this->tenantManager = $tenantManager;
    }

    /**
     * Handle an incoming request.
     */
    public function handle(Request $request, Closure $next): Response
    {
        // Reset singleton state at the start of every request to prevent cross-request leakage.
        $this->tenantManager->clear();

        $hasSession = $request->hasSession();
        $sessionTenantId = ($hasSession && $request->session()->has('user_id'))
            ? $request->session()->get('tenant_id')
            : null;
        $isAdmin = $hasSession && $request->session()->get('admin_logged_in') === true;

        $providedToken = (string) ($request->bearerToken() ?? $request->header('X-API-Key', ''));
        $apiToken = (string) config('services.api.token', '');
        $adminToken = (string) config('services.api.admin_token', '');

        $hasValidToken = ($apiToken !== '' && $providedToken !== '' && hash_equals($apiToken, $providedToken))
            || ($adminToken !== '' && $providedToken !== '' && hash_equals($adminToken, $providedToken));

        $headerTenantId = $request->header('X-Tenant-ID');
        $tenantId = null;

        if (is_string($sessionTenantId) && $sessionTenantId !== '') {
            if (is_string($headerTenantId) && $headerTenantId !== '' && $headerTenantId !== $sessionTenantId) {
                return response()->json([
                    'status' => 'error',
                    'message' => 'Cross-tenant header mismatch.',
                ], 403);
            }
            $tenantId = $sessionTenantId;
        } elseif ($isAdmin || $hasValidToken) {
            if (is_string($headerTenantId) && $headerTenantId !== '') {
                $tenantId = $headerTenantId;
            }
        }

        if (is_string($tenantId) && $tenantId !== '') {
            $this->tenantManager->setTenantId($tenantId);
        }

        return $next($request);
    }
}
