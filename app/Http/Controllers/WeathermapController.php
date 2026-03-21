<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\InteractsWithVyos;
use App\Models\Node;
use App\Models\NodeMetric;
use Illuminate\Http\JsonResponse;
use Inertia\Inertia;

class WeathermapController extends Controller
{
    use InteractsWithVyos;

    public function index()
    {
        return Inertia::render('Weathermap');
    }

    public function data(): JsonResponse
    {
        $nodes = Node::all();
        $nodesData = [];
        $links = [];
        $wireguardEndpoints = [];
        $nodeInterfaces = [];

        $nodeHostMap = [];
        foreach ($nodes as $node) {
            $host = parse_url('https://' . $node->host, PHP_URL_HOST) ?? $node->host;
            $nodeHostMap[$host] = $node->id;
        }

        foreach ($nodes as $node) {
            $status = 'offline';
            $cpu = null;
            $memory = null;
            $interfaces = [];

            try {
                $client = $node->makeClient(10);

                $status = 'online';

                // CPU
                try {
                    $result = $client->show(['system', 'uptime']);
                    $raw = $result['data'] ?? '';
                    if (preg_match('/1\s+minute:\s+([\d.]+)%/', $raw, $m)) {
                        $cpu = (float) $m[1];
                    }
                } catch (\Exception $e) {
                }

                // Memory
                try {
                    $result = $client->show(['system', 'memory']);
                    $raw = $result['data'] ?? '';
                    if (preg_match('/Total:\s+([\d.]+)\s*(GB|MB|KB)/i', $raw, $mt) &&
                        preg_match('/Used:\s+([\d.]+)\s*(GB|MB|KB)/i', $raw, $mu)) {
                        $total = $this->toMB((float) $mt[1], $mt[2]);
                        $used = $this->toMB((float) $mu[1], $mu[2]);
                        $memory = $total > 0 ? round(($used / $total) * 100, 1) : 0;
                    }
                } catch (\Exception $e) {
                }

                // Interfaces for link data
                try {
                    $result = $client->show(['interfaces']);
                    $raw = $result['data'] ?? '';
                    $interfaces = $this->parseInterfacesForWeathermap($raw);
                    $nodeInterfaces[$node->id] = $interfaces;
                } catch (\Exception $e) {
                }

                // WireGuard peers for link detection
                try {
                    $result = $client->show(['wireguard']);
                    $raw = $result['data'] ?? '';
                    $wireguardEndpoints[$node->id] = $this->extractEndpoints($raw);
                } catch (\Exception $e) {
                    $wireguardEndpoints[$node->id] = [];
                }
            } catch (\Exception $e) {
                $status = 'offline';
            }

            $nodesData[] = [
                'id' => $node->id,
                'name' => $node->name,
                'latitude' => $node->latitude ? (float) $node->latitude : null,
                'longitude' => $node->longitude ? (float) $node->longitude : null,
                'status' => $status,
                'cpu' => $cpu,
                'memory' => $memory,
                'interface_count' => count($interfaces),
            ];
        }

        // Build links from WireGuard endpoints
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

                        // Get interface rates from NodeMetric
                        $rxRate = $this->getLatestMetric($fromNodeId, 'interface_rx');
                        $txRate = $this->getLatestMetric($fromNodeId, 'interface_tx');

                        // Estimate capacity (default 1Gbps for WireGuard)
                        $capacity = 1000; // Mbps
                        $totalRate = $rxRate + $txRate;
                        $utilizationPct = $capacity > 0 ? round(($totalRate / $capacity) * 100, 1) : 0;

                        $links[] = [
                            'source_node_id' => $fromNodeId,
                            'target_node_id' => $toNodeId,
                            'interface' => $ep['interface'] ?? 'wg0',
                            'type' => 'wireguard',
                            'rx_rate' => round($rxRate, 2),
                            'tx_rate' => round($txRate, 2),
                            'capacity' => $capacity,
                            'utilization_pct' => min($utilizationPct, 100),
                        ];
                    }
                }
            }
        }

        // Also look for IPsec tunnel links
        foreach ($nodes as $node) {
            try {
                $client = $node->makeClient(8);

                $result = $client->show(['vpn', 'ipsec', 'sa']);
                $raw = $result['data'] ?? '';
                $ipsecPeers = $this->extractIpsecPeers($raw);

                foreach ($ipsecPeers as $peerIp) {
                    if (isset($nodeHostMap[$peerIp])) {
                        $toNodeId = $nodeHostMap[$peerIp];
                        if ($toNodeId === $node->id) {
                            continue;
                        }
                        $linkKey = min($node->id, $toNodeId) . '-' . max($node->id, $toNodeId);
                        if (!isset($seenLinks[$linkKey])) {
                            $seenLinks[$linkKey] = true;
                            $links[] = [
                                'source_node_id' => $node->id,
                                'target_node_id' => $toNodeId,
                                'interface' => 'ipsec',
                                'type' => 'ipsec',
                                'rx_rate' => 0,
                                'tx_rate' => 0,
                                'capacity' => 1000,
                                'utilization_pct' => 0,
                            ];
                        }
                    }
                }
            } catch (\Exception $e) {
                // non-critical
            }
        }

        return response()->json([
            'nodes' => $nodesData,
            'links' => $links,
        ]);
    }

    private function toMB(float $val, string $unit): float
    {
        return match (strtoupper($unit)) {
            'GB' => $val * 1024,
            'MB' => $val,
            'KB' => $val / 1024,
            default => $val,
        };
    }

    private function parseInterfacesForWeathermap(string $output): array
    {
        if (empty($output)) {
            return [];
        }

        $interfaces = [];
        $lines = explode("\n", trim($output));

        foreach ($lines as $line) {
            if (preg_match('/^(\S+)\s+/', $line, $m)) {
                $name = $m[1];
                if (!in_array($name, ['Interface', '---']) && !str_starts_with($name, 'Codes:')) {
                    $interfaces[] = $name;
                }
            }
        }

        return $interfaces;
    }

    private function extractEndpoints(string $raw): array
    {
        $endpoints = [];
        if (empty($raw)) {
            return $endpoints;
        }

        $currentInterface = 'wg0';
        $blocks = preg_split('/peer:\s+\S+/', $raw);
        $ifMatches = [];
        preg_match_all('/interface:\s+(\S+)/', $raw, $ifMatches);

        foreach ($blocks as $i => $block) {
            if (preg_match('/endpoint:\s+(\S+):(\d+)/', $block, $m)) {
                $hasHandshake = preg_match('/latest handshake:\s+(?!None)/', $block);
                $endpoints[] = [
                    'host' => $m[1],
                    'port' => (int) $m[2],
                    'interface' => $ifMatches[1][$i - 1] ?? $currentInterface,
                    'latest_handshake' => (bool) $hasHandshake,
                ];
            }
        }

        return $endpoints;
    }

    private function extractIpsecPeers(string $raw): array
    {
        $peers = [];
        if (empty($raw)) {
            return $peers;
        }

        // Match peer IP addresses from IPsec SA output
        if (preg_match_all('/(\d+\.\d+\.\d+\.\d+)\s.*ESTABLISHED/', $raw, $matches)) {
            $peers = array_unique($matches[1]);
        }

        return $peers;
    }

    private function getLatestMetric(int $nodeId, string $metricType): float
    {
        $metric = NodeMetric::where('node_id', $nodeId)
            ->where('metric_type', $metricType)
            ->where('recorded_at', '>=', now()->subMinutes(5))
            ->orderByDesc('recorded_at')
            ->first();

        return $metric ? $metric->value : 0;
    }
}
