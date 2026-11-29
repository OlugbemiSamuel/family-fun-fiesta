<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureAdmin
{
    public function handle(Request $request, Closure $next): Response
    {
        $adminEmail = strtolower(trim((string) config('services.admin.email')));
        $user = $request->user();

        abort_unless(
            $adminEmail !== ''
                && $user
                && $user->email_verified_at !== null
                && hash_equals($adminEmail, strtolower((string) $user->email)),
            403
        );

        return $next($request);
    }
}
