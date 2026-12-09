<?php

namespace App\Http\Middleware;

use App\Models\Tenant;
use App\Services\TenantManager;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class RequireTenantContext
{
    /**
     * Ensure an authenticated, active tenant context exists for tenant-scoped routes.
     */
    public function handle(Request $request, Closure $next): Response
    {
        $tenantManager = app(TenantManager::class);

        if (!$tenantManager->hasTenant()) {
            return response()->json([
                'status' => 'error',
                'message' => 'Authentication and valid tenant context required.',
            ], 401);
        }

        $tenant = Tenant::find($tenantManager->getTenantId());

        if (!$tenant) {
            return response()->json([
                'status' => 'error',
                'message' => 'Invalid tenant context.',
            ], 403);
        }

        if ($tenant->status === 'suspended') {
            return response()->json([
                'status' => 'error',
                'message' => 'This tenant account is suspended.',
            ], 403);
        }

        $request->attributes->set('tenant', $tenant);

        return $next($request);
    }
}
