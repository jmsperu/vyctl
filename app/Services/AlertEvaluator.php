<?php

namespace App\Services;

use App\Models\AlertHistory;
use App\Models\AlertRule;
use App\Models\InAppNotification;
use App\Models\MaintenanceWindow;
use App\Models\Node;
use App\Models\NotificationChannel;
use App\Models\RemediationLog;
use App\Models\RemediationRule;
use App\Services\Vyos\VyosClient;
use Illuminate\Support\Facades\Log;

class AlertEvaluator
{
    private AlertNotifier $notifier;
    private WebPushService $webPush;

    public function __construct(AlertNotifier $notifier, WebPushService $webPush)
    {
        $this->notifier = $notifier;
        $this->webPush = $webPush;
    }

    public function evaluateAll(): void
    {
        $rules = AlertRule::where('enabled', true)->get();
        $nodes = Node::all();

        foreach ($rules as $rule) {
            $targetNodes = $rule->node_id ? [$nodes->find($rule->node_id)] : $nodes->all();
            foreach (array_filter($targetNodes) as $node) {
                if (MaintenanceWindow::isNodeInMaintenance($node->id)) {
                    continue;
                }
                $this->evaluateRule($rule, $node);
            }
        }
    }

    private function evaluateRule(AlertRule $rule, Node $node): void
    {
        // Check cooldown
        if ($rule->last_triggered_at && $rule->last_triggered_at->diffInMinutes(now()) < $rule->cooldown_minutes) {
            return;
        }

        $value = $this->getMetricValue($rule->metric, $node);
        if ($value === null) {
            return;
        }

        $triggered = $this->compareValue($value, $rule->operator, $rule->threshold);

        if ($triggered) {
            $this->fireAlert($rule, $node, $value);
        }
    }

    private function getMetricValue(string $metric, Node $node): ?float
    {
        try {
            $client = new VyosClient(
                $node->host,
                (int) $node->port,
                $node->api_key,
                $node->verify_ssl,
                10
            );

            return match ($metric) {
                'cpu' => $this->getCpuMetric($client),
                'memory' => $this->getMemoryMetric($client),
                'interface_down' => $this->getInterfaceDownMetric($client),
                'bgp_session_down' => $this->getBgpDownMetric($client),
                'node_offline' => $this->getNodeOfflineMetric($client),
                'ntp_unsync' => $this->getNtpUnsyncMetric($client),
                'vpn_tunnel_down' => $this->getVpnTunnelDownMetric($client),
                'wireguard_peer_down' => $this->getWireguardPeerDownMetric($client),
                'firewall_drops' => $this->getFirewallDropsMetric($client),
                'disk_usage' => $this->getDiskUsageMetric($client),
                default => null,
            };
        } catch (\Exception $e) {
            // If we can't connect and metric is node_offline, return 1
            if ($metric === 'node_offline') {
                return 1;
            }
            Log::debug('AlertEvaluator: Failed to get metric', [
                'metric' => $metric,
                'node' => $node->name,
                'error' => $e->getMessage(),
            ]);
            return null;
        }
    }

    private function getCpuMetric(VyosClient $client): ?float
    {
        $result = $client->show(['system', 'uptime']);
        $raw = $result['data'] ?? '';
        if (preg_match('/1\s+minute:\s+([\d.]+)%/', $raw, $m)) {
            return (float) $m[1];
        }
        return null;
    }

    private function getMemoryMetric(VyosClient $client): ?float
    {
        $result = $client->show(['system', 'memory']);
        $raw = $result['data'] ?? '';

        $total = null;
        $used = null;
        if (preg_match('/Total:\s+([\d.]+)\s*(GB|MB|KB|B)?/i', $raw, $m)) {
            $total = $this->toMb((float) $m[1], strtoupper($m[2] ?? 'KB'));
        }
        if (preg_match('/Used:\s+([\d.]+)\s*(GB|MB|KB|B)?/i', $raw, $m)) {
            $used = $this->toMb((float) $m[1], strtoupper($m[2] ?? 'KB'));
        }

        if ($total && $total > 0 && $used !== null) {
            return round(($used / $total) * 100, 1);
        }
        return null;
    }

    private function toMb(float $val, string $unit): float
    {
        return match ($unit) {
            'GB' => $val * 1024,
            'MB' => $val,
            'KB' => $val / 1024,
            default => $val / (1024 * 1024),
        };
    }

    private function getInterfaceDownMetric(VyosClient $client): ?float
    {
        $result = $client->show(['interfaces']);
        $raw = $result['data'] ?? '';
        if (empty($raw)) {
            return null;
        }

        $lines = explode("\n", trim($raw));
        $downCount = 0;

        foreach ($lines as $line) {
            if (empty(trim($line)) || str_starts_with(trim($line), '---') || str_starts_with(trim($line), 'Codes:')) {
                continue;
            }
            if (preg_match('/^Interface\s+IP\s+Address/i', trim($line))) {
                continue;
            }
            if (preg_match('/^(\S+)\s+(\S+)\s+(\S+)\s+(\S+)\s+(\d+)\s+(\S+)/', $line, $m)) {
                if ($m[6] !== 'u/u') {
                    $downCount++;
                }
            }
        }

        return (float) $downCount;
    }

