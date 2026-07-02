<?php

namespace App\Http\Controllers\Applications;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Concerns\InteractsWithVyos;
use App\Models\ApplicationPolicy;
use App\Models\ApplicationTraffic;
use App\Services\NdpiService;
use Illuminate\Http\Request;
use Inertia\Inertia;

class ApplicationController extends Controller
{
    use InteractsWithVyos;

    /**
     * Application Dashboard — nDPI/ntopng integration.
     */
    public function index()
    {
        $node = $this->getActiveNode();

        if (!$node) {
            return redirect()->route('nodes.create')
                ->with('error', 'Please add a VyOS node first.');
        }

        $error = null;
        $topApps = [];
        $categoryBreakdown = [];
        $topTalkers = [];
        $bandwidthTimeline = [];
        $userApps = [];
        $ntopngConnected = false;

        try {
            if ($node->is_demo) {
                $topApps = NdpiService::demoData();
                $topTalkers = NdpiService::demoTopTalkers();
                $userApps = NdpiService::demoUserApplications();
                $bandwidthTimeline = NdpiService::demoBandwidthTimeline();
                $ntopngConnected = true;
            } elseif ($node->host === config('services.ntopng.host') || $node->host === '198.51.100.5') {
                // Only connect to ntopng for nodes at the same site
                $ndpi = NdpiService::forNode($node);
                $ntopngConnected = $ndpi->test();

                if ($ntopngConnected) {
                    $topApps = $ndpi->getTopApplications(0, 20);
                    $topTalkers = $ndpi->getTopTalkers(0, 10);
                } else {
                    // Fall back to stored data
                    $topApps = $this->getStoredTopApps($node->id);
                    $topTalkers = $this->getStoredTopTalkers($node->id);
                }

                $bandwidthTimeline = $this->getStoredTimeline($node->id);
                $userApps = $this->getStoredUserApps($node->id);
            } else {
                // Node has no ntopng — show stored data only
                $topApps = $this->getStoredTopApps($node->id);
                $topTalkers = $this->getStoredTopTalkers($node->id);
                $bandwidthTimeline = $this->getStoredTimeline($node->id);
                $userApps = $this->getStoredUserApps($node->id);
            }

            // Build category breakdown from top apps
            $categoryBreakdown = $this->buildCategoryBreakdown($topApps);
        } catch (\Exception $e) {
            $error = $e->getMessage();
        }

        // Total bandwidth
        $totalBytes = array_sum(array_map(fn($a) => ($a['bytes_sent'] ?? 0) + ($a['bytes_rcvd'] ?? 0), $topApps));
        $totalFlows = array_sum(array_map(fn($a) => $a['flows'] ?? 0, $topApps));

        return Inertia::render('Applications/Dashboard', [
            'node' => $node->only('id', 'name', 'host'),
            'topApps' => $topApps,
            'categoryBreakdown' => $categoryBreakdown,
            'topTalkers' => $topTalkers,
            'bandwidthTimeline' => $bandwidthTimeline,
            'userApps' => $userApps,
            'totalBytes' => $totalBytes,
            'totalFlows' => $totalFlows,
            'ntopngConnected' => $ntopngConnected,
            'error' => $error,
        ]);
    }

    /**
     * Refresh dashboard data via AJAX.
     */
    public function refresh()
    {
        $node = $this->getActiveNode();

        if (!$node) {
            return response()->json(['error' => 'No active node'], 404);
        }

        try {
            if ($node->is_demo) {
                return response()->json([
                    'topApps' => NdpiService::demoData(),
                    'topTalkers' => NdpiService::demoTopTalkers(),
                    'userApps' => NdpiService::demoUserApplications(),
                    'bandwidthTimeline' => NdpiService::demoBandwidthTimeline(),
                ]);
            }

            $ndpi = NdpiService::forNode($node);
            return response()->json([
                'topApps' => $ndpi->getTopApplications(0, 20),
                'topTalkers' => $ndpi->getTopTalkers(0, 10),
            ]);
        } catch (\Exception $e) {
            return response()->json(['error' => $e->getMessage()], 500);
        }
    }

