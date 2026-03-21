<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\InteractsWithVyos;
use App\Models\Node;
use Illuminate\Http\JsonResponse;
use Inertia\Inertia;

class NocController extends Controller
{
    use InteractsWithVyos;

    public function index()
    {
        $nodes = Node::all()->map(fn ($node) => $node->only('id', 'name', 'host', 'location'));

        return Inertia::render('Noc', [
            'nodes' => $nodes,
        ]);
    }

    public function status(): JsonResponse
    {
        $nodes = Node::all();
        $statuses = [];

        foreach ($nodes as $node) {
            $status = [
                'id' => $node->id,
                'name' => $node->name,
                'host' => $node->host,
                'location' => $node->location,
                'online' => false,
                'uptime' => null,
                'cpu' => null,
                'memory' => null,
                'interfaces' => null,
                'bgp' => null,
                'ntp' => null,
                'version' => null,
                'vpn_tunnels' => null,
                'wireguard_peers' => null,
                'firewall_drops' => null,
                'error' => null,
                'checked_at' => now()->toIso8601String(),
            ];

            try {
                $client = $node->makeClient(10);

                $status['online'] = true;

                // Uptime + CPU load
                try {
                    $result = $client->show(['system', 'uptime']);
                    $raw = $result['data'] ?? '';
                    $status['uptime'] = $raw;
                    $status['cpu'] = $this->parseCpuFromUptime($raw);
                } catch (\Exception $e) {
                    // non-critical
                }

                // Memory
                try {
                    $result = $client->show(['system', 'memory']);
                    $status['memory'] = $this->parseMemory($result['data'] ?? '');
                } catch (\Exception $e) {
                    // non-critical
                }

                // Interfaces
                try {
                    $result = $client->show(['interfaces']);
                    $interfaces = $this->parseInterfaceList($result['data'] ?? '');
                    $total = count($interfaces);
                    $up = count(array_filter($interfaces, fn ($i) => $i['state'] === 'u/u'));
                    $status['interfaces'] = [
                        'total' => $total,
                        'up' => $up,
                    ];
                } catch (\Exception $e) {
                    // non-critical
                }

                // BGP summary
                try {
                    $result = $client->show(['ip', 'bgp', 'summary']);
                    $raw = $result['data'] ?? '';
                    $bgp = $this->parseBgpSummary($raw);
                    if ($bgp) {
                        $status['bgp'] = $bgp;
                    }
                } catch (\Exception $e) {
                    // BGP not configured — ignore
                }

                // NTP status
                try {
                    $result = $client->show(['ntp']);
                    $raw = $result['data'] ?? '';
                    $status['ntp'] = $this->parseNtpStatus($raw);
                } catch (\Exception $e) {
                    // non-critical
                }

                // Version
                try {
                    $result = $client->show(['version']);
                    $raw = $result['data'] ?? '';
                    $status['version'] = $this->parseVersion($raw);
                } catch (\Exception $e) {
                    // non-critical
                }

                // VPN IPsec tunnel count
                try {
                    $result = $client->show(['vpn', 'ipsec', 'sa']);
                    $raw = $result['data'] ?? '';
                    $status['vpn_tunnels'] = $this->countIpsecTunnels($raw);
                } catch (\Exception $e) {
                    // non-critical
                }

                // WireGuard peers
                try {
                    $result = $client->show(['wireguard']);
                    $raw = $result['data'] ?? '';
                    $status['wireguard_peers'] = $this->countWireguardPeers($raw);
                } catch (\Exception $e) {
                    // non-critical
                }

                // Firewall drops
                try {
                    $result = $client->show(['firewall', 'statistics']);
                    $raw = $result['data'] ?? '';
                    $status['firewall_drops'] = $this->parseFirewallDrops($raw);
                } catch (\Exception $e) {
                    // non-critical
                }

            } catch (\Exception $e) {
                $status['online'] = false;
                $status['error'] = $e->getMessage();
            }

            $statuses[] = $status;
        }

        return response()->json($statuses);
    }

