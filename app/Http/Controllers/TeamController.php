<?php

namespace App\Http\Controllers;

use App\Models\Team;
use App\Models\User;
use Illuminate\Http\Request;
use Inertia\Inertia;

class TeamController extends Controller
{
    public function index()
    {
        $user = auth()->user();
        $teams = $user->isAdmin()
            ? Team::withCount('members', 'nodes')->get()
            : $user->teams()->withCount('members', 'nodes')->get();

        return Inertia::render('Teams/Index', [
            'teams' => $teams->map(fn (Team $team) => [
                'id' => $team->id,
                'name' => $team->name,
                'slug' => $team->slug,
                'owner_id' => $team->owner_id,
                'max_nodes' => $team->max_nodes,
                'members_count' => $team->members_count,
                'nodes_count' => $team->nodes_count,
                'is_active' => $team->id === (int) session('active_team_id'),
                'role' => $user->isAdmin() ? 'admin' : $team->pivot->role,
            ]),
            'isAdmin' => $user->isAdmin(),
        ]);
    }

    public function create()
    {
        return Inertia::render('Teams/Create');
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'name' => 'required|string|max:255',
        ]);

        $user = auth()->user();

        $team = Team::create([
            'name' => $validated['name'],
            'slug' => Team::generateSlug($validated['name']),
            'owner_id' => $user->id,
        ]);

        $team->members()->attach($user->id, ['role' => 'owner']);

        session(['active_team_id' => $team->id]);

        return redirect()->route('teams.index')->with('success', "Team '{$team->name}' created.");
    }

    public function edit(Team $team)
    {
        $this->authorizeTeam($team, 'owner');

        return Inertia::render('Teams/Edit', [
            'team' => $team->only('id', 'name', 'slug', 'max_nodes'),
        ]);
    }

    public function update(Request $request, Team $team)
    {
        $this->authorizeTeam($team, 'owner');

        $validated = $request->validate([
            'name' => 'required|string|max:255',
        ]);

        $team->update($validated);

        return redirect()->route('teams.index')->with('success', "Team '{$team->name}' updated.");
    }

    public function destroy(Team $team)
    {
        $this->authorizeTeam($team, 'owner');

        $name = $team->name;
        $team->delete();

        // Switch to another team
        $user = auth()->user();
        $nextTeam = $user->teams()->first();
        session(['active_team_id' => $nextTeam?->id]);

        return redirect()->route('teams.index')->with('success', "Team '{$name}' deleted.");
    }

    public function switchTeam(Team $team)
    {
        $user = auth()->user();
        if (!$user->isAdmin() && !$team->hasMember($user)) {
            abort(403);
        }

        session(['active_team_id' => $team->id]);

        // Reset active node to first node in this team
        $firstNode = $team->nodes()->first();
        session(['active_node_id' => $firstNode?->id]);

        return back()->with('success', "Switched to '{$team->name}'.");
    }

    public function members(Team $team)
    {
        $user = auth()->user();
        if (!$user->isAdmin() && !$team->hasMember($user)) {
            abort(403);
        }

        $members = $team->members()->get()->map(fn (User $member) => [
            'id' => $member->id,
            'name' => $member->name,
            'email' => $member->email,
            'role' => $member->pivot->role,
        ]);

        return Inertia::render('Teams/Members', [
            'team' => $team->only('id', 'name', 'slug'),
            'members' => $members,
            'canManage' => $user->isAdmin() || $team->canManageMembers($user),
        ]);
    }

    public function addMember(Request $request, Team $team)
    {
        $this->authorizeTeam($team, 'admin');

        $validated = $request->validate([
            'email' => 'required|email|exists:users,email',
            'role' => 'required|in:admin,operator,readonly',
        ]);

        $member = User::where('email', $validated['email'])->first();

        if ($team->hasMember($member)) {
            return back()->with('error', 'User is already a member of this team.');
        }

        $team->members()->attach($member->id, ['role' => $validated['role']]);

        return back()->with('success', "{$member->name} added to the team.");
    }

    public function updateMember(Request $request, Team $team, User $user)
    {
        $this->authorizeTeam($team, 'admin');

        $validated = $request->validate([
            'role' => 'required|in:admin,operator,readonly',
        ]);

        // Cannot change owner's role
        if ($team->isOwner($user)) {
            return back()->with('error', 'Cannot change the team owner\'s role.');
        }

        $team->members()->updateExistingPivot($user->id, ['role' => $validated['role']]);

        return back()->with('success', "{$user->name}'s role updated.");
    }

    public function removeMember(Team $team, User $user)
    {
        $this->authorizeTeam($team, 'admin');

        if ($team->isOwner($user)) {
            return back()->with('error', 'Cannot remove the team owner.');
        }

        $team->members()->detach($user->id);

        return back()->with('success', "{$user->name} removed from the team.");
    }

    private function authorizeTeam(Team $team, string $minRole = 'admin'): void
    {
        $user = auth()->user();
        if ($user->isAdmin()) return;

        if ($minRole === 'owner' && !$team->isOwner($user)) {
            abort(403, 'Only the team owner can perform this action.');
        }

        if (!$team->canManageMembers($user)) {
            abort(403, 'You do not have permission to manage this team.');
        }
    }
}
