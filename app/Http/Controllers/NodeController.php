<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\InteractsWithVyos;
use App\Models\Node;
use Illuminate\Http\Request;
use Inertia\Inertia;

class NodeController extends Controller
{
    use InteractsWithVyos;

    public function index()
    {
        $user = auth()->user();

        $nodes = Node::accessibleBy($user)
            ->select('id', 'name', 'location', 'latitude', 'longitude', 'contact_name', 'contact_email', 'contact_phone', 'notes', 'host', 'port', 'is_default', 'is_demo', 'version', 'hostname_cache', 'last_seen_at', 'user_id', 'team_id', 'created_at')
            ->get();

        $team = $user->currentTeam();

        return Inertia::render('Nodes/Index', [
            'nodes' => $nodes,
            'canAddNodes' => $user->canAddNodes(),
            'maxNodes' => $team?->max_nodes ?? $user->max_nodes,
            'ownedCount' => $user->isAdmin() ? null : ($team ? $team->nodes()->count() : 0),
            'isAdmin' => $user->isAdmin(),
        ]);
    }

    public function create()
    {
        $user = auth()->user();

        if (!$user->isAdmin() && !$user->canAddNodes()) {
            return back()->with('error', 'You have reached your node limit. Upgrade your plan to add more routers.');
        }

        return Inertia::render('Nodes/Create');
    }

    public function store(Request $request)
    {
        $user = auth()->user();

        if (!$user->isAdmin() && !$user->canAddNodes()) {
            return back()->with('error', 'Node limit reached.');
        }

        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'host' => 'required|string|max:255',
            'port' => 'integer|min:1|max:65535',
            'api_key' => 'required|string',
            'verify_ssl' => 'boolean',
            'location' => 'nullable|string|max:255',
            'latitude' => 'nullable|numeric|between:-90,90',
            'longitude' => 'nullable|numeric|between:-180,180',
            'contact_name' => 'nullable|string|max:255',
            'contact_email' => 'nullable|email|max:255',
            'contact_phone' => 'nullable|string|max:50',
            'notes' => 'nullable|string|max:1000',
        ]);

        $validated['port'] = $validated['port'] ?? 443;
        $validated['verify_ssl'] = $validated['verify_ssl'] ?? false;

        // Test connection
        $client = (new Node($validated))->makeClient();

        try {
            $info = $client->showConfig(['system', 'host-name']);
            $hostData = $info['data'] ?? null;
            $validated['hostname_cache'] = is_array($hostData) ? ($this->unwrapConfig($hostData, ['system', 'host-name'])) : $hostData;
            $validated['last_seen_at'] = now();
        } catch (\Exception $e) {
            return back()->with('error', "Connection failed: {$e->getMessage()}")->withInput();
        }

        // Assign to the user's active team
        $team = $user->currentTeam();
        if ($team) {
            $validated['team_id'] = $team->id;
        }
        $validated['user_id'] = $user->id;

        $node = Node::create($validated);

        session(['active_node_id' => $node->id]);

        return redirect()->route('dashboard')->with('success', "Node '{$node->name}' added successfully.");
    }

    public function edit(Node $node)
    {
        $this->authorizeNode($node);

        return Inertia::render('Nodes/Edit', [
            'node' => $node->only('id', 'name', 'host', 'port', 'verify_ssl', 'is_default', 'location', 'latitude', 'longitude', 'contact_name', 'contact_email', 'contact_phone', 'notes'),
        ]);
    }

    public function update(Request $request, Node $node)
    {
        $this->authorizeNode($node);

        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'host' => 'required|string|max:255',
            'port' => 'integer|min:1|max:65535',
            'api_key' => 'nullable|string',
            'verify_ssl' => 'boolean',
            'location' => 'nullable|string|max:255',
            'latitude' => 'nullable|numeric|between:-90,90',
            'longitude' => 'nullable|numeric|between:-180,180',
            'contact_name' => 'nullable|string|max:255',
            'contact_email' => 'nullable|email|max:255',
            'contact_phone' => 'nullable|string|max:50',
            'notes' => 'nullable|string|max:1000',
        ]);

        if (empty($validated['api_key'])) {
            unset($validated['api_key']);
        }

        $node->update($validated);

        return redirect()->route('nodes.index')->with('success', "Node '{$node->name}' updated.");
    }

    public function destroy(Node $node)
    {
        $this->authorizeNode($node);

        $name = $node->name;
        $node->delete();

        if (session('active_node_id') == $node->id) {
            $default = Node::accessibleBy(auth()->user())->first();
            session(['active_node_id' => $default?->id]);
        }

        return redirect()->route('nodes.index')->with('success', "Node '{$name}' deleted.");
    }

    public function switchNode(Request $request, Node $node)
    {
        $user = auth()->user();
        if (!$user->isAdmin() && !$node->isOwnedBy($user)) {
            abort(403);
        }

        session(['active_node_id' => $node->id]);
        return back()->with('success', "Switched to '{$node->name}'.");
    }

    public function setDefault(Node $node)
    {
        Node::where('is_default', true)->update(['is_default' => false]);
        $node->update(['is_default' => true]);

        return back()->with('success', "'{$node->name}' set as default.");
    }

    private function authorizeNode(Node $node): void
    {
        $user = auth()->user();
        if ($user->isAdmin()) return;
        if (!$node->isOwnedBy($user)) {
            abort(403, 'You do not have access to this node.');
        }
    }
}