    public function topology(): JsonResponse
    {
        $nodes = Node::all();
        $nodesData = [];
        $links = [];
        $wireguardEndpoints = []; // nodeId => [endpoint IPs from WG peers]

        foreach ($nodes as $node) {
            $nodesData[] = [
                'id' => $node->id,
                'name' => $node->name,
                'host' => $node->host,
                'location' => $node->location ?? '',
                'lat' => $node->latitude ? (float) $node->latitude : null,
                'lng' => $node->longitude ? (float) $node->longitude : null,
                'contact_name' => $node->contact_name ?? '',
                'contact_email' => $node->contact_email ?? '',
                'contact_phone' => $node->contact_phone ?? '',
                'notes' => $node->notes ?? '',
            ];

            // Try to get WireGuard peer endpoints for link detection
            try {
                $client = $node->makeClient(8);

                $result = $client->show(['wireguard']);
                $raw = $result['data'] ?? '';
                $wireguardEndpoints[$node->id] = $this->extractWireguardEndpoints($raw);
            } catch (\Exception $e) {
                $wireguardEndpoints[$node->id] = [];
            }
        }

        // Build links by matching WireGuard peer endpoints to known node hosts
        $nodeHostMap = []; // host IP => node ID
        foreach ($nodes as $node) {
            // Strip port from host if present
            $host = parse_url('https://' . $node->host, PHP_URL_HOST) ?? $node->host;
            $nodeHostMap[$host] = $node->id;
        }

        $seenLinks = [];
        foreach ($wireguardEndpoints as $fromNodeId => $endpoints) {
            foreach ($endpoints as $ep) {
                $epHost = $ep['host'] ?? '';
                if (isset($nodeHostMap[$epHost])) {
                    $toNodeId = $nodeHostMap[$epHost];
                    if ($toNodeId === $fromNodeId) {
                        continue;
                    }
                    $linkKey = min($fromNodeId, $toNodeId) . '-' . max($fromNodeId, $toNodeId);
                    if (!isset($seenLinks[$linkKey])) {
                        $seenLinks[$linkKey] = true;
                        $links[] = [
                            'from' => $fromNodeId,
                            'to' => $toNodeId,
                            'type' => 'wireguard',
                            'status' => $ep['latest_handshake'] ? 'up' : 'unknown',
                        ];
                    }
                }
            }
        }

        return response()->json([
            'nodes' => $nodesData,
            'links' => $links,
        ]);
    }

    /**
     * Parse NTP status output.
     */
    private function parseNtpStatus(string $raw): array
    {
        $synced = str_contains($raw, '*') || str_contains($raw, 'Leap status     : Normal');
        $server = '';
        if (preg_match('/^\*(\S+)/m', $raw, $m)) {
            $server = $m[1];
        }
        return ['synced' => $synced, 'server' => $server];
    }

    /**
     * Parse VyOS version string from show version output.
     */
    private function parseVersion(string $raw): string
    {
        if (preg_match('/Version:\s+VyOS\s+(\S+)/i', $raw, $m)) {
            return $m[1];
        }
        return '';
    }

    /**
     * Count established IPsec tunnels.
     */
    private function countIpsecTunnels(string $raw): int
    {
        if (empty($raw)) {
            return 0;
        }
        // Count ESTABLISHED or INSTALLED entries
        return preg_match_all('/ESTABLISHED|INSTALLED/i', $raw);
    }

    /**
     * Count WireGuard active peers (those with a recent handshake).
     */
    private function countWireguardPeers(string $raw): int
    {
        if (empty($raw)) {
            return 0;
        }
        return preg_match_all('/peer:\s+/i', $raw);
    }

    /**
     * Parse firewall dropped packet count.
     */
    private function parseFirewallDrops(string $raw): int
    {
        if (empty($raw)) {
            return 0;
        }
        $total = 0;
        // Match drop counters — various formats
        if (preg_match_all('/(?:drop|reject)\S*\s+(\d+)\s+packets/i', $raw, $matches)) {
            foreach ($matches[1] as $count) {
                $total += (int) $count;
            }
        }
        return $total;
    }

    /**
     * Extract WireGuard peer endpoint info for topology link detection.
     */
    private function extractWireguardEndpoints(string $raw): array
    {
        $endpoints = [];
        if (empty($raw)) {
            return $endpoints;
        }

        // Parse endpoint lines like "endpoint: 1.2.3.4:51820"
        $blocks = preg_split('/peer:\s+\S+/', $raw);
        foreach ($blocks as $block) {
            if (preg_match('/endpoint:\s+(\S+):(\d+)/', $block, $m)) {
                $hasHandshake = preg_match('/latest handshake:\s+(?!None)/', $block);
                $endpoints[] = [
                    'host' => $m[1],
                    'port' => (int) $m[2],
                    'latest_handshake' => (bool) $hasHandshake,
                ];
            }
        }

        return $endpoints;
    }

