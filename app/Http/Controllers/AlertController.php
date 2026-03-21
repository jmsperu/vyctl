<?php

namespace App\Http\Controllers;

use App\Models\AlertHistory;
use App\Models\AlertRule;
use App\Models\Node;
use App\Models\NotificationChannel;
use App\Services\AlertNotifier;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;

class AlertController extends Controller
{
    public function index()
    {
        $channels = NotificationChannel::orderBy('name')->get();
        $rules = AlertRule::with('node')->orderBy('name')->get();
        $history = AlertHistory::with(['alertRule', 'node', 'acknowledgedByUser'])
            ->orderByDesc('created_at')
            ->limit(50)
            ->get();
        $nodes = Node::orderBy('name')->get(['id', 'name']);

        return Inertia::render('Alerting', [
            'channels' => $channels,
            'rules' => $rules,
            'history' => $history,
            'nodes' => $nodes,
        ]);
    }

    public function storeChannel(Request $request): \Illuminate\Http\RedirectResponse
    {
        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'type' => 'required|in:slack,email,sms,webhook,xcobean_sms,twilio',
            'config' => 'required|array',
            'enabled' => 'boolean',
        ]);

        NotificationChannel::create($validated);

        return back()->with('success', 'Notification channel created.');
    }

    public function testChannel($id): JsonResponse
    {
        $channel = NotificationChannel::findOrFail($id);
        $notifier = new AlertNotifier();
        $success = $notifier->send($channel, 'This is a test alert from VyOS UI.', 'info');

        return response()->json([
            'success' => $success,
            'message' => $success ? 'Test notification sent successfully.' : 'Failed to send test notification.',
        ]);
    }

    public function destroyChannel($id): \Illuminate\Http\RedirectResponse
    {
        NotificationChannel::findOrFail($id)->delete();

        return back()->with('success', 'Notification channel deleted.');
    }

    public function storeRule(Request $request): \Illuminate\Http\RedirectResponse
    {
        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'description' => 'nullable|string',
            'metric' => 'required|string|in:cpu,memory,interface_down,bgp_session_down,node_offline,firewall_drops,disk_usage,vpn_tunnel_down,wireguard_peer_down,ntp_unsync,custom',
            'operator' => 'required|string|in:gt,lt,eq,ne',
            'threshold' => 'nullable|numeric',
            'duration_seconds' => 'integer|min:0',
            'node_id' => 'nullable|exists:nodes,id',
            'enabled' => 'boolean',
            'cooldown_minutes' => 'integer|min:1',
            'notification_channel_ids' => 'required|array',
            'notification_channel_ids.*' => 'exists:notification_channels,id',
            'severity' => 'required|in:critical,warning,info',
        ]);

        AlertRule::create($validated);

        return back()->with('success', 'Alert rule created.');
    }

    public function updateRule(Request $request, $id): \Illuminate\Http\RedirectResponse
    {
        $rule = AlertRule::findOrFail($id);

        $validated = $request->validate([
            'name' => 'sometimes|required|string|max:255',
            'description' => 'nullable|string',
            'metric' => 'sometimes|required|string|in:cpu,memory,interface_down,bgp_session_down,node_offline,firewall_drops,disk_usage,vpn_tunnel_down,wireguard_peer_down,ntp_unsync,custom',
            'operator' => 'sometimes|required|string|in:gt,lt,eq,ne',
            'threshold' => 'nullable|numeric',
            'duration_seconds' => 'integer|min:0',
            'node_id' => 'nullable|exists:nodes,id',
            'enabled' => 'boolean',
            'cooldown_minutes' => 'integer|min:1',
            'notification_channel_ids' => 'sometimes|required|array',
            'notification_channel_ids.*' => 'exists:notification_channels,id',
            'severity' => 'sometimes|required|in:critical,warning,info',
        ]);

        $rule->update($validated);

        return back()->with('success', 'Alert rule updated.');
    }

    public function destroyRule($id): \Illuminate\Http\RedirectResponse
    {
        AlertRule::findOrFail($id)->delete();

        return back()->with('success', 'Alert rule deleted.');
    }

    public function history(): JsonResponse
    {
        $history = AlertHistory::with(['alertRule', 'node', 'acknowledgedByUser'])
            ->orderByDesc('created_at')
            ->paginate(50);

        return response()->json($history);
    }

    public function acknowledge($id): JsonResponse
    {
        $alert = AlertHistory::findOrFail($id);
        $alert->update([
            'acknowledged' => true,
            'acknowledged_by' => auth()->id(),
            'acknowledged_at' => now(),
        ]);

        return response()->json(['success' => true, 'message' => 'Alert acknowledged.']);
    }

    public function resolve($id): JsonResponse
    {
        $alert = AlertHistory::findOrFail($id);
        $alert->update([
            'resolved' => true,
            'resolved_at' => now(),
        ]);

        return response()->json(['success' => true, 'message' => 'Alert resolved.']);
    }
}
