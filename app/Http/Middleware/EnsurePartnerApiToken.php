<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsurePartnerApiToken
{
    /**
     * Allow server-to-server access with either a bearer token or X-API-Key.
     * Multiple comma-separated keys are accepted to make rotation easier.
     */
    public function handle(Request $request, Closure $next): Response
    {
        $configuredKeys = collect(explode(',', (string) config('services.partner.api_key')))
            ->map(fn (string $key) => trim($key))
            ->filter()
            ->values();

        // Also accept the dedicated payments tracking key (PAYMENTS_TRACKING_KEY)
        // as a bearer token for the /api/v1/payments/track endpoint.
        $trackingKey = (string) config('services.payments.tracking_key');
        if ($trackingKey !== '') {
            $configuredKeys = $configuredKeys->push($trackingKey);
        }

        $providedKey = $request->bearerToken() ?: $request->header('X-API-Key');

        $authorized = $configuredKeys->isNotEmpty()
            && is_string($providedKey)
            && $configuredKeys->contains(fn (string $key) => hash_equals($key, $providedKey));

        if (! $authorized) {
            return response()->json([
                'success' => false,
                'message' => 'Unauthorized.',
            ], 401);
        }

        $allowedIps = collect(explode(',', (string) config('services.partner.allowed_ips')))
            ->map(fn (string $ip) => trim($ip))
            ->filter()
            ->values();

        if ($allowedIps->isNotEmpty() && ! $allowedIps->contains($request->ip())) {
            return response()->json([
                'success' => false,
                'message' => 'Forbidden.',
            ], 403);
        }

        return $next($request);
    }
}
