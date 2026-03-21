<?php

namespace App\Http\Controllers;

use App\Models\ApiToken;
use Illuminate\Http\Request;
use Inertia\Inertia;

class ApiTokenController extends Controller
{
    public function index()
    {
        $tokens = ApiToken::where('user_id', auth()->id())
            ->orderByDesc('created_at')
            ->get()
            ->map(fn ($token) => [
                'id' => $token->id,
                'name' => $token->name,
                'abilities' => $token->abilities ?? ['*'],
                'last_used_at' => $token->last_used_at?->toIso8601String(),
                'expires_at' => $token->expires_at?->toIso8601String(),
                'created_at' => $token->created_at->toIso8601String(),
            ]);

        return Inertia::render('Account/ApiTokens', [
            'tokens' => $tokens,
            'appUrl' => config('app.url'),
        ]);
    }

    public function store(Request $request)
    {
        $request->validate([
            'name' => 'required|string|max:255',
            'abilities' => 'nullable|array',
            'abilities.*' => 'string',
            'expires_in' => 'nullable|string|in:never,30,90,365',
        ]);

        $plainToken = ApiToken::generateToken();

        $expiresAt = null;
        if ($request->expires_in && $request->expires_in !== 'never') {
            $expiresAt = now()->addDays((int) $request->expires_in);
        }

        $abilities = $request->abilities;
        if (empty($abilities)) {
            $abilities = ['*'];
        }

        ApiToken::create([
            'user_id' => auth()->id(),
            'name' => $request->name,
            'token' => hash('sha256', $plainToken),
            'abilities' => $abilities,
            'expires_at' => $expiresAt,
        ]);

        return back()->with('flash', [
            'type' => 'success',
            'message' => 'API token created successfully.',
            'token' => $plainToken,
        ]);
    }

    public function destroy(int $id)
    {
        $token = ApiToken::where('id', $id)
            ->where('user_id', auth()->id())
            ->firstOrFail();

        $token->delete();

        return back()->with('flash', [
            'type' => 'success',
            'message' => 'API token revoked.',
        ]);
    }
}
