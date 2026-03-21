<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\Team;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Auth\Events\Registered;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Inertia\Inertia;

class RegisterController extends Controller
{
    public function create()
    {
        if (! config('app.registration_enabled')) {
            abort(404);
        }

        return Inertia::render('Auth/Register', [
            'trialDays' => (int) config('app.trial_duration_days', 14),
            'maxNodes' => (int) config('app.trial_max_nodes', 2),
        ]);
    }

    public function store(Request $request)
    {
        if (! config('app.registration_enabled')) {
            abort(404);
        }

        $request->validate([
            'name' => 'required|string|max:255',
            'email' => 'required|email|max:255|unique:users',
            'password' => 'required|string|min:8|confirmed',
        ]);

        $trialDays = (int) config('app.trial_duration_days', 14);
        $maxNodes = (int) config('app.trial_max_nodes', 2);

        $user = new User();
        $user->name = $request->name;
        $user->slug = User::generateSlug($request->name);
        $user->email = $request->email;
        $user->password = Hash::make($request->password);
        $user->role = 'operator'; // trial users can manage their own routers
        $user->trial_expires_at = now()->addDays($trialDays);
        $user->max_nodes = $maxNodes;
        $user->save();

        // Create a personal team for the new user
        $team = Team::create([
            'name' => $user->name . "'s Team",
            'slug' => Team::generateSlug($user->name),
            'owner_id' => $user->id,
            'max_nodes' => $maxNodes,
        ]);
        $team->members()->attach($user->id, ['role' => 'owner']);

        event(new Registered($user));

        Auth::login($user);
        $request->session()->regenerate();

        return redirect()->route('verification.notice');
    }
}
