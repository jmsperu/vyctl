<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\InteractsWithVyos;
use Illuminate\Http\JsonResponse;
use Inertia\Inertia;

class OverviewDashboardController extends Controller
{
    use InteractsWithVyos;

    /**
     * Render the Overview Dashboard page.
     */
    public function index()
    {
        $node = $this->getActiveNode();

        if (!$node) {
            return redirect()->route('nodes.create')
                ->with('success', 'Welcome! Add your first VyOS router to get started.');
        }

        return Inertia::render('OverviewDashboard', [
            'node' => $node->only('id', 'name', 'host'),
        ]);
    }

    /**
     * System Health: CPU, RAM, disk usage.
     * Uses: show system uptime, show system memory, show system storage
     */
    public function systemHealth(): JsonResponse
    {
        $node = $this->getActiveNode();

        if (!$node) {
            return response()->json(['error' => 'No active node'], 404);
        }

        $client = $this->makeClient($node);
        $data = [];

        // CPU (from uptime output)
        try {
            $result = $client->show(['system', 'uptime']);
            $raw = $result['data'] ?? '';
            $data['cpu'] = $this->parseCpuFromUptime($raw);
            $data['uptime_raw'] = $raw;
        } catch (\Exception $e) {
            $data['cpu'] = ['error' => $e->getMessage()];
        }

        // Memory
        try {
            $result = $client->show(['system', 'memory']);
            $data['memory'] = $this->parseMemory($result['data'] ?? '');
        } catch (\Exception $e) {
            $data['memory'] = ['error' => $e->getMessage()];
        }

        // Storage
        try {
            $result = $client->show(['system', 'storage']);
            $data['storage'] = $this->parseStorage($result['data'] ?? '');
        } catch (\Exception $e) {
            $data['storage'] = ['error' => $e->getMessage()];
        }

        return response()->json($data);
    }

    /**
     * Interface Status: all interfaces with link state, IP, throughput.
     * Uses: show interfaces
     */
    public function interfaceStatus(): JsonResponse
    {
        $node = $this->getActiveNode();

        if (!$node) {
            return response()->json(['error' => 'No active node'], 404);
        }

        $client = $this->makeClient($node);

        try {
            $result = $client->show(['interfaces']);
            $interfaces = $this->parseDetailedInterfaceList($result['data'] ?? '');

            return response()->json(['interfaces' => $interfaces]);
        } catch (\Exception $e) {
            return response()->json(['error' => $e->getMessage(), 'interfaces' => []], 500);
        }
    }

    /**
     * BGP Status: peer table with neighbor, ASN, state, prefixes, uptime.
     * Uses: show ip bgp summary
     */
    public function bgpStatus(): JsonResponse
    {
        $node = $this->getActiveNode();

        if (!$node) {
            return response()->json(['error' => 'No active node'], 404);
        }

        $client = $this->makeClient($node);

        try {
            $result = $client->show(['ip', 'bgp', 'summary']);
            $raw = $result['data'] ?? '';
            $bgp = $this->parseBgpPeerTable($raw);

            return response()->json($bgp);
        } catch (\Exception $e) {
            // BGP may not be configured — return empty
            return response()->json([
                'configured' => false,
                'localAs' => '',
                'routerId' => '',
                'peers' => [],
                'totalPeers' => 0,
                'establishedPeers' => 0,
                'totalPrefixes' => 0,
            ]);
        }
    }

    /**
     * Active Connections: conntrack count and top talkers.
     * Uses: show conntrack table, show conntrack statistics
     */
    public function activeConnections(): JsonResponse
    {
        $node = $this->getActiveNode();

        if (!$node) {
            return response()->json(['error' => 'No active node'], 404);
        }

        $client = $this->makeClient($node);
        $data = [
            'totalConnections' => 0,
            'topSources' => [],
            'topDestinations' => [],
            'protocolBreakdown' => [],
            'statistics' => null,
        ];

        // Conntrack table entries
        try {
            $result = $client->show(['conntrack', 'table']);
            $raw = $result['data'] ?? '';
            $parsed = $this->parseConntrackTable($raw);
            $data['totalConnections'] = $parsed['total'];
            $data['topSources'] = $parsed['topSources'];
            $data['topDestinations'] = $parsed['topDestinations'];
            $data['protocolBreakdown'] = $parsed['protocolBreakdown'];
        } catch (\Exception $e) {
            // Conntrack table may fail — try statistics
        }

        // Conntrack statistics
        try {
            $statsResult = $client->show(['conntrack', 'statistics']);
            $data['statistics'] = $statsResult['data'] ?? null;
        } catch (\Exception $e) {
            // Non-critical
        }

        return response()->json($data);
    }

