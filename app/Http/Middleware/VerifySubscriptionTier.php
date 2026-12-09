<?php

namespace App\Http\Middleware;

use App\Models\Tenant;
use App\Services\TenantManager;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class VerifySubscriptionTier
{
    /**
     * Handle an incoming request.
     *
     * @param  \Illuminate\Http\Request  $request
     * @param  \Closure  $next
     * @param  string  $requiredTier  ('basic' or 'premium')
     * @return \Symfony\Component\HttpFoundation\Response
     */
    public function handle(Request $request, Closure $next, string $requiredTier): Response
    {
        $tenantManager = app(TenantManager::class);
        $tenant = $request->attributes->get('tenant')
            ?? ($tenantManager->hasTenant() ? Tenant::find($tenantManager->getTenantId()) : null);

        if (!$tenant || $tenant->status === 'suspended') {
            return response()->json([
                'status' => 'error',
                'message' => 'Valid active tenant subscription context is required.',
            ], 403);
        }

        $tier = $tenant->subscription_tier;

        if ($requiredTier === 'basic' && !in_array($tier, ['basic', 'premium'], true)) {
            return response()->json([
                'status' => 'error',
                'message' => 'This action requires a Basic or Premium subscription.',
            ], 403);
        }

        if ($requiredTier === 'premium' && $tier !== 'premium') {
            return response()->json([
                'status' => 'error',
                'message' => 'This action requires a Premium subscription.',
            ], 403);
        }

        return $next($request);
    }
}
