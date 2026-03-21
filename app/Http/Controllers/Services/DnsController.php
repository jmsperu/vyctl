<?php

namespace App\Http\Controllers\Services;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Concerns\InteractsWithVyos;
use Illuminate\Http\Request;
use Inertia\Inertia;

class DnsController extends Controller
{
    use InteractsWithVyos;

    public function index()
    {
        $node = $this->getActiveNode();

        if (!$node) {
            return redirect()->route('nodes.create')
                ->with('error', 'Please add a VyOS node first.');
        }

        $client = $this->makeClient($node);
        $dnsConfig = [];
        $error = null;

        try {
            $result = $client->showConfigSafe(['service', 'dns', 'forwarding']);
            $dnsConfig = $this->unwrapConfig($result['data'] ?? [], ['service', 'dns', 'forwarding']);
        } catch (\Exception $e) {
            $error = $e->getMessage();
        }

        return Inertia::render('Services/Dns', [
            'node' => $node->only('id', 'name', 'host'),
            'dnsConfig' => $dnsConfig,
            'error' => $error,
        ]);
    }

    public function stats()
    {
        $node = $this->getActiveNode();

        if (!$node) {
            return response()->json(['error' => 'No active node'], 400);
        }

        $client = $this->makeClient($node);
        $parsed = [
            'total_queries' => null,
            'cache_hits' => null,
            'cache_misses' => null,
            'cache_hit_rate' => null,
            'upstreams' => [],
        ];
        $raw = '';
        $topDomains = [];

        try {
            $result = $client->show(['dns', 'forwarding', 'statistics']);
            $raw = $result['data'] ?? '';

            if (is_string($raw)) {
                $parsed = $this->parseDnsStats($raw);
            }
        } catch (\Exception $e) {
            // stats may not be available
        }

        try {
            $topResult = $client->show(['dns', 'forwarding', 'statistics', 'top', 'domains']);
            $topRaw = $topResult['data'] ?? '';
            if (is_string($topRaw)) {
                $topDomains = $this->parseTopDomains($topRaw);
            }
        } catch (\Exception $e) {
            // top domains may not be available
        }

        return response()->json([
            'stats' => $parsed,
            'raw' => is_string($raw) ? $raw : json_encode($raw, JSON_PRETTY_PRINT),
            'topDomains' => $topDomains,
        ]);
    }

    protected function parseDnsStats(string $output): array
    {
        $stats = [
            'total_queries' => null,
            'cache_hits' => null,
            'cache_misses' => null,
            'cache_hit_rate' => null,
            'upstreams' => [],
        ];

        foreach (explode("\n", $output) as $line) {
            $trimmed = trim($line);

            if (preg_match('/(?:total\s+)?quer(?:ies|y)[:\s]+(\d+)/i', $trimmed, $m)) {
                $stats['total_queries'] = (int) $m[1];
            }
            if (preg_match('/cache[\s-]*hits?[:\s]+(\d+)/i', $trimmed, $m)) {
                $stats['cache_hits'] = (int) $m[1];
            }
            if (preg_match('/cache[\s-]*miss(?:es)?[:\s]+(\d+)/i', $trimmed, $m)) {
                $stats['cache_misses'] = (int) $m[1];
            }
            if (preg_match('/cache[\s-]*hit[\s-]*rate[:\s]+([\d.]+)%?/i', $trimmed, $m)) {
                $stats['cache_hit_rate'] = (float) $m[1];
            }
            // Upstream server lines: "1.1.1.1 123 queries"
            if (preg_match('/^([\d.]+(?::\d+)?|[\w.:]+)\s+(\d+)\s+quer/i', $trimmed, $m)) {
                $stats['upstreams'][] = [
                    'server' => $m[1],
                    'queries' => (int) $m[2],
                ];
            }
        }

        // Calculate hit rate if we have hits and total but no explicit rate
        if ($stats['cache_hit_rate'] === null && $stats['total_queries'] && $stats['cache_hits'] !== null) {
            $stats['cache_hit_rate'] = round(($stats['cache_hits'] / max($stats['total_queries'], 1)) * 100, 1);
        }

        // Calculate misses if we have total and hits but no explicit misses
        if ($stats['cache_misses'] === null && $stats['total_queries'] !== null && $stats['cache_hits'] !== null) {
            $stats['cache_misses'] = $stats['total_queries'] - $stats['cache_hits'];
        }

        return $stats;
    }

    protected function parseTopDomains(string $output): array
    {
        $domains = [];
        foreach (explode("\n", $output) as $line) {
            $trimmed = trim($line);
            if (preg_match('/^(\d+)\s+(.+)$/', $trimmed, $m)) {
                $domains[] = [
                    'count' => (int) $m[1],
                    'domain' => trim($m[2]),
                ];
            } elseif (preg_match('/^(.+?)\s+(\d+)$/', $trimmed, $m)) {
                $domains[] = [
                    'domain' => trim($m[1]),
                    'count' => (int) $m[2],
                ];
            }
        }
        return $domains;
    }

    public function update(Request $request)
    {
        $request->validate([
            'listen_addresses' => 'nullable|array',
            'listen_addresses.*' => 'required|string',
            'allow_from' => 'nullable|array',
            'allow_from.*' => 'required|string',
            'name_servers' => 'nullable|array',
            'name_servers.*' => 'required|string',
            'cache_size' => 'nullable|integer|min:0',
            'domains' => 'nullable|array',
            'domains.*.name' => 'required|string',
            'domains.*.records' => 'nullable|array',
        ]);

        $operations = [];

        // Delete existing config
        $operations[] = ['action' => 'delete', 'path' => ['service', 'dns', 'forwarding']];

        $basePath = ['service', 'dns', 'forwarding'];

        foreach ($request->input('listen_addresses', []) as $addr) {
            $operations[] = [
                'action' => 'set',
                'path' => array_merge($basePath, ['listen-address', $addr]),
            ];
        }

        foreach ($request->input('allow_from', []) as $cidr) {
            $operations[] = [
                'action' => 'set',
                'path' => array_merge($basePath, ['allow-from', $cidr]),
            ];
        }

        foreach ($request->input('name_servers', []) as $ns) {
            $operations[] = [
                'action' => 'set',
                'path' => array_merge($basePath, ['name-server', $ns]),
            ];
        }

        if ($request->filled('cache_size')) {
            $operations[] = [
                'action' => 'set',
                'path' => array_merge($basePath, ['cache-size']),
                'value' => (string) $request->input('cache_size'),
            ];
        }

        foreach ($request->input('domains', []) as $domain) {
            $domainPath = array_merge($basePath, ['authoritative-domain', $domain['name']]);
            $operations[] = [
                'action' => 'set',
                'path' => $domainPath,
            ];
            foreach ($domain['records'] ?? [] as $record) {
                if (!empty($record['name']) && !empty($record['type']) && !empty($record['value'])) {
                    $recPath = array_merge($domainPath, ['records', $record['type'], $record['name']]);
                    $operations[] = [
                        'action' => 'set',
                        'path' => array_merge($recPath, ['value']),
                        'value' => $record['value'],
                    ];
                }
            }
        }

        try {
            $this->applyConfig($operations);
            return redirect()->route('services.dns')
                ->with('success', 'DNS forwarding configuration updated successfully.');
        } catch (\Exception $e) {
            return back()->with('error', "Failed to update DNS: {$e->getMessage()}");
        }
    }
}
