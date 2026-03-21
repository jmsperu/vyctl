<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\InteractsWithVyos;
use App\Models\ConfigBaseline;
use App\Models\ConfigDriftEvent;
use App\Models\Node;
use Illuminate\Http\Request;
use Inertia\Inertia;

class ConfigDriftController extends Controller
{
    use InteractsWithVyos;

    public function index()
    {
        $nodes = Node::with(['configBaselines' => function ($q) {
            $q->with('creator:id,name')->orderByDesc('created_at');
        }])->get()->map(function ($node) {
            return [
                'id' => $node->id,
                'name' => $node->name,
                'host' => $node->host,
                'baselines' => $node->configBaselines->map(function ($b) {
                    return [
                        'id' => $b->id,
                        'name' => $b->name,
                        'config_commands' => $b->config_commands,
                        'created_by' => $b->creator->name ?? 'System',
                        'created_at' => $b->created_at->format('Y-m-d H:i:s'),
                    ];
                }),
            ];
        });

        $events = ConfigDriftEvent::with(['node:id,name', 'baseline:id,name', 'acknowledgedByUser:id,name'])
            ->orderByDesc('detected_at')
            ->limit(50)
            ->get()
            ->map(function ($e) {
                return [
                    'id' => $e->id,
                    'node_name' => $e->node->name ?? 'Unknown',
                    'node_id' => $e->node_id,
                    'baseline_name' => $e->baseline->name ?? 'Deleted',
                    'added_lines' => $e->added_lines,
                    'removed_lines' => $e->removed_lines,
                    'added_count' => count($e->added_lines ?? []),
                    'removed_count' => count($e->removed_lines ?? []),
                    'detected_at' => $e->detected_at->format('Y-m-d H:i:s'),
                    'acknowledged_at' => $e->acknowledged_at?->format('Y-m-d H:i:s'),
                    'acknowledged_by' => $e->acknowledgedByUser->name ?? null,
                ];
            });

        return Inertia::render('Config/DriftDetection', [
            'nodes' => $nodes,
            'events' => $events,
        ]);
    }

    public function createBaseline(Request $request)
    {
        $request->validate([
            'node_id' => 'required|exists:nodes,id',
            'name' => 'required|string|max:255',
        ]);

        $node = Node::findOrFail($request->node_id);
        $client = $this->makeClient($node);

        $result = $client->show(['configuration', 'commands']);
        $configText = $result['data'] ?? '';

        if (empty($configText)) {
            return back()->with('error', 'Failed to fetch configuration from node.');
        }

        ConfigBaseline::create([
            'node_id' => $node->id,
            'name' => $request->name,
            'config_commands' => $configText,
            'created_by' => auth()->id(),
        ]);

        return back()->with('success', "Baseline \"{$request->name}\" captured for {$node->name}.");
    }

    public function deleteBaseline($id)
    {
        $baseline = ConfigBaseline::findOrFail($id);
        $name = $baseline->name;
        $baseline->delete();

        return back()->with('success', "Baseline \"{$name}\" deleted.");
    }

    public function checkNow(Request $request)
    {
        $request->validate([
            'node_id' => 'required|exists:nodes,id',
        ]);

        $node = Node::findOrFail($request->node_id);
        $baseline = $node->configBaselines()->latest()->first();

        if (!$baseline) {
            return back()->with('error', 'No baseline found for this node.');
        }

        $client = $this->makeClient($node);
        $result = $client->show(['configuration', 'commands']);
        $currentConfig = $result['data'] ?? '';

        if (empty($currentConfig)) {
            return back()->with('error', 'Failed to fetch current configuration.');
        }

        $currentLines = array_filter(array_map('trim', explode("\n", $currentConfig)));
        $baselineLines = array_filter(array_map('trim', explode("\n", $baseline->config_commands)));

        $added = array_values(array_diff($currentLines, $baselineLines));
        $removed = array_values(array_diff($baselineLines, $currentLines));

        if (empty($added) && empty($removed)) {
            return back()->with('success', "No drift detected on {$node->name}.");
        }

        ConfigDriftEvent::create([
            'node_id' => $node->id,
            'baseline_id' => $baseline->id,
            'added_lines' => $added,
            'removed_lines' => $removed,
            'detected_at' => now(),
        ]);

        $addedCount = count($added);
        $removedCount = count($removed);

        return back()->with('warning', "Drift detected on {$node->name}: +{$addedCount} added, -{$removedCount} removed.");
    }

    public function acknowledge($id)
    {
        $event = ConfigDriftEvent::findOrFail($id);
        $event->update([
            'acknowledged_at' => now(),
            'acknowledged_by' => auth()->id(),
        ]);

        return back()->with('success', 'Drift event acknowledged.');
    }

    public function events(Request $request)
    {
        $query = ConfigDriftEvent::with(['node:id,name', 'baseline:id,name', 'acknowledgedByUser:id,name'])
            ->orderByDesc('detected_at');

        if ($request->filled('node_id')) {
            $query->where('node_id', $request->node_id);
        }

        $events = $query->paginate(25)->through(function ($e) {
            return [
                'id' => $e->id,
                'node_name' => $e->node->name ?? 'Unknown',
                'node_id' => $e->node_id,
                'baseline_name' => $e->baseline->name ?? 'Deleted',
                'added_lines' => $e->added_lines,
                'removed_lines' => $e->removed_lines,
                'added_count' => count($e->added_lines ?? []),
                'removed_count' => count($e->removed_lines ?? []),
                'detected_at' => $e->detected_at->format('Y-m-d H:i:s'),
                'acknowledged_at' => $e->acknowledged_at?->format('Y-m-d H:i:s'),
                'acknowledged_by' => $e->acknowledgedByUser->name ?? null,
            ];
        });

        return response()->json($events);
    }
}