    private function getBgpDownMetric(VyosClient $client): ?float
    {
        $result = $client->show(['ip', 'bgp', 'summary']);
        $raw = $result['data'] ?? '';
        if (empty($raw)) {
            return null;
        }

        $lines = explode("\n", trim($raw));
        $downCount = 0;

        foreach ($lines as $line) {
            if (preg_match('/^(\d+\.\d+\.\d+\.\d+)\s+(\d+)\s+(\d+)\s+(\d+)\s+(\d+)\s+\S+\s+\S+\s+\S+\s+\S+\s+(.+)$/', $line, $m)) {
                $stateOrPfx = trim($m[6]);
                $isEstablished = preg_match('/^\d+$/', $stateOrPfx);
                if (!$isEstablished) {
                    $downCount++;
                }
            }
        }

        return (float) $downCount;
    }

    private function getNodeOfflineMetric(VyosClient $client): ?float
    {
        try {
            $client->show(['system', 'uptime']);
            return 0; // online
        } catch (\Exception $e) {
            return 1; // offline
        }
    }

    private function getNtpUnsyncMetric(VyosClient $client): ?float
    {
        $result = $client->show(['ntp']);
        $raw = $result['data'] ?? '';
        $synced = str_contains($raw, '*') || str_contains($raw, 'Leap status     : Normal');
        return $synced ? 0 : 1;
    }

    private function getVpnTunnelDownMetric(VyosClient $client): ?float
    {
        $result = $client->show(['vpn', 'ipsec', 'sa']);
        $raw = $result['data'] ?? '';
        if (empty($raw)) {
            return null;
        }

        // Count total tunnels minus established ones
        $totalTunnels = preg_match_all('/(?:CONNECTING|ESTABLISHED|INSTALLED|REKEYING|REKEYED)/i', $raw);
        $established = preg_match_all('/ESTABLISHED|INSTALLED/i', $raw);

        return (float) max(0, $totalTunnels - $established);
    }

    private function getWireguardPeerDownMetric(VyosClient $client): ?float
    {
        $result = $client->show(['wireguard']);
        $raw = $result['data'] ?? '';
        if (empty($raw)) {
            return null;
        }

        $totalPeers = preg_match_all('/peer:\s+/i', $raw);
        // Count peers with no recent handshake
        $blocks = preg_split('/peer:\s+\S+/', $raw);
        $activeCount = 0;
        foreach ($blocks as $block) {
            if (preg_match('/latest handshake:\s+(?!None)/', $block)) {
                $activeCount++;
            }
        }

        return (float) max(0, $totalPeers - $activeCount);
    }

    private function getFirewallDropsMetric(VyosClient $client): ?float
    {
        $result = $client->show(['firewall', 'statistics']);
        $raw = $result['data'] ?? '';
        if (empty($raw)) {
            return null;
        }

        $total = 0;
        if (preg_match_all('/(?:drop|reject)\S*\s+(\d+)\s+packets/i', $raw, $matches)) {
            foreach ($matches[1] as $count) {
                $total += (int) $count;
            }
        }

        return (float) $total;
    }

    private function getDiskUsageMetric(VyosClient $client): ?float
    {
        $result = $client->show(['system', 'storage']);
        $raw = $result['data'] ?? '';
        if (preg_match('/(\d+)%/', $raw, $m)) {
            return (float) $m[1];
        }
        return null;
    }

    private function compareValue(float $value, string $operator, ?float $threshold): bool
    {
        if ($threshold === null) {
            return false;
        }

        return match ($operator) {
            'gt' => $value > $threshold,
            'lt' => $value < $threshold,
            'eq' => abs($value - $threshold) < 0.001,
            'ne' => abs($value - $threshold) >= 0.001,
            default => false,
        };
    }

    private function fireAlert(AlertRule $rule, Node $node, float $value): void
    {
        $message = sprintf(
            '[%s] %s on %s: %s is %s (threshold: %s %s)',
            strtoupper($rule->severity),
            $rule->name,
            $node->name,
            $rule->metric,
            $value,
            $rule->operator,
            $rule->threshold
        );

        $channelIds = $rule->notification_channel_ids ?? [];
        $channels = NotificationChannel::whereIn('id', $channelIds)->where('enabled', true)->get();
        $notifiedChannels = [];

        foreach ($channels as $channel) {
            $sent = $this->notifier->send($channel, $message, $rule->severity);
            $notifiedChannels[] = [
                'id' => $channel->id,
                'name' => $channel->name,
                'type' => $channel->type,
                'success' => $sent,
            ];
        }

        $alertRecord = AlertHistory::create([
            'alert_rule_id' => $rule->id,
            'node_id' => $node->id,
            'severity' => $rule->severity,
            'metric' => $rule->metric,
            'value' => (string) $value,
            'threshold' => (string) $rule->threshold,
            'message' => $message,
            'notified_channels' => $notifiedChannels,
        ]);

        InAppNotification::create([
            'user_id' => null,
            'type' => 'alert',
            'title' => sprintf('[%s] %s on %s', strtoupper($rule->severity), $rule->name, $node->name),
            'body' => $message,
            'link' => '/alerting',
            'created_at' => now(),
        ]);

        // Send Web Push to all subscribed browsers
        try {
            $this->webPush->sendToAll(
                sprintf('[%s] %s on %s', strtoupper($rule->severity), $rule->name, $node->name),
                $message,
                '/alerting'
            );
        } catch (\Exception $e) {
            Log::debug('AlertEvaluator: WebPush send failed', ['error' => $e->getMessage()]);
        }

        $rule->update(['last_triggered_at' => now()]);

        // Check for auto-remediation rules
        $this->checkRemediation($rule, $node, $value, $alertRecord);
    }