    /**
     * Application Policies index.
     */
    public function policies()
    {
        $node = $this->getActiveNode();

        if (!$node) {
            return redirect()->route('nodes.create')
                ->with('error', 'Please add a VyOS node first.');
        }

        $policies = ApplicationPolicy::where('node_id', $node->id)
            ->orderBy('priority')
            ->get()
            ->map(fn($p) => [
                'id' => $p->id,
                'name' => $p->name,
                'application' => $p->application,
                'category' => $p->category,
                'action' => $p->action,
                'bandwidth_limit' => $p->bandwidth_limit,
                'group_name' => $p->group_name,
                'schedule' => $p->schedule,
                'priority' => $p->priority,
                'enabled' => $p->enabled,
                'description' => $p->description,
            ])
            ->toArray();

        $categories = array_keys(NdpiService::CATEGORIES);
        $applications = collect(NdpiService::CATEGORIES)->flatten()->sort()->values()->toArray();

        return Inertia::render('Applications/Policies', [
            'node' => $node->only('id', 'name', 'host'),
            'policies' => $policies,
            'categories' => $categories,
            'applications' => $applications,
        ]);
    }

    /**
     * Store a new application policy.
     */
    public function storePolicy(Request $request)
    {
        $request->validate([
            'name' => 'required|string|max:255',
            'application' => 'nullable|string|max:255',
            'category' => 'nullable|string|max:255',
            'action' => 'required|in:block,allow,throttle',
            'bandwidth_limit' => 'nullable|required_if:action,throttle|string|max:50',
            'group_name' => 'nullable|string|max:255',
            'schedule' => 'nullable|string|max:255',
            'priority' => 'nullable|integer|min:1|max:10000',
            'enabled' => 'boolean',
            'description' => 'nullable|string|max:1000',
        ]);

        $node = $this->getActiveNode();

        if (!$node) {
            return back()->with('error', 'No active node.');
        }

        // Must specify at least application or category
        if (!$request->application && !$request->category) {
            return back()->with('error', 'Please specify either an application or a category.');
        }

        ApplicationPolicy::create([
            'node_id' => $node->id,
            'name' => $request->name,
            'application' => $request->application ?: null,
            'category' => $request->category ?: null,
            'action' => $request->action,
            'bandwidth_limit' => $request->action === 'throttle' ? $request->bandwidth_limit : null,
            'group_name' => $request->group_name ?: null,
            'schedule' => $request->schedule ?: null,
            'priority' => $request->priority ?? 100,
            'enabled' => $request->boolean('enabled', true),
            'description' => $request->description,
        ]);

        $this->audit($node, 'set', ['application-policy', $request->name]);

        return back()->with('success', "Application policy '{$request->name}' created.");
    }

    /**
     * Update an existing application policy.
     */
    public function updatePolicy(Request $request, int $id)
    {
        $request->validate([
            'name' => 'required|string|max:255',
            'application' => 'nullable|string|max:255',
            'category' => 'nullable|string|max:255',
            'action' => 'required|in:block,allow,throttle',
            'bandwidth_limit' => 'nullable|required_if:action,throttle|string|max:50',
            'group_name' => 'nullable|string|max:255',
            'schedule' => 'nullable|string|max:255',
            'priority' => 'nullable|integer|min:1|max:10000',
            'enabled' => 'boolean',
            'description' => 'nullable|string|max:1000',
        ]);

        $node = $this->getActiveNode();
        $policy = ApplicationPolicy::where('node_id', $node->id)->findOrFail($id);

        $policy->update([
            'name' => $request->name,
            'application' => $request->application ?: null,
            'category' => $request->category ?: null,
            'action' => $request->action,
            'bandwidth_limit' => $request->action === 'throttle' ? $request->bandwidth_limit : null,
            'group_name' => $request->group_name ?: null,
            'schedule' => $request->schedule ?: null,
            'priority' => $request->priority ?? 100,
            'enabled' => $request->boolean('enabled', true),
            'description' => $request->description,
        ]);

        $this->audit($node, 'set', ['application-policy', $request->name]);

        return back()->with('success', "Application policy '{$request->name}' updated.");
    }

    /**
     * Delete an application policy.
     */
    public function destroyPolicy(int $id)
    {
        $node = $this->getActiveNode();
        $policy = ApplicationPolicy::where('node_id', $node->id)->findOrFail($id);
        $name = $policy->name;
        $policy->delete();

        $this->audit($node, 'delete', ['application-policy', $name]);

        return back()->with('success', "Application policy '{$name}' deleted.");
    }