    /**
     * Parse CPU load from "show system uptime" output.
     */
    private function parseCpuFromUptime(string $output): array
    {
        $load1 = 0;
        $load5 = 0;
        $load15 = 0;

        if (preg_match('/1\s+minute:\s+([\d.]+)%/', $output, $m)) {
            $load1 = (float) $m[1];
        }
        if (preg_match('/5\s+minutes?:\s+([\d.]+)%/', $output, $m)) {
            $load5 = (float) $m[1];
        }
        if (preg_match('/15\s+minutes?:\s+([\d.]+)%/', $output, $m)) {
            $load15 = (float) $m[1];
        }

        return [
            'percent' => $load1,
            'load1' => $load1,
            'load5' => $load5,
            'load15' => $load15,
        ];
    }

    /**
     * Parse "show system memory" output.
     */
    private function parseMemory(string $output): array
    {
        $values = [];
        foreach (['Total', 'Used', 'Free', 'Buffers', 'Cached'] as $key) {
            if (preg_match('/' . $key . ':\s+([\d.]+)\s*(GB|MB|KB|B)?/i', $output, $m)) {
                $val = (float) $m[1];
                $unit = strtoupper($m[2] ?? 'KB');
                $values[strtolower($key)] = match ($unit) {
                    'GB' => $val * 1024,
                    'MB' => $val,
                    'KB' => $val / 1024,
                    default => $val / (1024 * 1024),
                };
            }
        }

        if (empty($values) || !isset($values['total'])) {
            return ['error' => 'Could not parse memory output'];
        }

        $total = $values['total'];
        $used = $values['used'] ?? 0;
        $percent = $total > 0 ? round(($used / $total) * 100, 1) : 0;

        return [
            'total' => round($total),
            'used' => round($used),
            'free' => round($values['free'] ?? 0),
            'percent' => $percent,
            'total_human' => $this->humanizeMemory($total),
            'used_human' => $this->humanizeMemory($used),
        ];
    }

    private function humanizeMemory(float $mb): string
    {
        if ($mb >= 1024) {
            return round($mb / 1024, 1) . ' GB';
        }
        return round($mb) . ' MB';
    }

    /**
     * Parse VyOS "show interfaces" text output into structured data.
     */
    protected function parseInterfaceList(string $output): array
    {
        if (empty($output)) {
            return [];
        }

        $lines = explode("\n", trim($output));
        $interfaces = [];

        foreach ($lines as $line) {
            if (empty(trim($line)) || str_starts_with(trim($line), '---') || str_starts_with(trim($line), 'Codes:')) {
                continue;
            }
            if (preg_match('/^Interface\s+IP\s+Address/i', trim($line))) {
                continue;
            }

            if (preg_match('/^(\S+)\s+(\S+)\s+(\S+)\s+(\S+)\s+(\d+)\s+(\S+)\s*(.*)?$/', $line, $m)) {
                $interfaces[] = [
                    'name' => $m[1],
                    'state' => $m[6],
                ];
            }
        }

        return $interfaces;
    }

    /**
     * Parse BGP summary text into structured data.
     */
    private function parseBgpSummary(string $raw): ?array
    {
        if (empty($raw)) {
            return null;
        }

        $lines = explode("\n", trim($raw));
        $neighbors = [];
        $localAs = '';

        foreach ($lines as $line) {
            $asMatch = null;
            if (preg_match('/local AS number (\d+)/i', $line, $asMatch)) {
                $localAs = $asMatch[1];
            }

            if (preg_match('/^(\d+\.\d+\.\d+\.\d+)\s+(\d+)\s+(\d+)\s+(\d+)\s+(\d+)\s+\S+\s+\S+\s+\S+\s+\S+\s+(.+)$/', $line, $nbMatch)) {
                $stateOrPfx = trim($nbMatch[6]);
                $isEstablished = preg_match('/^\d+$/', $stateOrPfx);
                $neighbors[] = [
                    'established' => (bool) $isEstablished,
                ];
            }
        }

        if (count($neighbors) === 0) {
            return null;
        }

        return [
            'localAs' => $localAs,
            'established' => count(array_filter($neighbors, fn ($n) => $n['established'])),
            'total' => count($neighbors),
        ];
    }
}