    private function checkRemediation(AlertRule $alertRule, Node $node, float $value, AlertHistory $alertRecord): void
    {
        $remediationRules = RemediationRule::where('enabled', true)
            ->where('alert_metric', $alertRule->metric)
            ->where(function ($q) use ($alertRule) {
                $q->whereNull('alert_severity')
                  ->orWhere('alert_severity', $alertRule->severity);
            })
            ->where(function ($q) use ($node) {
                $q->whereNull('node_id')
                  ->orWhere('node_id', $node->id);
            })
            ->get();

        foreach ($remediationRules as $remRule) {
            // Check cooldown
            if ($remRule->last_triggered_at && $remRule->last_triggered_at->diffInMinutes(now()) < $remRule->cooldown_minutes) {
                RemediationLog::create([
                    'rule_id' => $remRule->id,
                    'node_id' => $node->id,
                    'alert_history_id' => $alertRecord->id,
                    'trigger_metric' => $alertRule->metric,
                    'trigger_value' => (string) $value,
                    'action_taken' => 'Skipped (cooldown active)',
                    'status' => 'skipped',
                    'created_at' => now(),
                ]);
                continue;
            }

            $this->executeRemediation($remRule, $node, $alertRule, $value, $alertRecord);
        }
    }

    private function executeRemediation(RemediationRule $remRule, Node $node, AlertRule $alertRule, float $value, AlertHistory $alertRecord): void
    {
        $actionTaken = '';
        $output = '';
        $status = 'success';

        try {
            $client = new VyosClient(
                $node->host,
                (int) $node->port,
                $node->api_key,
                $node->verify_ssl,
                30
            );

            $config = $remRule->action_config;

            switch ($remRule->action_type) {
                case 'run_command':
                    $commands = $config['commands'] ?? [];
                    $actionTaken = 'Executed commands: ' . implode('; ', (array) $commands);
                    $results = [];
                    foreach ((array) $commands as $cmd) {
                        $path = is_string($cmd) ? explode(' ', $cmd) : $cmd;
                        $result = $client->show($path);
                        $results[] = $result['data'] ?? 'OK';
                    }
                    $output = implode("\n", $results);
                    break;

                case 'restart_service':
                    $service = $config['service'] ?? '';
                    $actionTaken = "Restarted service: {$service}";
                    $result = $client->reset(['service', $service]);
                    $output = $result['data'] ?? 'OK';
                    break;

                case 'failover_route':
                    $prefix = $config['prefix'] ?? '';
                    $nextHop = $config['next_hop'] ?? '';
                    $actionTaken = "Failover route: {$prefix} via {$nextHop}";
                    $client->set(['protocols', 'static', 'route', $prefix, 'next-hop', $nextHop]);
                    $output = 'Route configured';
                    break;

                case 'notify_only':
                    $actionTaken = 'Notification only (no action taken)';
                    $output = 'OK';
                    break;

                default:
                    $actionTaken = "Unknown action type: {$remRule->action_type}";
                    $status = 'failed';
                    break;
            }
        } catch (\Exception $e) {
            $status = 'failed';
            $output = $e->getMessage();
            $actionTaken = $actionTaken ?: "Failed to execute {$remRule->action_type}";
            Log::error('Remediation failed', [
                'rule' => $remRule->name,
                'node' => $node->name,
                'error' => $e->getMessage(),
            ]);
        }

        RemediationLog::create([
            'rule_id' => $remRule->id,
            'node_id' => $node->id,
            'alert_history_id' => $alertRecord->id,
            'trigger_metric' => $alertRule->metric,
            'trigger_value' => (string) $value,
            'action_taken' => $actionTaken,
            'output' => $output,
            'status' => $status,
            'created_at' => now(),
        ]);

        $remRule->update([
            'last_triggered_at' => now(),
            'trigger_count' => $remRule->trigger_count + 1,
        ]);

        InAppNotification::create([
            'user_id' => null,
            'type' => 'remediation',
            'title' => "[Remediation] {$remRule->name} on {$node->name}",
            'body' => "{$actionTaken}. Status: {$status}",
            'link' => '/remediation',
            'created_at' => now(),
        ]);
    }
}
