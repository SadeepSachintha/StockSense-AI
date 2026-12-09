<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class VerifyApiCsrf
{
    /**
     * Enforce CSRF token verification on state-changing session-authenticated API calls.
     */
    public function handle(Request $request, Closure $next): Response
    {
        if (app()->runningUnitTests() || in_array($request->method(), ['GET', 'HEAD', 'OPTIONS'], true)) {
            return $next($request);
        }

        $providedToken = (string) ($request->bearerToken() ?? $request->header('X-API-Key', ''));
        $apiToken = (string) config('services.api.token', '');
        $adminToken = (string) config('services.api.admin_token', '');

        if (($apiToken !== '' && $providedToken !== '' && hash_equals($apiToken, $providedToken))
            || ($adminToken !== '' && $providedToken !== '' && hash_equals($adminToken, $providedToken))) {
            return $next($request);
        }

        if ($request->hasSession() && ($request->session()->has('user_id') || $request->session()->get('admin_logged_in') === true)) {
            $sessionToken = (string) $request->session()->token();
            $headerToken = (string) ($request->header('X-CSRF-TOKEN') ?: $request->input('_token', ''));

            if ($sessionToken === '' || $headerToken === '' || !hash_equals($sessionToken, $headerToken)) {
                return response()->json([
                    'status' => 'error',
                    'message' => 'CSRF token mismatch.',
                ], 419);
            }
        }

        return $next($request);
    }
}
