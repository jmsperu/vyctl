<?php

namespace App\Http\Controllers\WebFiltering;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Concerns\InteractsWithVyos;
use App\Models\Node;
use App\Models\WebProxyLog;
use App\Services\SquidService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;

class WebFilteringController extends Controller
{
    use InteractsWithVyos;

    // ── Web Proxy Dashboard ──────────────────────────────────────

    public function dashboard()
    {
        $node = $this->getActiveNode();

        if (!$node) {
            return redirect()->route('nodes.create')
                ->with('error', 'Please add a VyOS node first.');
        }

        return Inertia::render('WebFiltering/Dashboard', [
            'node' => $node->only('id', 'name', 'host', 'is_demo'),
        ]);
    }

    public function dashboardStats(Request $request): JsonResponse
    {
        $node = $this->getActiveNode();

        if (!$node) {
            return response()->json(['error' => 'No active node'], 404);
        }

        // Demo node returns mock data
        if ($node->is_demo) {
            return response()->json(SquidService::demoDashboardStats());
        }

        $since = now()->subHours((int) $request->input('hours', 24));

        $query = WebProxyLog::where('node_id', $node->id)
            ->where('logged_at', '>=', $since);

        // Total / blocked requests
        $totalRequests = (clone $query)->count();
        $blockedRequests = (clone $query)->where('action', 'block')->count();
        $totalBandwidth = (clone $query)->sum('bytes');
        $uniqueClients = (clone $query)->distinct('client_ip')->count('client_ip');

        // Top domains
        $topDomains = (clone $query)
            ->selectRaw('domain, count(*) as requests, sum(bytes) as bytes')
            ->groupBy('domain')
            ->orderByDesc('requests')
            ->limit(10)
            ->get()
            ->map(fn ($row) => [
                'domain' => $row->domain,
                'requests' => (int) $row->requests,
                'bytes' => (int) $row->bytes,
            ]);

        // Top clients
        $topClients = (clone $query)
            ->selectRaw('client_ip, username, count(*) as requests, sum(bytes) as bytes')
            ->groupBy('client_ip', 'username')
            ->orderByDesc('requests')
            ->limit(8)
            ->get()
            ->map(fn ($row) => [
                'client_ip' => $row->client_ip,
                'username' => $row->username,
                'requests' => (int) $row->requests,
                'bytes' => (int) $row->bytes,
            ]);

        // Blocked categories
        $blockedCategories = (clone $query)
            ->where('action', 'block')
            ->whereNotNull('category')
            ->selectRaw('category, count(*) as count')
            ->groupBy('category')
            ->orderByDesc('count')
            ->limit(10)
            ->get()
            ->map(fn ($row) => [
                'category' => $row->category,
                'count' => (int) $row->count,
            ]);

        // Timeline (hourly for last 24h)
        $timeline = WebProxyLog::where('node_id', $node->id)
            ->where('logged_at', '>=', $since)
            ->selectRaw("date_trunc('hour', logged_at) as hour, action, count(*) as count")
            ->groupBy('hour', 'action')
            ->orderBy('hour')
            ->get();

        $timelineData = [];
        foreach ($timeline as $row) {
            $hourKey = $row->hour;
            if (!isset($timelineData[$hourKey])) {
                $timelineData[$hourKey] = ['hour' => $hourKey, 'allowed' => 0, 'blocked' => 0];
            }
            $timelineData[$hourKey][$row->action === 'block' ? 'blocked' : 'allowed'] = (int) $row->count;
        }

        return response()->json([
            'total_requests' => $totalRequests,
            'blocked_requests' => $blockedRequests,
            'total_bandwidth' => $totalBandwidth,
            'unique_clients' => $uniqueClients,
            'top_domains' => $topDomains,
            'top_clients' => $topClients,
            'blocked_categories' => $blockedCategories,
            'timeline' => array_values($timelineData),
        ]);
    }

    // ── URL Categories ───────────────────────────────────────────

