<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureMobileSyncApiKey
{
    /**
     * Enforce optional X-API-KEY header when MOBILE_SYNC_API_KEY is configured.
     */
    public function handle(Request $request, Closure $next): Response
    {
        $expectedKey = (string) config('services.mobile_sync.api_key', '');

        if ($expectedKey !== '') {
            $providedKey = (string) $request->header('X-API-KEY', '');

            if (!hash_equals($expectedKey, $providedKey)) {
                return response()->json([
                    'success' => false,
                    'message' => 'Unauthorized.',
                ], 401);
            }
        }

        return $next($request);
    }
}
