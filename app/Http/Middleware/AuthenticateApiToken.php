<?php

namespace App\Http\Middleware;

use App\Models\ApiToken;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class AuthenticateApiToken
{
    public function handle(Request $request, Closure $next, ?string ...$abilities): Response
    {
        $token = $request->bearerToken();
        if (!$token) {
            return response()->json(['error' => 'API token required'], 401);
        }

        $hashedToken = hash('sha256', $token);
        $apiToken = ApiToken::where('token', $hashedToken)->first();

        if (!$apiToken || $apiToken->isExpired()) {
            return response()->json(['error' => 'Invalid or expired token'], 401);
        }

        // Check abilities if specified on the route
        if (!empty($abilities)) {
            $tokenAbilities = $apiToken->abilities ?? ['*'];
            if (!in_array('*', $tokenAbilities)) {
                foreach ($abilities as $ability) {
                    if (!in_array($ability, $tokenAbilities)) {
                        return response()->json(['error' => 'Token lacks required ability: ' . $ability], 403);
                    }
                }
            }
        }

        $apiToken->update(['last_used_at' => now()]);

        // Set the authenticated user
        Auth::login($apiToken->user);
        $request->attributes->set('api_token', $apiToken);

        return $next($request);
    }
}
