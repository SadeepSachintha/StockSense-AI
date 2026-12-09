<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class RequireTenantRole
{
    /**
     * Enforce operator role membership for tenant-scoped actions.
     */
    public function handle(Request $request, Closure $next, string ...$roles): Response
    {
        $hasSession = $request->hasSession();

        if ($hasSession && $request->session()->get('admin_logged_in') === true) {
            return $next($request);
        }

        $providedToken = (string) ($request->bearerToken() ?? $request->header('X-API-Key', ''));
        $apiToken = (string) config('services.api.token', '');
        $adminToken = (string) config('services.api.admin_token', '');

        if (($apiToken !== '' && $providedToken !== '' && hash_equals($apiToken, $providedToken))
            || ($adminToken !== '' && $providedToken !== '' && hash_equals($adminToken, $providedToken))) {
            return $next($request);
        }

        $userRole = $hasSession ? $request->session()->get('user_role') : null;

        if (!is_string($userRole) || !in_array($userRole, $roles, true)) {
            return response()->json([
                'status' => 'error',
                'message' => 'Insufficient role permissions for this action.',
            ], 403);
        }

        return $next($request);
    }
}
