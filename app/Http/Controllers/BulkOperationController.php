<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\InteractsWithVyos;
use App\Models\ConfigTemplate;
use App\Models\Node;
use Illuminate\Http\Request;
use Inertia\Inertia;

class BulkOperationController extends Controller
{
    use InteractsWithVyos;

    public function index()
    {
        $nodes = Node::all()->map(fn ($n) => $n->only('id', 'name', 'host', 'location'));
        $templates = ConfigTemplate::where('is_public', true)
            ->orWhere('created_by', auth()->id())
            ->orderBy('name')
            ->get(['id', 'name', 'category', 'commands']);

        return Inertia::render('BulkOperations/Index', [
            'nodes' => $nodes,
            'templates' => $templates,
        ]);
    }

    public function execute(Request $request)
    {
        $request->validate([
            'node_ids' => 'required|array',
            'node_ids.*' => 'exists:nodes,id',
            'commands' => 'required|array|min:1',
            'commands.*' => 'required|string',
            'mode' => 'required|in:configure,show',
        ]);

        $nodes = Node::whereIn('id', $request->node_ids)->get();
        $results = [];

        foreach ($nodes as $node) {
            try {
                $client = $node->makeClient(30);

                $outputs = [];

                if ($request->mode === 'configure') {
                    foreach ($request->commands as $command) {
                        $parsed = $this->parseCommand($command);
                        if ($parsed['action'] === 'set') {
                            $result = $client->set($parsed['path'], $parsed['value'] ?? null);
                        } elseif ($parsed['action'] === 'delete') {
                            $result = $client->delete($parsed['path']);
                        } else {
                            $result = $client->show($parsed['path']);
                        }
                        $outputs[] = $command . ': ' . ($result['data'] ?? 'OK');

                        $this->audit($node, $parsed['action'], $parsed['path'], $parsed['value'] ?? null);
                    }

                    // Save config after all configure commands
                    $client->save();
                    $this->audit($node, 'save', [], null, 'success');
                } else {
                    // Show mode — run each as an operational show command
                    foreach ($request->commands as $command) {
                        $parts = preg_split('/\s+/', trim($command));
                        // Strip leading "show" if present
                        if (strtolower($parts[0] ?? '') === 'show') {
                            array_shift($parts);
                        }
                        $result = $client->show($parts);
                        $outputs[] = $command . ":\n" . ($result['data'] ?? '');
                    }
                }

                $results[] = [
                    'node_id' => $node->id,
                    'node_name' => $node->name,
                    'success' => true,
                    'output' => implode("\n\n", $outputs),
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

    /**
     * Parse a VyOS command string into action, path, and optional value.
     */
    private function parseCommand(string $command): array
    {
        $parts = preg_split('/\s+/', trim($command));
        $action = strtolower(array_shift($parts));

        if (!in_array($action, ['set', 'delete', 'show'])) {
            array_unshift($parts, $action);
            $action = 'show';
        }

        if ($action === 'set' && count($parts) > 1) {
            $value = array_pop($parts);
            return ['action' => $action, 'path' => $parts, 'value' => $value];
        }

        return ['action' => $action, 'path' => $parts, 'value' => null];
    }
}
