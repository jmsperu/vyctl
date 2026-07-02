<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Inertia\Inertia;

class LoginController extends Controller
{
    public function create()
    {
        return Inertia::render('Auth/Login');
    }

    public function store(Request $request)
    {
        $credentials = $request->validate([
            'email' => 'required|email',
            'password' => 'required',
        ]);

        $user = User::where('email', $credentials['email'])->first();

        if (! $user || ! Hash::check($credentials['password'], $user->password)) {
            return back()->withErrors([
                'email' => 'Invalid credentials.',
            ])->onlyInput('email');
        }

        // Check if user has 2FA enabled
        if ($user->hasTwoFactor()) {
            $request->session()->put('2fa:user_id', $user->id);
            $request->session()->put('2fa:remember', $request->boolean('remember'));

            if ($user->hasDuoEnabled()) {
                return redirect()->route('2fa.duo-challenge');
            }

            return redirect()->route('2fa.challenge');
        }

        // No 2FA — normal login
        Auth::login($user, $request->boolean('remember'));
        $request->session()->regenerate();

        // Set active team
        $team = $user->currentTeam();
        if ($team) {
            session(['active_team_id' => $team->id]);
        }

        // Redirect to team's subdomain
        if ($team && !$user->isAdmin()) {
            return redirect()->intended($team->getSubdomainUrl() . '/dashboard');
        }

        return redirect()->intended(route('dashboard'));
    }

    public function destroy(Request $request)
    {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();
        return redirect()->route('welcome');
    }
}
