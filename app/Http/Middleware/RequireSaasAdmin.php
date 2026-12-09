<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class RequireSaasAdmin
{
    /**
     * Restrict access to authenticated SaaS administrators.
     */
    public function handle(Request $request, Closure $next): Response
    {
        $hasSession = $request->hasSession();
        $isAdminSession = $hasSession && $request->session()->get('admin_logged_in') === true;

        $providedToken = (string) ($request->bearerToken() ?? $request->header('X-API-Key', ''));
        $adminToken = (string) config('services.api.admin_token', '');
        $hasValidAdminToken = $adminToken !== '' && $providedToken !== '' && hash_equals($adminToken, $providedToken);

        if ($isAdminSession || $hasValidAdminToken) {
            return $next($request);
        }

        if ($hasSession && $request->session()->has('user_id')) {
            return response()->json([
                'status' => 'error',
                'message' => 'SaaS administrator privileges required.',
            ], 403);
        }

        return response()->json([
            'status' => 'error',
            'message' => 'SaaS administrator authentication required.',
        ], 401);
    }
}
