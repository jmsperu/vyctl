<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Api\V1\Concerns\ScopesToTokenOwner;
use App\Http\Controllers\Concerns\InteractsWithVyos;
use App\Http\Controllers\Controller;
use App\Models\Node;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Log;

class NodeApiController extends Controller
{
    use InteractsWithVyos, ScopesToTokenOwner;

    public function index(): JsonResponse
    {
        return response()->json([
            'data' => $this->accessibleNodes()->select('id', 'name', 'host', 'port', 'location', 'version', 'last_seen_at')->get(),
        ]);
    }

    public function show(Node $node): JsonResponse
    {
        $this->authorizeNode($node);

        return response()->json([
            'data' => $node->only('id', 'name', 'host', 'port', 'location', 'latitude', 'longitude', 'version', 'last_seen_at'),
        ]);
    }

    public function status(Node $node): JsonResponse
    {
        $this->authorizeNode($node);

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
                // BGP not configured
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
        } catch (\Exception $e) {
            $status['online'] = false;
            $status['error'] = 'Router did not respond';
            Log::warning('API: node status failed', ['node_id' => $node->getKey(), 'error' => $e->getMessage()]);
        }

        return response()->json(['data' => $status]);
    }

    private function parseCpuFromUptime(string $output): array
    {
        $load1 = $load5 = $load15 = 0;
        if (preg_match('/1\s+minute:\s+([\d.]+)%/', $output, $m)) {
            $load1 = (float) $m[1];
        }
        if (preg_match('/5\s+minutes?:\s+([\d.]+)%/', $output, $m)) {
            $load5 = (float) $m[1];
        }
        if (preg_match('/15\s+minutes?:\s+([\d.]+)%/', $output, $m)) {
            $load15 = (float) $m[1];
        }

        return ['percent' => $load1, 'load1' => $load1, 'load5' => $load5, 'load15' => $load15];
    }

    private function parseMemory(string $output): array
    {
        $values = [];
        foreach (['Total', 'Used', 'Free', 'Buffers', 'Cached'] as $key) {
            if (preg_match('/'.$key.':\s+([\d.]+)\s*(GB|MB|KB|B)?/i', $output, $m)) {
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
        if (empty($values) || ! isset($values['total'])) {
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
        ];
    }

    private function parseNtpStatus(string $raw): array
    {
        $synced = str_contains($raw, '*') || str_contains($raw, 'Leap status     : Normal');
        $server = '';
        if (preg_match('/^\*(\S+)/m', $raw, $m)) {
            $server = $m[1];
        }

        return ['synced' => $synced, 'server' => $server];
    }

    private function parseVersion(string $raw): string
    {
        if (preg_match('/Version:\s+VyOS\s+(\S+)/i', $raw, $m)) {
            return $m[1];
        }

        return '';
    }

    private function parseBgpSummary(string $raw): ?array
    {
        if (empty($raw)) {
            return null;
        }
        $lines = explode("\n", trim($raw));
        $neighbors = [];
        $localAs = '';
        foreach ($lines as $line) {
            if (preg_match('/local AS number (\d+)/i', $line, $asMatch)) {
                $localAs = $asMatch[1];
            }
            if (preg_match('/^(\d+\.\d+\.\d+\.\d+)\s+(\d+)\s+(\d+)\s+(\d+)\s+(\d+)\s+\S+\s+\S+\s+\S+\s+\S+\s+(.+)$/', $line, $nbMatch)) {
                $stateOrPfx = trim($nbMatch[6]);
                $neighbors[] = ['established' => (bool) preg_match('/^\d+$/', $stateOrPfx)];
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
