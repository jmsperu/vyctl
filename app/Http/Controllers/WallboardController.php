<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\InteractsWithVyos;
use App\Models\Node;
use App\Services\Vyos\VyosClient;
use Illuminate\Http\JsonResponse;
use Inertia\Inertia;

class WallboardController extends Controller
{
    use InteractsWithVyos;

    public function index()
    {
        $nodes = Node::all()->map(fn ($node) => $node->only('id', 'name', 'host', 'location'));

        return Inertia::render('Wallboard', [
            'nodes' => $nodes,
        ]);
    }

    public function data(): JsonResponse
    {
        $nodes = Node::all();
        $results = [];

        foreach ($nodes as $node) {
            $entry = [
                'id' => $node->id,
                'name' => $node->name,
                'host' => $node->host,
                'location' => $node->location,
                'online' => false,
                'cpu' => null,
                'memory' => null,
                'interfaces' => ['total' => 0, 'up' => 0],
                'alerts' => 0,
                'vpn_tunnels' => 0,
                'error' => null,
                'checked_at' => now()->toIso8601String(),
            ];

            try {
                $client = $node->makeClient(10);

                $entry['online'] = true;

                // CPU load
                try {
                    $result = $client->show(['system', 'uptime']);
                    $raw = $result['data'] ?? '';
                    $entry['cpu'] = $this->parseCpuFromUptime($raw);
                } catch (\Exception $e) {
                }

                // Memory
                try {
                    $result = $client->show(['system', 'memory']);
                    $entry['memory'] = $this->parseMemory($result['data'] ?? '');
                } catch (\Exception $e) {
                }

                // Interfaces
                try {
                    $result = $client->show(['interfaces']);
                    $interfaces = $this->parseInterfaceList($result['data'] ?? '');
                    $total = count($interfaces);
                    $up = count(array_filter($interfaces, fn ($i) => $i['state'] === 'u/u'));
                    $entry['interfaces'] = ['total' => $total, 'up' => $up];
                } catch (\Exception $e) {
                }

                // VPN tunnels
                try {
                    $result = $client->show(['vpn', 'ipsec', 'sa']);
                    $raw = $result['data'] ?? '';
                    $entry['vpn_tunnels'] = $this->countIpsecTunnels($raw);
                } catch (\Exception $e) {
                }

                // WireGuard peers
                try {
                    $result = $client->show(['wireguard']);
                    $raw = $result['data'] ?? '';
                    $entry['vpn_tunnels'] += $this->countWireguardPeers($raw);
                } catch (\Exception $e) {
                }

            } catch (\Exception $e) {
                $entry['online'] = false;
                $entry['error'] = $e->getMessage();
            }

            // Active alerts count
            try {
                $entry['alerts'] = \App\Models\AlertHistory::where('node_id', $node->id)
                    ->where('status', 'firing')
                    ->count();
            } catch (\Exception $e) {
                // alert tables may not exist
            }

            $results[] = $entry;
        }

        return response()->json($results);
    }

    private function parseCpuFromUptime(string $output): array
    {
        $load1 = 0;
        if (preg_match('/1\s+minute:\s+([\d.]+)%/', $output, $m)) {
            $load1 = (float) $m[1];
        }
        return ['percent' => $load1];
    }

    private function parseMemory(string $output): array
    {
        $values = [];
        foreach (['Total', 'Used'] as $key) {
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
            return ['percent' => 0, 'total' => 0, 'used' => 0];
        }
        $total = $values['total'];
        $used = $values['used'] ?? 0;
        $percent = $total > 0 ? round(($used / $total) * 100, 1) : 0;
        return ['percent' => $percent, 'total' => round($total), 'used' => round($used)];
    }

    private function countIpsecTunnels(string $raw): int
    {
        return empty($raw) ? 0 : preg_match_all('/ESTABLISHED|INSTALLED/i', $raw);
    }

    private function countWireguardPeers(string $raw): int
    {
        return empty($raw) ? 0 : preg_match_all('/peer:\s+/i', $raw);
    }
}
