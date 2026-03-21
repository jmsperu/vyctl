<?php

namespace App\Http\Controllers;

use App\Models\AggregatedLog;
use App\Models\Node;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;

class SyslogAggregatorController extends Controller
{
    public function index()
    {
        $nodes = Node::all()->map(fn ($node) => $node->only('id', 'name'));

        return Inertia::render('System/SyslogAggregator', [
            'nodes' => $nodes,
        ]);
    }

    public function logs(Request $request): JsonResponse
    {
        $query = AggregatedLog::with('node:id,name')
            ->orderByDesc('logged_at');

        if ($request->filled('node_id')) {
            $query->where('node_id', $request->input('node_id'));
        }

        if ($request->filled('severity')) {
            $severities = is_array($request->input('severity'))
                ? $request->input('severity')
                : explode(',', $request->input('severity'));
            $query->whereIn('severity', $severities);
        }

        if ($request->filled('process')) {
            $query->where('process', 'like', '%' . $request->input('process') . '%');
        }

        if ($request->filled('search')) {
            $query->where('message', 'like', '%' . $request->input('search') . '%');
        }

        if ($request->filled('from')) {
            $query->where('logged_at', '>=', $request->input('from'));
        }

        if ($request->filled('to')) {
            $query->where('logged_at', '<=', $request->input('to'));
        }

        $limit = (int) $request->input('limit', 200);
        $logs = $query->paginate(min($limit, 500));

        return response()->json($logs);
    }

    public function stats(): JsonResponse
    {
        $since = now()->subHours(24);

        // Per-severity counts for last 24h
        $severityCounts = AggregatedLog::where('logged_at', '>=', $since)
            ->selectRaw('severity, count(*) as count')
            ->groupBy('severity')
            ->pluck('count', 'severity')
            ->toArray();

        // Fill in all severities
        $allSeverities = ['emerg', 'alert', 'crit', 'err', 'warning', 'notice', 'info', 'debug'];
        $severityStats = [];
        foreach ($allSeverities as $sev) {
            $severityStats[$sev] = $severityCounts[$sev] ?? 0;
        }

        // Per-node log counts for last 24h
        $nodeCounts = AggregatedLog::where('logged_at', '>=', $since)
            ->join('nodes', 'nodes.id', '=', 'aggregated_logs.node_id')
            ->selectRaw('nodes.id, nodes.name, count(*) as count')
            ->groupBy('nodes.id', 'nodes.name')
            ->get()
            ->map(fn ($row) => [
                'id' => $row->id,
                'name' => $row->name,
                'count' => $row->count,
            ]);

        return response()->json([
            'severity' => $severityStats,
            'nodes' => $nodeCounts,
        ]);
    }
}
