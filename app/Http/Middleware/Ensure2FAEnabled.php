<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class Ensure2FAEnabled
{
    /**
     * Redirect users without 2FA to the security setup page.
     * Admins are exempt (they manage their own security policy).
     */
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (!$user) {
            return $next($request);
        }

        // Admin exemption — they can choose to enable/disable
        if ($user->isAdmin()) {
            return $next($request);
        }

        // Already has 2FA confirmed
        if ($user->hasTwoFactor()) {
            return $next($request);
        }

        // Allow access to the security setup page itself (and its POST routes)
        if ($request->routeIs('account.security*')) {
            return $next($request);
        }

        // Allow logout
        if ($request->routeIs('logout')) {
            return $next($request);
        }

        return redirect()->route('account.security')
            ->with('error', 'Please set up two-factor authentication to secure your account.');
    }
}