    public function categories()
    {
        $node = $this->getActiveNode();

        if (!$node) {
            return redirect()->route('nodes.create')
                ->with('error', 'Please add a VyOS node first.');
        }

        return Inertia::render('WebFiltering/Categories', [
            'node' => $node->only('id', 'name', 'host', 'is_demo'),
        ]);
    }

    public function categoriesData(): JsonResponse
    {
        $node = $this->getActiveNode();

        if (!$node) {
            return response()->json(['error' => 'No active node'], 404);
        }

        // Demo node
        if ($node->is_demo) {
            return response()->json([
                'categories' => SquidService::demoCategories(),
                'squidguard_config' => [
                    'default_action' => 'allow',
                    'redirect_url' => 'http://block.local/blocked.html',
                    'auto_update' => 'daily',
                ],
                'groups' => [
                    [
                        'name' => 'default',
                        'description' => 'Default Group (All Users)',
                        'blocked' => ['adult', 'malware', 'phishing', 'gambling', 'p2p'],
                        'allowed' => ['social_media', 'streaming', 'productivity', 'shopping', 'search'],
                    ],
                    [
                        'name' => 'restricted',
                        'description' => 'Restricted Users',
                        'blocked' => ['adult', 'malware', 'phishing', 'gambling', 'p2p', 'social_media', 'streaming'],
                        'allowed' => ['productivity', 'search'],
                    ],
                ],
            ]);
        }

        $squidService = new SquidService();
        $urlFilterConfig = $squidService->getUrlFilterConfig($node);

        // Parse the VyOS SquidGuard config into categories
        $categories = [];
        $groups = [];
        $sgConfig = [];

        if ($urlFilterConfig) {
            $sgData = $urlFilterConfig['squidguard'] ?? $urlFilterConfig;

            $sgConfig = [
                'default_action' => $sgData['default-action'] ?? 'allow',
                'redirect_url' => $sgData['redirect-url'] ?? null,
                'auto_update' => $sgData['auto-update'] ?? null,
            ];

            // Parse local block/allow categories
            if (isset($sgData['block-category'])) {
                $blocked = is_array($sgData['block-category']) ? $sgData['block-category'] : [$sgData['block-category']];
                foreach ($blocked as $cat) {
                    $categories[] = [
                        'name' => $cat,
                        'description' => ucfirst(str_replace('-', ' ', $cat)),
                        'domains_count' => null,
                        'action' => 'block',
                        'examples' => [],
                    ];
                }
            }

            if (isset($sgData['allow-category'])) {
                $allowed = is_array($sgData['allow-category']) ? $sgData['allow-category'] : [$sgData['allow-category']];
                foreach ($allowed as $cat) {
                    $categories[] = [
                        'name' => $cat,
                        'description' => ucfirst(str_replace('-', ' ', $cat)),
                        'domains_count' => null,
                        'action' => 'allow',
                        'examples' => [],
                    ];
                }
            }

            // Parse source-groups
            if (isset($sgData['source-group'])) {
                foreach ($sgData['source-group'] as $groupName => $groupData) {
                    $groups[] = [
                        'name' => $groupName,
                        'description' => $groupData['description'] ?? ucfirst($groupName),
                        'blocked' => isset($groupData['block-category']) ? (is_array($groupData['block-category']) ? $groupData['block-category'] : [$groupData['block-category']]) : [],
                        'allowed' => isset($groupData['allow-category']) ? (is_array($groupData['allow-category']) ? $groupData['allow-category'] : [$groupData['allow-category']]) : [],
                    ];
                }
            }
        }

        return response()->json([
            'categories' => $categories,
            'squidguard_config' => $sgConfig,
            'groups' => $groups,
        ]);
    }

    // ── Web Filtering Logs ───────────────────────────────────────

    public function logs()
    {
        $node = $this->getActiveNode();

        if (!$node) {
            return redirect()->route('nodes.create')
                ->with('error', 'Please add a VyOS node first.');
        }

        return Inertia::render('WebFiltering/Logs', [
            'node' => $node->only('id', 'name', 'host', 'is_demo'),
        ]);
    }

