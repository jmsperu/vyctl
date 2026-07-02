<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\InteractsWithVyos;
use App\Models\LogEntry;
use App\Models\Node;
use App\Services\LogAggregatorService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;

class LogViewerController extends Controller
{
    use InteractsWithVyos;

    /**
     * Unified Logs page.
     */
    public function index()
    {
        $node = $this->getActiveNode();

        if (!$node) {
            return redirect()->route('nodes.create')
                ->with('error', 'Please add a VyOS node first.');
        }

        $nodes = Node::accessibleBy(auth()->user())
            ->get()
            ->map(fn ($n) => $n->only('id', 'name'));

        return Inertia::render('Logs/Index', [
            'node' => $node->only('id', 'name', 'host'),
            'nodes' => $nodes,
            'sources' => LogEntry::sources(),
            'severities' => LogEntry::severities(),
        ]);
    }

    /**
     * Fetch logs with filters (AJAX).
     */
    public function logs(Request $request): JsonResponse
    {
        $query = LogEntry::with('node:id,name')
            ->orderByDesc('logged_at');

        if ($request->filled('node_id')) {
            $query->forNode($request->input('node_id'));
        } else {
            // Scope to accessible nodes
            $user = auth()->user();
            if (!$user->isAdmin()) {
                $nodeIds = Node::accessibleBy($user)->pluck('id');
                $query->whereIn('node_id', $nodeIds);
            }
        }

        if ($request->filled('source')) {
            $sources = is_array($request->input('source'))
                ? $request->input('source')
                : explode(',', $request->input('source'));
            $query->whereIn('source', $sources);
        }

        if ($request->filled('severity')) {
            $severities = is_array($request->input('severity'))
                ? $request->input('severity')
                : explode(',', $request->input('severity'));
            $query->whereIn('severity', $severities);
        }

        if ($request->filled('search')) {
            $query->search($request->input('search'));
        }

        if ($request->filled('from')) {
            $query->where('logged_at', '>=', $request->input('from'));
        }

        if ($request->filled('to')) {
            $query->where('logged_at', '<=', $request->input('to'));
        }

        if ($request->filled('process')) {
            $query->where('process', 'ilike', '%' . $request->input('process') . '%');
        }

        if ($request->filled('src_ip')) {
            $query->where('src_ip', 'like', '%' . $request->input('src_ip') . '%');
        }

        if ($request->filled('dest_ip')) {
            $query->where('dest_ip', 'like', '%' . $request->input('dest_ip') . '%');
        }

        $limit = min((int) $request->input('limit', 200), 500);
        $logs = $query->paginate($limit);

        return response()->json($logs);
    }

    /**
     * Get aggregated stats for the log dashboard.
     */
    public function stats(Request $request): JsonResponse
    {
        $hours = (int) $request->input('hours', 24);
        $since = now()->subHours($hours);

        $nodeQuery = LogEntry::where('logged_at', '>=', $since);

        // Scope to accessible nodes
        $user = auth()->user();
        if (!$user->isAdmin()) {
            $nodeIds = Node::accessibleBy($user)->pluck('id');
            $nodeQuery->whereIn('node_id', $nodeIds);
        }

        if ($request->filled('node_id')) {
            $nodeQuery->where('node_id', $request->input('node_id'));
        }

        // Severity counts
        $severityCounts = (clone $nodeQuery)
            ->selectRaw('severity, count(*) as count')
            ->groupBy('severity')
            ->pluck('count', 'severity')
            ->toArray();

        // Source counts
        $sourceCounts = (clone $nodeQuery)
            ->selectRaw('source, count(*) as count')
            ->groupBy('source')
            ->pluck('count', 'source')
            ->toArray();

        // Timeline (hourly buckets)
        $timeline = (clone $nodeQuery)
            ->selectRaw("date_trunc('hour', logged_at) as hour, count(*) as count")
            ->groupByRaw("date_trunc('hour', logged_at)")
            ->orderBy('hour')
            ->get()
            ->map(fn ($row) => [
                'hour' => $row->hour,
                'count' => $row->count,
            ])
            ->toArray();

        // Top sources by severity (for the dashboard cards)
        $criticalCount = (clone $nodeQuery)
            ->whereIn('severity', ['emerg', 'alert', 'crit', 'err'])
            ->count();

        return response()->json([
            'severity' => $severityCounts,
            'sources' => $sourceCounts,
            'timeline' => $timeline,
            'total' => array_sum($severityCounts),
            'critical' => $criticalCount,
        ]);
    }

    /**
     * Trigger a manual log collection from the active node.
     */
    public function collect(): JsonResponse
    {
        $node = $this->getActiveNode();

        if (!$node) {
            return response()->json(['error' => 'No active node'], 400);
        }

        $service = new LogAggregatorService();
        $count = $service->collectFromNode($node);

        return response()->json([
            'success' => true,
            'message' => "Collected {$count} log entries.",
            'count' => $count,
        ]);
    }

    /**
     * Export logs as CSV or JSON.
     */
    public function export(Request $request)
    {
        $format = $request->input('format', 'csv');

        $query = LogEntry::with('node:id,name')
            ->orderByDesc('logged_at');

        if ($request->filled('node_id')) {
            $query->forNode($request->input('node_id'));
        }
        if ($request->filled('source')) {
            $query->whereIn('source', explode(',', $request->input('source')));
        }
        if ($request->filled('severity')) {
            $query->whereIn('severity', explode(',', $request->input('severity')));
        }
        if ($request->filled('search')) {
            $query->search($request->input('search'));
        }
        if ($request->filled('from')) {
            $query->where('logged_at', '>=', $request->input('from'));
        }
        if ($request->filled('to')) {
            $query->where('logged_at', '<=', $request->input('to'));
        }

        $logs = $query->limit(5000)->get();

        if ($format === 'json') {
            return response()->json($logs);
        }

        // CSV export
        $headers = [
            'Content-Type' => 'text/csv',
            'Content-Disposition' => 'attachment; filename="logs-' . now()->format('Y-m-d') . '.csv"',
        ];

        $callback = function () use ($logs) {
            $out = fopen('php://output', 'w');
            fputcsv($out, ['Time', 'Node', 'Source', 'Severity', 'Process', 'Src IP', 'Dest IP', 'Action', 'Message']);

            foreach ($logs as $log) {
                fputcsv($out, [
                    $log->logged_at?->toISOString(),
                    $log->node?->name ?? '',
                    $log->source,
                    $log->severity,
                    $log->process ?? '',
                    $log->src_ip ?? '',
                    $log->dest_ip ?? '',
                    $log->action ?? '',
                    $log->message,
                ]);
            }

            fclose($out);
        };

        return response()->stream($callback, 200, $headers);
    }
}