    /**
     * Uptime & Version: VyOS version and uptime.
     * Uses: show version, show system uptime
     */
    public function uptimeVersion(): JsonResponse
    {
        $node = $this->getActiveNode();

        if (!$node) {
            return response()->json(['error' => 'No active node'], 404);
        }

        $client = $this->makeClient($node);
        $data = [];

        // Version
        try {
            $result = $client->show(['version']);
            $data['version'] = $this->parseVersionInfo($result['data'] ?? '');
        } catch (\Exception $e) {
            $data['version'] = ['error' => $e->getMessage()];
        }

        // Uptime
        try {
            $result = $client->show(['system', 'uptime']);
            $data['uptime'] = $this->parseUptimeInfo($result['data'] ?? '');
        } catch (\Exception $e) {
            $data['uptime'] = ['error' => $e->getMessage()];
        }

        return response()->json($data);
    }

    // ────────────────────────────────────────────────────────────────
    // Parser methods
    // ────────────────────────────────────────────────────────────────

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
            return ['error' => 'Could not parse memory output', 'raw' => trim($output)];
        }

        $total = $values['total'];
        $used = $values['used'] ?? 0;
        $percent = $total > 0 ? round(($used / $total) * 100, 1) : 0;

        return [
            'total' => round($total),
            'used' => round($used),
            'free' => round($values['free'] ?? 0),
            'buffers' => round($values['buffers'] ?? 0),
            'cached' => round($values['cached'] ?? 0),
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
     * Parse "show system storage" output (df-like).
     */
    private function parseStorage(string $output): array
    {
        $lines = explode("\n", trim($output));
        $disks = [];

        foreach ($lines as $line) {
            if (preg_match('/^(\S+)\s+(\S+)\s+(\S+)\s+(\S+)\s+(\d+)%\s+(.+)$/', trim($line), $m)) {
                $disks[] = [
                    'filesystem' => $m[1],
                    'size' => $m[2],
                    'used' => $m[3],
                    'available' => $m[4],
                    'percent' => (int) $m[5],
                    'mounted' => trim($m[6]),
                ];
            }
        }

        $root = collect($disks)->firstWhere('mounted', '/');
        if ($root) {
            return $root;
        }

        return $disks[0] ?? ['error' => 'Could not parse storage output', 'raw' => trim($output)];
    }

    /**
     * Parse interface list with full detail (IP, MAC, MTU, state, description).
     * Handles both full 7-column VyOS output and simplified 4-column demo output.
     */
    private function parseDetailedInterfaceList(string $output): array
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

            // Full 7-column format: Interface  IP  MAC  VRF  MTU  State  Description
            if (preg_match('/^(\S+)\s+(\S+)\s+(\S+)\s+(\S+)\s+(\d+)\s+(\S+)\s*(.*)?$/', $line, $m)) {
                $interfaces[] = [
                    'name' => $m[1],
                    'type' => $this->detectInterfaceType($m[1]),
                    'ip' => $m[2] === '-' ? '' : $m[2],
                    'mac' => $m[3] === 'n/a' ? '' : $m[3],
                    'vrf' => $m[4],
                    'mtu' => (int) $m[5],
                    'state' => $m[6],
                    'description' => trim($m[7] ?? ''),
                ];
            }
            // Simplified 4-column format: Interface  IP  S/L  Description
            elseif (preg_match('/^(\S+)\s+(\S+)\s+(u\/u|u\/D|A\/D|D\/D)\s*(.*)?$/', $line, $m)) {
                $interfaces[] = [
                    'name' => $m[1],
                    'type' => $this->detectInterfaceType($m[1]),
                    'ip' => $m[2] === '-' ? '' : $m[2],
                    'mac' => '',
                    'vrf' => '',
                    'mtu' => 1500,
                    'state' => $m[3],
                    'description' => trim($m[4] ?? ''),
                ];
            }
            // Additional IP line (indented)
            elseif (preg_match('/^\s+(\S+\/\d+)/', $line, $m) && !empty($interfaces)) {
                $lastIdx = count($interfaces) - 1;
                if ($interfaces[$lastIdx]['ip']) {
                    $interfaces[$lastIdx]['ip'] .= ', ' . $m[1];
                } else {
                    $interfaces[$lastIdx]['ip'] = $m[1];
                }
            }
        }

        return $interfaces;
    }

    private function detectInterfaceType(string $name): string
    {
        if (preg_match('/^eth\d/', $name)) return 'ethernet';
        if (preg_match('/^bond\d/', $name)) return 'bonding';
        if (preg_match('/^br\d/', $name)) return 'bridge';
        if (preg_match('/^dum\d/', $name)) return 'dummy';
        if (str_starts_with($name, 'lo')) return 'loopback';
        if (preg_match('/^tun\d/', $name)) return 'tunnel';
        if (preg_match('/^vti\d/', $name)) return 'vti';
        if (preg_match('/^wg\d/', $name)) return 'wireguard';
        if (str_contains($name, '.')) return 'vlan';
        if (preg_match('/^vtun\d/', $name)) return 'openvpn';
        if (preg_match('/^wlan\d/', $name)) return 'wireless';
        if (preg_match('/^peth\d/', $name)) return 'pseudo-ethernet';
        return 'ethernet';
    }

    /**
     * Parse BGP summary into structured peer table.
     */
    private function parseBgpPeerTable(string $raw): array
    {
        if (empty(trim($raw))) {
            return [
                'configured' => false,
                'localAs' => '',
                'routerId' => '',
                'peers' => [],
                'totalPeers' => 0,
                'establishedPeers' => 0,
                'totalPrefixes' => 0,
            ];
        }

        $lines = explode("\n", trim($raw));
        $peers = [];
        $localAs = '';
        $routerId = '';
        $totalPrefixes = 0;

        foreach ($lines as $line) {
            // "BGP router identifier 203.0.113.1, local AS number 65001 ..."
            if (preg_match('/router identifier\s+([\d.]+).*local AS number\s+(\d+)/i', $line, $m)) {
                $routerId = $m[1];
                $localAs = $m[2];
            }

            // Neighbor lines: IP  V  AS  MsgRcvd  MsgSent  TblVer  InQ  OutQ  Up/Down  State/PfxRcd
            if (preg_match('/^(\d+\.\d+\.\d+\.\d+)\s+(\d+)\s+(\d+)\s+(\d+)\s+(\d+)\s+\S+\s+(\S+)\s+(\S+)\s+(\S+)\s+(\S+)/', $line, $m)) {
                $stateOrPfx = trim($m[9]);
                $isEstablished = preg_match('/^\d+$/', $stateOrPfx);
                $prefixCount = $isEstablished ? (int) $stateOrPfx : 0;
                $totalPrefixes += $prefixCount;

                $peers[] = [
                    'neighbor' => $m[1],
                    'version' => (int) $m[2],
                    'asn' => $m[3],
                    'msgRcvd' => (int) $m[4],
                    'msgSent' => (int) $m[5],
                    'inQ' => (int) $m[6],
                    'outQ' => (int) $m[7],
                    'upDown' => $m[8],
                    'state' => $isEstablished ? 'Established' : $stateOrPfx,
                    'prefixesReceived' => $prefixCount,
                    'established' => (bool) $isEstablished,
                ];
            }
        }

        $established = collect($peers)->where('established', true)->count();

        return [
            'configured' => true,
            'localAs' => $localAs,
            'routerId' => $routerId,
            'peers' => $peers,
            'totalPeers' => count($peers),
            'establishedPeers' => $established,
            'totalPrefixes' => $totalPrefixes,
        ];
    }

    /**
     * Parse conntrack table output into top talkers and protocol breakdown.
     */
    private function parseConntrackTable(string $raw): array
    {
        if (empty(trim($raw))) {
            return [
                'total' => 0,
                'topSources' => [],
                'topDestinations' => [],
                'protocolBreakdown' => [],
            ];
        }

        $lines = explode("\n", trim($raw));
        $sources = [];
        $destinations = [];
        $protocols = [];
        $total = 0;

        foreach ($lines as $line) {
            $line = trim($line);
            if (empty($line)) {
                continue;
            }
            $total++;

            // Protocol (first field)
            if (preg_match('/^(\w+)\s/', $line, $m)) {
                $proto = $m[1];
                $protocols[$proto] = ($protocols[$proto] ?? 0) + 1;
            }

            // Source IP
            if (preg_match('/src=([\d.]+)/', $line, $m)) {
                $src = $m[1];
                $sources[$src] = ($sources[$src] ?? 0) + 1;
            }

            // Destination IP
            if (preg_match('/dst=([\d.]+)/', $line, $m)) {
                $dst = $m[1];
                $destinations[$dst] = ($destinations[$dst] ?? 0) + 1;
            }
        }

        // Sort and take top 10
        arsort($sources);
        arsort($destinations);
        arsort($protocols);

        $topSources = [];
        foreach (array_slice($sources, 0, 10, true) as $ip => $count) {
            $topSources[] = ['ip' => $ip, 'connections' => $count];
        }

        $topDestinations = [];
        foreach (array_slice($destinations, 0, 10, true) as $ip => $count) {
            $topDestinations[] = ['ip' => $ip, 'connections' => $count];
        }

        $protocolBreakdown = [];
        foreach ($protocols as $proto => $count) {
            $protocolBreakdown[] = ['protocol' => $proto, 'count' => $count];
        }

        return [
            'total' => $total,
            'topSources' => $topSources,
            'topDestinations' => $topDestinations,
            'protocolBreakdown' => $protocolBreakdown,
        ];
    }

    /**
     * Parse version info into structured data.
     */
    private function parseVersionInfo(string $raw): array
    {
        $data = [
            'version' => 'N/A',
            'releaseTrain' => '',
            'architecture' => '',
            'systemType' => '',
            'hardwareVendor' => '',
            'hardwareModel' => '',
            'buildDate' => '',
            'raw' => trim($raw),
        ];

        if (preg_match('/Version:\s+(.+)/i', $raw, $m)) {
            $data['version'] = trim($m[1]);
        }
        if (preg_match('/Release train:\s+(.+)/i', $raw, $m)) {
            $data['releaseTrain'] = trim($m[1]);
        }
        if (preg_match('/Architecture:\s+(.+)/i', $raw, $m)) {
            $data['architecture'] = trim($m[1]);
        }
        if (preg_match('/System type:\s+(.+)/i', $raw, $m)) {
            $data['systemType'] = trim($m[1]);
        }
        if (preg_match('/Hardware vendor:\s+(.+)/i', $raw, $m)) {
            $data['hardwareVendor'] = trim($m[1]);
        }
        if (preg_match('/Hardware model:\s+(.+)/i', $raw, $m)) {
            $data['hardwareModel'] = trim($m[1]);
        }
        if (preg_match('/Built on:\s+(.+)/i', $raw, $m)) {
            $data['buildDate'] = trim($m[1]);
        }

        return $data;
    }

    /**
     * Parse uptime info into structured data.
     */
    private function parseUptimeInfo(string $raw): array
    {
        $data = [
            'display' => 'N/A',
            'raw' => trim($raw),
        ];

        // VyOS format: "Up 17 days, 3 hours, 22 minutes" or "Uptime: 17h 19m 47s"
        if (preg_match('/Uptime:\s+(.+?)(?:\n|$)/i', $raw, $m)) {
            $data['display'] = trim($m[1]);
        } elseif (preg_match('/Up\s+(.+?)(?:\n|$)/i', $raw, $m)) {
            $data['display'] = trim($m[1]);
        }

        // Load averages
        $data['load1'] = 0;
        $data['load5'] = 0;
        $data['load15'] = 0;

        if (preg_match('/1\s+minute:\s+([\d.]+)%/', $raw, $m)) {
            $data['load1'] = (float) $m[1];
        }
        if (preg_match('/5\s+minutes?:\s+([\d.]+)%/', $raw, $m)) {
            $data['load5'] = (float) $m[1];
        }
        if (preg_match('/15\s+minutes?:\s+([\d.]+)%/', $raw, $m)) {
            $data['load15'] = (float) $m[1];
        }

        return $data;
    }
}