    public function logsData(Request $request): JsonResponse
    {
        $node = $this->getActiveNode();

        if (!$node) {
            return response()->json(['error' => 'No active node'], 404);
        }

        // Demo node returns mock data with pagination
        if ($node->is_demo) {
            $demoLogs = SquidService::demoLogs();

            // Apply filters
            if ($request->filled('client_ip')) {
                $demoLogs = array_filter($demoLogs, fn ($l) => str_contains($l['client_ip'], $request->input('client_ip')));
            }
            if ($request->filled('domain')) {
                $demoLogs = array_filter($demoLogs, fn ($l) => str_contains($l['domain'], $request->input('domain')));
            }
            if ($request->filled('action')) {
                $demoLogs = array_filter($demoLogs, fn ($l) => $l['action'] === $request->input('action'));
            }
            if ($request->filled('category')) {
                $demoLogs = array_filter($demoLogs, fn ($l) => $l['category'] === $request->input('category'));
            }
            if ($request->filled('search')) {
                $search = strtolower($request->input('search'));
                $demoLogs = array_filter($demoLogs, fn ($l) =>
                    str_contains(strtolower($l['url']), $search) ||
                    str_contains(strtolower($l['domain']), $search) ||
                    str_contains(strtolower($l['client_ip']), $search)
                );
            }

            $demoLogs = array_values($demoLogs);
            $perPage = min((int) $request->input('limit', 50), 200);
            $page = (int) $request->input('page', 1);
            $total = count($demoLogs);
            $offset = ($page - 1) * $perPage;
            $items = array_slice($demoLogs, $offset, $perPage);

            // Add fake IDs
            foreach ($items as $i => &$item) {
                $item['id'] = $offset + $i + 1;
                $item['node'] = ['id' => $node->id, 'name' => $node->name];
            }

            return response()->json([
                'data' => $items,
                'current_page' => $page,
                'last_page' => max(1, (int) ceil($total / $perPage)),
                'per_page' => $perPage,
                'total' => $total,
            ]);
        }

        // Real data from DB
        $query = WebProxyLog::with('node:id,name')
            ->where('node_id', $node->id)
            ->orderByDesc('logged_at');

        if ($request->filled('client_ip')) {
            $query->where('client_ip', 'like', '%' . $request->input('client_ip') . '%');
        }

        if ($request->filled('username')) {
            $query->where('username', 'like', '%' . $request->input('username') . '%');
        }

        if ($request->filled('domain')) {
            $query->where('domain', 'like', '%' . $request->input('domain') . '%');
        }

        if ($request->filled('action')) {
            $query->where('action', $request->input('action'));
        }

        if ($request->filled('category')) {
            $query->where('category', $request->input('category'));
        }

        if ($request->filled('search')) {
            $search = $request->input('search');
            $query->where(function ($q) use ($search) {
                $q->where('url', 'like', "%{$search}%")
                  ->orWhere('domain', 'like', "%{$search}%")
                  ->orWhere('client_ip', 'like', "%{$search}%");
            });
        }

        if ($request->filled('from')) {
            $query->where('logged_at', '>=', $request->input('from'));
        }

        if ($request->filled('to')) {
            $query->where('logged_at', '<=', $request->input('to'));
        }

        $perPage = min((int) $request->input('limit', 50), 200);
        $logs = $query->paginate($perPage);

        return response()->json($logs);
    }

    // ── Collect logs (for scheduled command) ─────────────────────

    public function collectLogs(): JsonResponse
    {
        $node = $this->getActiveNode();

        if (!$node || $node->is_demo) {
            return response()->json(['message' => 'Skipped (no node or demo node)']);
        }

        $squidService = new SquidService();
        $entries = $squidService->fetchLogs($node);
        $stored = $squidService->storeLogs($node, $entries);

        return response()->json([
            'fetched' => count($entries),
            'stored' => $stored,
        ]);
    }
}
