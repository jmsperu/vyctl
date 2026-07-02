<?php

namespace App\Http\Controllers\Directory;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Concerns\InteractsWithVyos;
use App\Models\DirectoryGroup;
use App\Models\DirectoryServer;
use App\Services\LdapService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;

class DirectoryController extends Controller
{
    use InteractsWithVyos;

    /**
     * Directory Dashboard — show connection status and overview.
     */
    public function index()
    {
        $node = $this->getActiveNode();

        if (!$node) {
            return redirect()->route('nodes.create')
                ->with('error', 'Please add a VyOS node first.');
        }

        $servers = DirectoryServer::forNode($node->id)
            ->with(['groups' => function ($q) {
                $q->withCount('policies');
            }])
            ->get()
            ->map(fn ($s) => [
                'id' => $s->id,
                'name' => $s->name,
                'type' => $s->type,
                'host' => $s->host,
                'port' => $s->port,
                'status' => $s->status,
                'status_message' => $s->status_message,
                'enabled' => $s->enabled,
                'last_sync_at' => $s->last_sync_at?->toISOString(),
                'group_count' => $s->groups->count(),
                'policy_count' => $s->groups->sum('policies_count'),
            ]);

        return Inertia::render('Directory/Index', [
            'node' => $node->only('id', 'name', 'host'),
            'servers' => $servers,
        ]);
    }

    /**
     * Users list — browse AD/LDAP users.
     */
    public function users(Request $request)
    {
        $node = $this->getActiveNode();

        if (!$node) {
            return redirect()->route('nodes.create')
                ->with('error', 'Please add a VyOS node first.');
        }

        $servers = DirectoryServer::forNode($node->id)->enabled()->get();
        $serverId = $request->input('server_id', $servers->first()?->id);
        $users = [];
        $error = null;

        if ($serverId) {
            $server = $servers->firstWhere('id', $serverId);
            if ($server) {
                try {
                    $ldap = new LdapService($server);
                    $users = $ldap->fetchUsers();
                } catch (\Exception $e) {
                    $error = $e->getMessage();
                }
            }
        }

        return Inertia::render('Directory/Users', [
            'node' => $node->only('id', 'name', 'host'),
            'servers' => $servers->map(fn ($s) => $s->only('id', 'name', 'type', 'host')),
            'selectedServerId' => (int) $serverId,
            'users' => $users,
            'error' => $error,
        ]);
    }

    /**
     * Groups list — browse AD/LDAP groups.
     */
    public function groups()
    {
        $node = $this->getActiveNode();

        if (!$node) {
            return redirect()->route('nodes.create')
                ->with('error', 'Please add a VyOS node first.');
        }

        $groups = DirectoryGroup::whereHas('directoryServer', function ($q) use ($node) {
            $q->where('node_id', $node->id);
        })
            ->with(['directoryServer:id,name,type', 'policies'])
            ->get()
            ->map(fn ($g) => [
                'id' => $g->id,
                'cn' => $g->cn,
                'display_name' => $g->display_name,
                'description' => $g->description,
                'member_count' => $g->member_count,
                'server_name' => $g->directoryServer->name,
                'server_type' => $g->directoryServer->type,
                'policy_count' => $g->policies->count(),
                'last_synced_at' => $g->last_synced_at?->toISOString(),
            ]);

        return Inertia::render('Directory/Groups', [
            'node' => $node->only('id', 'name', 'host'),
            'groups' => $groups,
        ]);
    }

    /**
     * Store a new directory server.
     */
    public function store(Request $request)
    {
        $node = $this->getActiveNode();

        if (!$node) {
            return back()->with('error', 'No active node.');
        }

        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'type' => 'required|in:ldap,active_directory',
            'host' => 'required|string|max:255',
            'port' => 'required|integer|min:1|max:65535',
            'use_ssl' => 'boolean',
            'use_tls' => 'boolean',
            'base_dn' => 'required|string|max:500',
            'bind_dn' => 'nullable|string|max:500',
            'bind_password' => 'nullable|string|max:500',
            'user_search_base' => 'nullable|string|max:500',
            'user_filter' => 'nullable|string|max:500',
            'group_search_base' => 'nullable|string|max:500',
            'group_filter' => 'nullable|string|max:500',
            'sync_interval_minutes' => 'nullable|integer|min:5|max:1440',
        ]);

        $validated['node_id'] = $node->id;

        DirectoryServer::create($validated);

        return redirect()->route('directory.index')
            ->with('success', 'Directory server added successfully.');
    }

    /**
     * Update an existing directory server.
     */
    public function update(Request $request, DirectoryServer $server)
    {
        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'type' => 'required|in:ldap,active_directory',
            'host' => 'required|string|max:255',
            'port' => 'required|integer|min:1|max:65535',
            'use_ssl' => 'boolean',
            'use_tls' => 'boolean',
            'base_dn' => 'required|string|max:500',
            'bind_dn' => 'nullable|string|max:500',
            'bind_password' => 'nullable|string|max:500',
            'user_search_base' => 'nullable|string|max:500',
            'user_filter' => 'nullable|string|max:500',
            'group_search_base' => 'nullable|string|max:500',
            'group_filter' => 'nullable|string|max:500',
            'sync_interval_minutes' => 'nullable|integer|min:5|max:1440',
            'enabled' => 'boolean',
        ]);

        $server->update($validated);

        return redirect()->route('directory.index')
            ->with('success', 'Directory server updated successfully.');
    }

    /**
     * Delete a directory server.
     */
    public function destroy(DirectoryServer $server)
    {
        $server->delete();

        return redirect()->route('directory.index')
            ->with('success', 'Directory server removed.');
    }

    /**
     * Test connection to a directory server.
     */
    public function testConnection(DirectoryServer $server): JsonResponse
    {
        $ldap = new LdapService($server);
        $result = $ldap->testConnection();

        return response()->json($result);
    }

    /**
     * Trigger a sync for a directory server.
     */
    public function sync(DirectoryServer $server): JsonResponse
    {
        $ldap = new LdapService($server);
        $connected = $ldap->connect();

        if (!$connected) {
            return response()->json([
                'success' => false,
                'message' => $server->status_message ?? 'Connection failed',
            ]);
        }

        $synced = $ldap->syncGroups();

        return response()->json([
            'success' => true,
            'message' => "Synced {$synced} groups.",
            'groups_synced' => $synced,
        ]);
    }

    /**
     * Fetch users via AJAX for a specific server.
     */
    public function fetchUsers(Request $request): JsonResponse
    {
        $serverId = $request->input('server_id');
        $server = DirectoryServer::find($serverId);

        if (!$server) {
            return response()->json(['error' => 'Server not found'], 404);
        }

        try {
            $ldap = new LdapService($server);
            $users = $ldap->fetchUsers();

            return response()->json(['users' => $users]);
        } catch (\Exception $e) {
            return response()->json(['error' => $e->getMessage()], 500);
        }
    }
}
