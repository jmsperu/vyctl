<?php

namespace App\Http\Controllers;

use App\Models\AlertHistory;
use App\Models\AlertRule;
use App\Models\Node;
use App\Models\NotificationChannel;
use App\Services\AlertNotifier;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;

class AlertController extends Controller
{
    public function index()
    {
        // Channel settings hold webhook URLs, tokens and passwords; never send them to the browser.
        $channels = NotificationChannel::orderBy('name')->get()->makeHidden('config');
        $rules = $this->scopedRules()->with('node')->orderBy('name')->get();
        $history = $this->scopedHistory()
            ->orderByDesc('created_at')
            ->limit(50)
            ->get();
        $nodes = $this->accessibleNodes()->orderBy('name')->get(['id', 'name']);

        return Inertia::render('Alerting', [
            'channels' => $channels,
            'rules' => $rules,
            'history' => $history,
            'nodes' => $nodes,
        ]);
    }

    public function storeChannel(Request $request): RedirectResponse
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
        $notifier = new AlertNotifier;
        $success = $notifier->send($channel, 'This is a test alert from VyOS UI.', 'info');

        return response()->json([
            'success' => $success,
            'message' => $success ? 'Test notification sent successfully.' : 'Failed to send test notification.',
        ]);
    }

    public function destroyChannel($id): RedirectResponse
    {
        NotificationChannel::findOrFail($id)->delete();

        return back()->with('success', 'Notification channel deleted.');
    }

    public function storeRule(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'description' => 'nullable|string',
            'metric' => 'required|string|in:cpu,memory,interface_down,bgp_session_down,node_offline,firewall_drops,disk_usage,vpn_tunnel_down,wireguard_peer_down,ntp_unsync,custom',
            'operator' => 'required|string|in:gt,lt,eq,ne',
            'threshold' => 'nullable|numeric',
            'duration_seconds' => 'integer|min:0',
            'node_id' => $this->nodeRule(),
            'enabled' => 'boolean',
            'cooldown_minutes' => 'integer|min:1',
            'notification_channel_ids' => 'required|array',
            'notification_channel_ids.*' => 'exists:notification_channels,id',
            'severity' => 'required|in:critical,warning,info',
        ], $this->nodeMessages());

        AlertRule::create($validated);

        return back()->with('success', 'Alert rule created.');
    }

    public function updateRule(Request $request, $id): RedirectResponse
    {
        $rule = $this->editableRules()->findOrFail($id);

        $validated = $request->validate([
            'name' => 'sometimes|required|string|max:255',
            'description' => 'nullable|string',
            'metric' => 'sometimes|required|string|in:cpu,memory,interface_down,bgp_session_down,node_offline,firewall_drops,disk_usage,vpn_tunnel_down,wireguard_peer_down,ntp_unsync,custom',
            'operator' => 'sometimes|required|string|in:gt,lt,eq,ne',
            'threshold' => 'nullable|numeric',
            'duration_seconds' => 'integer|min:0',
            'node_id' => $this->nodeRule(),
            'enabled' => 'boolean',
            'cooldown_minutes' => 'integer|min:1',
            'notification_channel_ids' => 'sometimes|required|array',
            'notification_channel_ids.*' => 'exists:notification_channels,id',
            'severity' => 'sometimes|required|in:critical,warning,info',
        ], $this->nodeMessages());

        $rule->update($validated);

        return back()->with('success', 'Alert rule updated.');
    }

    public function destroyRule($id): RedirectResponse
    {
        $this->editableRules()->findOrFail($id)->delete();

        return back()->with('success', 'Alert rule deleted.');
    }

    public function history(): JsonResponse
    {
        $history = $this->scopedHistory()
            ->orderByDesc('created_at')
            ->paginate(50);

        return response()->json($history);
    }

    public function acknowledge($id): JsonResponse
    {
        $alert = $this->scopedHistory()->findOrFail($id);
        $alert->update([
            'acknowledged' => true,
            'acknowledged_by' => auth()->id(),
            'acknowledged_at' => now(),
        ]);

        return response()->json(['success' => true, 'message' => 'Alert acknowledged.']);
    }

    public function resolve($id): JsonResponse
    {
        $alert = $this->scopedHistory()->findOrFail($id);
        $alert->update([
            'resolved' => true,
            'resolved_at' => now(),
        ]);

        return response()->json(['success' => true, 'message' => 'Alert resolved.']);
    }

    /**
     * Nodes the signed-in user can see: all for admins, their teams' nodes otherwise.
     */
    private function accessibleNodes(): Builder
    {
        return Node::accessibleBy(auth()->user());
    }

    /**
     * Alert history for the user's nodes. Admins also see alerts with no node.
     */
    private function scopedHistory(): Builder
    {
        $query = AlertHistory::with(['alertRule', 'node', 'acknowledgedByUser']);

        return auth()->user()->isAdmin()
            ? $query
            : $query->whereIn('node_id', $this->accessibleNodes()->select('id'));
    }

    /**
     * Rules for the user's nodes, plus global rules (no node), which apply to every node.
     */
    private function scopedRules(): Builder
    {
        $query = AlertRule::query();

        return auth()->user()->isAdmin()
            ? $query
            : $query->where(fn ($q) => $q->whereNull('node_id')
                ->orWhereIn('node_id', $this->accessibleNodes()->select('id')));
    }

    /**
     * Rules the user may change. A global rule (no node) fires on every team's
     * nodes, so only admins may change one.
     */
    private function editableRules(): Builder
    {
        return auth()->user()->isAdmin()
            ? AlertRule::query()
            : AlertRule::whereIn('node_id', $this->accessibleNodes()->select('id'));
    }

    /**
     * node_id must be one of the user's nodes. Only admins may leave it empty (global rule).
     */
    private function nodeRule(): array
    {
        return [
            auth()->user()->isAdmin() ? 'nullable' : 'required',
            Rule::in($this->accessibleNodes()->pluck('id')->all()),
        ];
    }

    private function nodeMessages(): array
    {
        return [
            'node_id.required' => 'Choose a node. Only admins can create rules for all nodes.',
            'node_id.in' => 'Choose one of your own nodes.',
        ];
    }
}
