<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\InteractsWithVyos;
use App\Models\ConfigTemplate;
use App\Models\Node;
use Illuminate\Http\Request;
use Inertia\Inertia;

class ConfigTemplateController extends Controller
{
    use InteractsWithVyos;

    public function index()
    {
        $templates = ConfigTemplate::with('creator:id,name')
            ->orderBy('category')
            ->orderBy('name')
            ->get();

        $grouped = $templates->groupBy('category');

        $nodes = Node::all()->map(fn ($n) => $n->only('id', 'name', 'host'));

        return Inertia::render('Config/Templates', [
            'templates' => $templates,
            'grouped' => $grouped,
            'nodes' => $nodes,
        ]);
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'description' => 'nullable|string',
            'category' => 'nullable|string|max:100',
            'commands' => 'required|array|min:1',
            'commands.*' => 'required|string',
            'is_public' => 'boolean',
        ]);

        $validated['created_by'] = auth()->id();

        ConfigTemplate::create($validated);

        return redirect()->route('config.templates')
            ->with('success', 'Template created successfully.');
    }

    public function update(Request $request, $id)
    {
        $template = ConfigTemplate::findOrFail($id);

        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'description' => 'nullable|string',
            'category' => 'nullable|string|max:100',
            'commands' => 'required|array|min:1',
            'commands.*' => 'required|string',
            'is_public' => 'boolean',
        ]);

        $template->update($validated);

        return redirect()->route('config.templates')
            ->with('success', 'Template updated successfully.');
    }

    public function destroy($id)
    {
        $template = ConfigTemplate::findOrFail($id);
        $template->delete();

        return redirect()->route('config.templates')
            ->with('success', 'Template deleted.');
    }

    public function apply(Request $request, $id)
    {
        $template = ConfigTemplate::findOrFail($id);

        $request->validate([
            'node_ids' => 'required|array',
            'node_ids.*' => 'exists:nodes,id',
        ]);

        $nodes = Node::whereIn('id', $request->node_ids)->get();
        $results = [];

        foreach ($nodes as $node) {
            try {
                $client = $node->makeClient(30);

                $outputs = [];
                foreach ($template->commands as $command) {
                    $parsed = $this->parseCommand($command);
                    if ($parsed['action'] === 'set') {
                        $result = $client->set($parsed['path'], $parsed['value'] ?? null);
                    } elseif ($parsed['action'] === 'delete') {
                        $result = $client->delete($parsed['path']);
                    } else {
                        $result = $client->show($parsed['path']);
                    }
                    $outputs[] = $result['data'] ?? 'OK';

                    $this->audit($node, $parsed['action'], $parsed['path'], $parsed['value'] ?? null);
                }

                // Save after all commands
                $client->save();
                $this->audit($node, 'save', [], null, 'success');

                $results[] = [
                    'node_id' => $node->id,
                    'node_name' => $node->name,
                    'success' => true,
                    'output' => implode("\n", $outputs),
                ];
            } catch (\Exception $e) {
                $results[] = [
                    'node_id' => $node->id,
                    'node_name' => $node->name,
                    'success' => false,
                    'error' => $e->getMessage(),
                ];
            }
        }

        return response()->json(['results' => $results]);
    }

    public function preview($id)
    {
        $template = ConfigTemplate::findOrFail($id);

        return response()->json([
            'id' => $template->id,
            'name' => $template->name,
            'description' => $template->description,
            'category' => $template->category,
            'commands' => $template->commands,
        ]);
    }

    /**
     * Parse a VyOS command string into action, path, and optional value.
     * e.g. "set firewall name WAN default-action drop" => action=set, path=[firewall,name,WAN,default-action], value=drop
     * e.g. "delete firewall name WAN" => action=delete, path=[firewall,name,WAN]
     */
    private function parseCommand(string $command): array
    {
        $parts = preg_split('/\s+/', trim($command));
        $action = strtolower(array_shift($parts));

        if (!in_array($action, ['set', 'delete', 'show'])) {
            // Treat unknown commands as show
            array_unshift($parts, $action);
            $action = 'show';
        }

        // For set commands, the last part is often the value
        if ($action === 'set' && count($parts) > 1) {
            $value = array_pop($parts);
            return ['action' => $action, 'path' => $parts, 'value' => $value];
        }

        return ['action' => $action, 'path' => $parts, 'value' => null];
    }
}
