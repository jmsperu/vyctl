<?php

namespace App\Http\Middleware;

use App\Models\ChangeRequest;
use App\Models\Node;
use App\Models\Team;
use Illuminate\Http\Request;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    protected $rootView = 'app';

    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    public function share(Request $request): array
    {
        return [
            ...parent::share($request),
            'auth' => fn () => $request->user() ? [
                'user' => array_merge(
                    $request->user()->only('id', 'name', 'email', 'is_admin', 'role'),
                    ['slug' => $request->user()->slug]
                ),
            ] : null,
            'activeNode' => fn () => $this->getActiveNode($request),
            'activeTeam' => fn () => $this->getActiveTeam($request),
            'nodes' => fn () => $request->user()
                ? $this->getTeamNodes($request)
                : collect(),
            'teams' => fn () => $request->user()
                ? $this->getUserTeams($request)
                : collect(),
            'pendingChangeRequests' => fn () => $request->user() ? ChangeRequest::pending()->count() : 0,
            'flash' => fn () => array_merge(
                [
                    'success' => $request->session()->get('success'),
                    'error' => $request->session()->get('error'),
                ],
                $request->session()->get('flash', []),
            ),
            'rootDomain' => config('app.root_domain', 'vyctl.com'),
        ];
    }

    private function getActiveTeam(Request $request): ?array
    {
        $user = $request->user();
        if (!$user) return null;

        $team = $user->currentTeam();
        if ($team) {
            $request->session()->put('active_team_id', $team->id);
            return [
                'id' => $team->id,
                'name' => $team->name,
                'slug' => $team->slug,
                'role' => $user->isAdmin() ? 'admin' : $team->memberRole($user),
            ];
        }

        return null;
    }

    private function getUserTeams(Request $request): array
    {
        $user = $request->user();
        if ($user->isAdmin()) {
            return Team::select('id', 'name', 'slug')->get()->toArray();
        }
        return $user->teams()->select('teams.id', 'teams.name', 'teams.slug')->get()->toArray();
    }

    private function getTeamNodes(Request $request): \Illuminate\Support\Collection
    {
        $user = $request->user();
        return Node::accessibleBy($user)->select('id', 'name', 'host', 'is_default')->get();
    }

    private function getActiveNode(Request $request): ?array
    {
        $user = $request->user();
        if (!$user) {
            return null;
        }

        $nodeId = $request->session()->get('active_node_id');
        $node = $nodeId ? Node::find($nodeId) : null;

        // Verify user has access to this node (via team membership)
        if ($node && !$user->isAdmin() && !$node->isOwnedBy($user)) {
            $node = null;
        }

        // Fall back to first node in active team, or global default for admin
        if (!$node) {
            if ($user->isAdmin()) {
                $node = Node::getDefault();
            } else {
                $team = $user->currentTeam();
                $node = $team ? $team->nodes()->first() : null;
            }
        }

        if ($node) {
            $request->session()->put('active_node_id', $node->id);
            return $node->only('id', 'name', 'host', 'port');
        }

        return null;
    }
}
