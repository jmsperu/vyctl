<?php

namespace App\Http\Controllers;

use App\Models\RemediationLog;
use App\Models\RemediationRule;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class RemediationController extends Controller
{
    public function index(Request $request): Response
    {
        $rules = RemediationRule::with(['node:id,name', 'creator:id,name'])
            ->orderByDesc('created_at')
            ->get();

        $recentLogs = RemediationLog::with(['rule:id,name', 'node:id,name'])
            ->orderByDesc('created_at')
            ->limit(100)
            ->get();

        $nodes = \App\Models\Node::select('id', 'name')->get();

        return Inertia::render('Remediation/Index', [
            'rules' => $rules,
            'recentLogs' => $recentLogs,
            'nodes' => $nodes,
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'alert_metric' => 'required|string|max:255',
            'alert_severity' => 'nullable|string|max:50',
            'node_id' => 'nullable|exists:nodes,id',
            'action_type' => 'required|in:run_command,restart_service,failover_route,notify_only',
            'action_config' => 'required|array',
            'cooldown_minutes' => 'integer|min:1|max:1440',
            'enabled' => 'boolean',
        ]);

        $rule = RemediationRule::create([
            ...$validated,
            'created_by' => $request->user()->id,
        ]);

        $rule->load(['node:id,name', 'creator:id,name']);

        return response()->json($rule, 201);
    }

    public function update(Request $request, int $id): JsonResponse
    {
        $rule = RemediationRule::findOrFail($id);

        $validated = $request->validate([
            'name' => 'sometimes|string|max:255',
            'alert_metric' => 'sometimes|string|max:255',
            'alert_severity' => 'nullable|string|max:50',
            'node_id' => 'nullable|exists:nodes,id',
            'action_type' => 'sometimes|in:run_command,restart_service,failover_route,notify_only',
            'action_config' => 'sometimes|array',
            'cooldown_minutes' => 'sometimes|integer|min:1|max:1440',
            'enabled' => 'sometimes|boolean',
        ]);

        $rule->update($validated);

        return response()->json($rule);
    }

    public function destroy(int $id): JsonResponse
    {
        $rule = RemediationRule::findOrFail($id);
        $rule->delete();

        return response()->json(['message' => 'Rule deleted.']);
    }

    public function logs(Request $request): JsonResponse
    {
        $query = RemediationLog::with(['rule:id,name', 'node:id,name'])
            ->orderByDesc('created_at');

        if ($request->has('rule_id')) {
            $query->where('rule_id', $request->rule_id);
        }
        if ($request->has('node_id')) {
            $query->where('node_id', $request->node_id);
        }
        if ($request->has('status')) {
            $query->where('status', $request->status);
        }

        $logs = $query->paginate(50);

        return response()->json($logs);
    }
}
