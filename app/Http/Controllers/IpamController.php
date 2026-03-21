<?php

namespace App\Http\Controllers;

use App\Models\IpAllocation;
use App\Models\Node;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;

class IpamController extends Controller
{
    public function index()
    {
        $subnets = IpAllocation::selectRaw('subnet, COUNT(*) as count, MAX(node_id) as node_id')
            ->groupBy('subnet')
            ->orderBy('subnet')
            ->get()
            ->map(function ($row) {
                $node = $row->node_id ? Node::find($row->node_id) : null;
                return [
                    'subnet' => $row->subnet,
                    'count' => $row->count,
                    'node_name' => $node?->name,
                    'node_id' => $row->node_id,
                ];
            });

        $recent = IpAllocation::with('node')
            ->orderByDesc('updated_at')
            ->limit(20)
            ->get()
            ->map(fn ($a) => [
                'id' => $a->id,
                'ip_address' => $a->ip_address,
                'subnet' => $a->subnet,
                'hostname' => $a->hostname,
                'interface' => $a->interface,
                'type' => $a->type,
                'description' => $a->description,
                'node_name' => $a->node?->name,
                'node_id' => $a->node_id,
                'last_seen_at' => $a->last_seen_at?->toIso8601String(),
                'created_at' => $a->created_at->toIso8601String(),
            ]);

        $conflicts = $this->findConflicts();

        return Inertia::render('Ipam/Index', [
            'subnets' => $subnets,
            'recent' => $recent,
            'conflictCount' => count($conflicts),
            'nodes' => Node::all()->map(fn ($n) => $n->only('id', 'name')),
        ]);
    }

    public function search(Request $request): JsonResponse
    {
        $request->validate(['q' => 'required|string|min:1']);
        $q = $request->input('q');

        $results = IpAllocation::with('node')
            ->where(function ($query) use ($q) {
                $query->where('ip_address', 'like', "%{$q}%")
                    ->orWhere('hostname', 'like', "%{$q}%")
                    ->orWhere('description', 'like', "%{$q}%");
            })
            ->orderBy('ip_address')
            ->limit(100)
            ->get()
            ->map(fn ($a) => [
                'id' => $a->id,
                'ip_address' => $a->ip_address,
                'subnet' => $a->subnet,
                'hostname' => $a->hostname,
                'interface' => $a->interface,
                'type' => $a->type,
                'description' => $a->description,
                'node_name' => $a->node?->name,
                'node_id' => $a->node_id,
                'last_seen_at' => $a->last_seen_at?->toIso8601String(),
            ]);

        return response()->json($results);
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'subnet' => 'required|string',
            'ip_address' => 'required|ip',
            'hostname' => 'nullable|string|max:255',
            'type' => 'required|string|in:static,dhcp,vip,loopback,manual',
            'description' => 'nullable|string',
            'node_id' => 'nullable|exists:nodes,id',
        ]);

        $validated['created_by'] = auth()->id();
        $validated['last_seen_at'] = now();

        $allocation = IpAllocation::create($validated);

        return response()->json($allocation, 201);
    }

    public function update(Request $request, $id): JsonResponse
    {
        $allocation = IpAllocation::findOrFail($id);

        $validated = $request->validate([
            'subnet' => 'sometimes|string',
            'ip_address' => 'sometimes|ip',
            'hostname' => 'nullable|string|max:255',
            'type' => 'sometimes|string|in:static,dhcp,vip,loopback,manual',
            'description' => 'nullable|string',
            'node_id' => 'nullable|exists:nodes,id',
        ]);

        $allocation->update($validated);

        return response()->json($allocation);
    }

    public function destroy($id): JsonResponse
    {
        $allocation = IpAllocation::findOrFail($id);
        $allocation->delete();

        return response()->json(['message' => 'Deleted']);
    }

    public function subnetDetail(Request $request): JsonResponse
    {
        $request->validate(['subnet' => 'required|string']);
        $subnet = $request->input('subnet');

        $allocations = IpAllocation::with('node')
            ->where('subnet', $subnet)
            ->orderBy('ip_address')
            ->get()
            ->map(fn ($a) => [
                'id' => $a->id,
                'ip_address' => $a->ip_address,
                'hostname' => $a->hostname,
                'interface' => $a->interface,
                'type' => $a->type,
                'description' => $a->description,
                'node_name' => $a->node?->name,
                'node_id' => $a->node_id,
                'last_seen_at' => $a->last_seen_at?->toIso8601String(),
            ]);

        // Calculate utilization
        $totalIps = $this->calculateTotalIps($subnet);
        $allocated = $allocations->count();
        $available = max(0, $totalIps - $allocated);
        $utilization = $totalIps > 0 ? round(($allocated / $totalIps) * 100, 1) : 0;

        return response()->json([
            'subnet' => $subnet,
            'allocations' => $allocations,
            'total_ips' => $totalIps,
            'allocated' => $allocated,
            'available' => $available,
            'utilization' => $utilization,
        ]);
    }

    public function conflicts(): JsonResponse
    {
        return response()->json($this->findConflicts());
    }

    private function findConflicts(): array
    {
        $duplicates = IpAllocation::selectRaw('ip_address, COUNT(DISTINCT node_id) as node_count')
            ->whereNotNull('node_id')
            ->groupBy('ip_address')
            ->havingRaw('COUNT(DISTINCT node_id) > 1')
            ->get();

        $conflicts = [];
        foreach ($duplicates as $dup) {
            $entries = IpAllocation::with('node')
                ->where('ip_address', $dup->ip_address)
                ->get()
                ->map(fn ($a) => [
                    'id' => $a->id,
                    'ip_address' => $a->ip_address,
                    'subnet' => $a->subnet,
                    'interface' => $a->interface,
                    'node_name' => $a->node?->name,
                    'node_id' => $a->node_id,
                ]);
            $conflicts[] = [
                'ip_address' => $dup->ip_address,
                'node_count' => $dup->node_count,
                'entries' => $entries,
            ];
        }

        return $conflicts;
    }

    private function calculateTotalIps(string $subnet): int
    {
        $parts = explode('/', $subnet);
        if (count($parts) !== 2) {
            return 0;
        }
        $prefix = (int) $parts[1];
        if ($prefix >= 31) {
            return $prefix === 32 ? 1 : 2;
        }
        return pow(2, 32 - $prefix) - 2; // subtract network + broadcast
    }
}
