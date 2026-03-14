<?php

namespace App\Http\Controllers;

use App\Models\Node;
use App\Services\Vyos\VyosClient;
use Illuminate\Http\Request;
use Inertia\Inertia;

class NodeController extends Controller
{
    public function index()
    {
        return Inertia::render('Nodes/Index', [
            'nodes' => Node::select('id', 'name', 'host', 'port', 'is_default', 'version', 'hostname_cache', 'last_seen_at', 'created_at')->get(),
        ]);
    }

    public function create()
    {
        return Inertia::render('Nodes/Create');
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'host' => 'required|string|max:255',
            'port' => 'integer|min:1|max:65535',
            'api_key' => 'required|string',
            'verify_ssl' => 'boolean',
        ]);

        $validated['port'] = $validated['port'] ?? 443;
        $validated['verify_ssl'] = $validated['verify_ssl'] ?? false;

        // Test connection
        $client = new VyosClient(
            $validated['host'],
            $validated['port'],
            $validated['api_key'],
            $validated['verify_ssl']
        );

        try {
            $info = $client->showConfig(['system', 'host-name']);
            $validated['hostname_cache'] = $info['data'] ?? null;
            $validated['last_seen_at'] = now();
        } catch (\Exception $e) {
            return back()->with('error', "Connection failed: {$e->getMessage()}")->withInput();
        }

        // If no nodes exist, make this the default
        if (!Node::exists()) {
            $validated['is_default'] = true;
        }

        $node = Node::create($validated);

        session(['active_node_id' => $node->id]);

        return redirect()->route('dashboard')->with('success', "Node '{$node->name}' added successfully.");
    }

    public function edit(Node $node)
    {
        return Inertia::render('Nodes/Edit', [
            'node' => $node->only('id', 'name', 'host', 'port', 'verify_ssl', 'is_default'),
        ]);
    }

    public function update(Request $request, Node $node)
    {
        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'host' => 'required|string|max:255',
            'port' => 'integer|min:1|max:65535',
            'api_key' => 'nullable|string',
            'verify_ssl' => 'boolean',
        ]);

        if (empty($validated['api_key'])) {
            unset($validated['api_key']);
        }

        $node->update($validated);

        return redirect()->route('nodes.index')->with('success', "Node '{$node->name}' updated.");
    }

    public function destroy(Node $node)
    {
        $name = $node->name;
        $node->delete();

        if (session('active_node_id') == $node->id) {
            $default = Node::getDefault();
            session(['active_node_id' => $default?->id]);
        }

        return redirect()->route('nodes.index')->with('success', "Node '{$name}' deleted.");
    }

    public function switchNode(Request $request, Node $node)
    {
        session(['active_node_id' => $node->id]);
        return back()->with('success', "Switched to '{$node->name}'.");
    }

    public function setDefault(Node $node)
    {
        Node::where('is_default', true)->update(['is_default' => false]);
        $node->update(['is_default' => true]);

        return back()->with('success', "'{$node->name}' set as default.");
    }
}