    /**
     * Toggle a policy's enabled state.
     */
    public function togglePolicy(int $id)
    {
        $node = $this->getActiveNode();
        $policy = ApplicationPolicy::where('node_id', $node->id)->findOrFail($id);

        $policy->update(['enabled' => !$policy->enabled]);

        $state = $policy->enabled ? 'enabled' : 'disabled';
        $this->audit($node, 'set', ['application-policy', $policy->name, $state]);

        return back()->with('success', "Policy '{$policy->name}' {$state}.");
    }

    // --- Private helpers ---

    private function buildCategoryBreakdown(array $apps): array
    {
        $categories = [];
        foreach ($apps as $app) {
            $cat = $app['category'] ?? 'Other';
            if (!isset($categories[$cat])) {
                $categories[$cat] = ['category' => $cat, 'bytes' => 0, 'flows' => 0, 'app_count' => 0];
            }
            $categories[$cat]['bytes'] += ($app['bytes_sent'] ?? 0) + ($app['bytes_rcvd'] ?? 0);
            $categories[$cat]['flows'] += $app['flows'] ?? 0;
            $categories[$cat]['app_count']++;
        }

        usort($categories, fn($a, $b) => $b['bytes'] - $a['bytes']);

        return array_values($categories);
    }

    private function getStoredTopApps(int $nodeId): array
    {
        return ApplicationTraffic::where('node_id', $nodeId)
            ->where('sampled_at', '>=', now()->subHour())
            ->whereNull('src_ip')
            ->select('application', 'category')
            ->selectRaw('SUM(bytes_in) as bytes_rcvd')
            ->selectRaw('SUM(bytes_out) as bytes_sent')
            ->selectRaw('SUM(flows) as flows')
            ->groupBy('application', 'category')
            ->orderByRaw('SUM(bytes_in) + SUM(bytes_out) DESC')
            ->limit(20)
            ->get()
            ->map(fn($r) => [
                'application' => $r->application,
                'category' => $r->category,
                'bytes_sent' => (int) $r->bytes_sent,
                'bytes_rcvd' => (int) $r->bytes_rcvd,
                'flows' => (int) $r->flows,
            ])
            ->toArray();
    }

    private function getStoredTopTalkers(int $nodeId): array
    {
        return ApplicationTraffic::where('node_id', $nodeId)
            ->where('sampled_at', '>=', now()->subHour())
            ->whereNotNull('src_ip')
            ->select('src_ip as ip')
            ->selectRaw('SUM(bytes_in) as bytes_rcvd')
            ->selectRaw('SUM(bytes_out) as bytes_sent')
            ->selectRaw('SUM(flows) as flows')
            ->groupBy('src_ip')
            ->orderByRaw('SUM(bytes_in) + SUM(bytes_out) DESC')
            ->limit(10)
            ->get()
            ->map(fn($r) => [
                'ip' => $r->ip,
                'bytes_sent' => (int) $r->bytes_sent,
                'bytes_rcvd' => (int) $r->bytes_rcvd,
                'flows' => (int) $r->flows,
            ])
            ->toArray();
    }

    private function getStoredTimeline(int $nodeId): array
    {
        return ApplicationTraffic::where('node_id', $nodeId)
            ->where('sampled_at', '>=', now()->subDay())
            ->whereNull('src_ip')
            ->selectRaw("date_trunc('hour', sampled_at) as hour, application, SUM(bytes_in + bytes_out) as total_bytes")
            ->groupBy('hour', 'application')
            ->orderBy('hour')
            ->get()
            ->groupBy('hour')
            ->map(function ($group, $hour) {
                $point = ['timestamp' => $hour, 'label' => date('H:i', strtotime($hour))];
                foreach ($group as $row) {
                    $point[$row->application] = (int) $row->total_bytes;
                }
                return $point;
            })
            ->values()
            ->toArray();
    }

    private function getStoredUserApps(int $nodeId): array
    {
        $results = ApplicationTraffic::where('node_id', $nodeId)
            ->where('sampled_at', '>=', now()->subHour())
            ->whereNotNull('src_ip')
            ->select('src_ip', 'application')
            ->selectRaw('SUM(bytes_in + bytes_out) as total_bytes')
            ->groupBy('src_ip', 'application')
            ->orderByRaw('SUM(bytes_in + bytes_out) DESC')
            ->get();

        $users = [];
        foreach ($results as $row) {
            $ip = $row->src_ip;
            if (!isset($users[$ip])) {
                $users[$ip] = ['name' => $ip, 'apps' => []];
            }
            $users[$ip]['apps'][$row->application] = (int) $row->total_bytes;
        }

        return $users;
    }
}
