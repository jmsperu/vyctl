<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\InteractsWithVyos;
use App\Models\AlertHistory;
use App\Models\AuditLog;
use App\Models\Node;
use Illuminate\Http\Request;

class ExportController extends Controller
{
    use InteractsWithVyos;

    /**
     * Export audit log entries as CSV.
     */
    public function auditLog(Request $request)
    {
        $query = AuditLog::with(['user:id,name', 'node:id,name'])
            ->orderByDesc('created_at');

        if ($request->filled('from')) {
            $query->where('created_at', '>=', $request->input('from') . ' 00:00:00');
        }

        if ($request->filled('to')) {
            $query->where('created_at', '<=', $request->input('to') . ' 23:59:59');
        }

        $date = now()->format('Y-m-d');

        return response()->streamDownload(function () use ($query) {
            $handle = fopen('php://output', 'w');
            fputcsv($handle, ['timestamp', 'user', 'action', 'target', 'ip_address', 'details']);

            $query->chunk(500, function ($logs) use ($handle) {
                foreach ($logs as $log) {
                    fputcsv($handle, [
                        $log->created_at?->toIso8601String() ?? '',
                        $log->user?->name ?? 'System',
                        $log->action ?? '',
                        is_array($log->path) ? implode(' > ', $log->path) : ($log->path ?? ''),
                        $log->ip_address ?? '',
                        $log->value ?? '',
                    ]);
                }
            });

            fclose($handle);
        }, "audit-log-{$date}.csv", [
            'Content-Type' => 'text/csv',
        ]);
    }

    /**
     * Export alert history as CSV.
     */
    public function alertHistory(Request $request)
    {
        $query = AlertHistory::with(['node:id,name', 'acknowledgedByUser:id,name'])
            ->orderByDesc('created_at');

        if ($request->filled('from')) {
            $query->where('created_at', '>=', $request->input('from') . ' 00:00:00');
        }

        if ($request->filled('to')) {
            $query->where('created_at', '<=', $request->input('to') . ' 23:59:59');
        }

        if ($request->filled('severity')) {
            $query->where('severity', $request->input('severity'));
        }

        $date = now()->format('Y-m-d');

        return response()->streamDownload(function () use ($query) {
            $handle = fopen('php://output', 'w');
            fputcsv($handle, ['timestamp', 'node', 'severity', 'metric', 'value', 'message', 'status', 'acknowledged_by', 'resolved_at']);

            $query->chunk(500, function ($alerts) use ($handle) {
                foreach ($alerts as $alert) {
                    $status = $alert->resolved ? 'resolved' : ($alert->acknowledged ? 'acknowledged' : 'active');
                    fputcsv($handle, [
                        $alert->created_at?->toIso8601String() ?? '',
                        $alert->node?->name ?? '',
                        $alert->severity ?? '',
                        $alert->metric ?? '',
                        $alert->value ?? '',
                        $alert->message ?? '',
                        $status,
                        $alert->acknowledgedByUser?->name ?? '',
                        $alert->resolved_at?->toIso8601String() ?? '',
                    ]);
                }
            });

            fclose($handle);
        }, "alert-history-{$date}.csv", [
            'Content-Type' => 'text/csv',
        ]);
    }

    /**
     * Export DHCP leases as CSV.
     */
    public function dhcpLeases(Request $request)
    {
        $node = $this->getActiveNode();

        if (!$node) {
            abort(404, 'No active node selected.');
        }

        $client = $this->makeClient($node);
        $result = $client->show(['dhcp', 'server', 'leases']);
        $leases = $this->parseDhcpLeases($result['data'] ?? '');

        $date = now()->format('Y-m-d');
        $nodeName = preg_replace('/[^a-zA-Z0-9_-]/', '_', $node->name);

        return response()->streamDownload(function () use ($leases) {
            $handle = fopen('php://output', 'w');
            fputcsv($handle, ['ip', 'mac', 'hostname', 'pool', 'start', 'end', 'remaining']);

            foreach ($leases as $lease) {
                fputcsv($handle, [
                    $lease['ip'] ?? '',
                    $lease['mac'] ?? '',
                    $lease['hostname'] ?? '',
                    $lease['pool'] ?? '',
                    $lease['start'] ?? '',
                    $lease['end'] ?? '',
                    $lease['remaining'] ?? '',
                ]);
            }

            fclose($handle);
        }, "dhcp-leases-{$nodeName}-{$date}.csv", [
            'Content-Type' => 'text/csv',
        ]);
    }

    /**
     * Export route table as CSV.
     */
    public function routeTable(Request $request)
    {
        $node = $this->getActiveNode();

        if (!$node) {
            abort(404, 'No active node selected.');
        }

        $client = $this->makeClient($node);
        $routes = [];

        try {
            $result4 = $client->show(['ip', 'route']);
            $routes = array_merge($routes, $this->parseRoutes($result4['data'] ?? ''));
        } catch (\Exception $e) {
            // skip
        }

        try {
            $result6 = $client->show(['ipv6', 'route']);
            $routes = array_merge($routes, $this->parseRoutes($result6['data'] ?? ''));
        } catch (\Exception $e) {
            // skip
        }

        $date = now()->format('Y-m-d');
        $nodeName = preg_replace('/[^a-zA-Z0-9_-]/', '_', $node->name);

        return response()->streamDownload(function () use ($routes) {
            $handle = fopen('php://output', 'w');
            fputcsv($handle, ['prefix', 'next_hop', 'interface', 'protocol', 'metric', 'uptime']);

            foreach ($routes as $route) {
                fputcsv($handle, [
                    $route['prefix'] ?? '',
                    $route['next_hop'] ?? '',
                    $route['interface'] ?? '',
                    $route['protocol'] ?? '',
                    $route['metric'] ?? '',
                    $route['uptime'] ?? '',
                ]);
            }

            fclose($handle);
        }, "routes-{$nodeName}-{$date}.csv", [
            'Content-Type' => 'text/csv',
        ]);
    }

    /**
     * Export interface stats as CSV.
     */
    public function interfaces(Request $request)
    {
        $node = $this->getActiveNode();

        if (!$node) {
            abort(404, 'No active node selected.');
        }

        $client = $this->makeClient($node);
        $interfaces = [];
        $counters = [];

        try {
            $showResult = $client->show(['interfaces']);
            $interfaces = $this->parseInterfaceList($showResult['data'] ?? '');
        } catch (\Exception $e) {
            // skip
        }

        try {
            $counterResult = $client->show(['interfaces', 'counters']);
            $counterData = $this->parseCounters($counterResult['data'] ?? '');
            foreach ($counterData as $c) {
                $counters[$c['name']] = $c;
            }
        } catch (\Exception $e) {
            // skip
        }

        $date = now()->format('Y-m-d');
        $nodeName = preg_replace('/[^a-zA-Z0-9_-]/', '_', $node->name);

        return response()->streamDownload(function () use ($interfaces, $counters) {
            $handle = fopen('php://output', 'w');
            fputcsv($handle, ['name', 'type', 'status', 'ip_address', 'rx_bytes', 'tx_bytes', 'rx_packets', 'tx_packets', 'speed', 'mtu']);

            foreach ($interfaces as $iface) {
                $c = $counters[$iface['name']] ?? [];
                fputcsv($handle, [
                    $iface['name'] ?? '',
                    $iface['type'] ?? '',
                    $iface['state'] ?? '',
                    $iface['ip'] ?? '',
                    $c['rx_bytes'] ?? '',
                    $c['tx_bytes'] ?? '',
                    $c['rx_packets'] ?? '',
                    $c['tx_packets'] ?? '',
                    '', // speed not available from show interfaces
                    $iface['mtu'] ?? '',
                ]);
            }

            fclose($handle);
        }, "interfaces-{$nodeName}-{$date}.csv", [
            'Content-Type' => 'text/csv',
        ]);
    }

    /**
     * Export all nodes as CSV.
     */
    public function nodeInventory()
    {
        $nodes = Node::orderBy('name')->get();
        $date = now()->format('Y-m-d');

        return response()->streamDownload(function () use ($nodes) {
            $handle = fopen('php://output', 'w');
            fputcsv($handle, ['name', 'host', 'port', 'location', 'latitude', 'longitude', 'contact_name', 'contact_email', 'contact_phone', 'notes', 'status']);

            foreach ($nodes as $node) {
                $status = $node->last_seen_at && $node->last_seen_at->gt(now()->subMinutes(5)) ? 'online' : 'unknown';
                fputcsv($handle, [
                    $node->name ?? '',
                    $node->host ?? '',
                    $node->port ?? '',
                    $node->location ?? '',
                    $node->latitude ?? '',
                    $node->longitude ?? '',
                    $node->contact_name ?? '',
                    $node->contact_email ?? '',
                    $node->contact_phone ?? '',
                    $node->notes ?? '',
                    $status,
                ]);
            }

            fclose($handle);
        }, "node-inventory-{$date}.csv", [
            'Content-Type' => 'text/csv',
        ]);
    }

    // ── Helper parsers (reused from other controllers) ──

    protected function parseDhcpLeases(string $output): array
    {
        if (empty($output)) {
            return [];
        }

        $lines = explode("\n", trim($output));
        $leases = [];

        $headerIndex = null;
        foreach ($lines as $idx => $line) {
            if (preg_match('/^\s*IP\s+address/i', $line) || preg_match('/^\s*IP Address/i', $line)) {
                $headerIndex = $idx;
                break;
            }
        }

        $startIndex = $headerIndex !== null ? $headerIndex + 1 : 0;

        for ($i = $startIndex; $i < count($lines); $i++) {
            $trimmed = trim($lines[$i]);
            if (empty($trimmed) || preg_match('/^-{3,}/', $trimmed) || preg_match('/^IP\s/i', $trimmed)) {
                continue;
            }

            $parts = preg_split('/\s{2,}/', $trimmed);
            if (count($parts) >= 4) {
                $leases[] = [
                    'ip' => $parts[0] ?? '',
                    'mac' => $parts[1] ?? '',
                    'hostname' => $parts[2] ?? '',
                    'pool' => $parts[3] ?? '',
                    'start' => $parts[4] ?? '',
                    'end' => $parts[5] ?? '',
                    'remaining' => $parts[6] ?? '',
                ];
            }
        }

        return $leases;
    }

    protected function parseRoutes(string $text): array
    {
        if (empty($text)) {
            return [];
        }

        $routes = [];
        $lines = explode("\n", trim($text));

        $typeMap = [
            'K' => 'Kernel', 'C' => 'Connected', 'L' => 'Local', 'S' => 'Static',
            'R' => 'RIP', 'O' => 'OSPF', 'I' => 'IS-IS', 'B' => 'BGP',
            'E' => 'EIGRP', 'N' => 'NHRP', 'T' => 'Table', 'A' => 'Babel', 'F' => 'PBR',
        ];

        foreach ($lines as $line) {
            $trimmed = trim($line);
            if (empty($trimmed)) {
                continue;
            }

            if (preg_match('/^(Codes:|[>*]|\s|IPv[46])/', $trimmed)) {
                continue;
            }

            $routeMatch = preg_match('/^([A-Z])\s*([>*\s]*)\s+(\S+)\s+(.*)/', $trimmed, $m);
            if (!$routeMatch) {
                continue;
            }

            $typeCode = $m[1];
            $prefix = $m[3];
            $rest = $m[4];

            $nextHop = '';
            $iface = '';
            $metric = '';
            $uptime = '';

            if (preg_match('/(?:\[\d+\/(\d+)\]\s+)?via\s+(\S+),\s*(\S+)/', $rest, $vm)) {
                $metric = $vm[1] ?: '';
                $nextHop = $vm[2];
                $iface = rtrim($vm[3], ',');
            } elseif (preg_match('/(?:\[\d+\/(\d+)\]\s+)?is directly connected,\s*(\S+)/', $rest, $cm)) {
                $metric = $cm[1] ?: '';
                $nextHop = 'directly connected';
                $iface = rtrim($cm[2], ',');
            }

            if (!$metric && preg_match('/\[(\d+)\/(\d+)\]/', $rest, $mm)) {
                $metric = $mm[2];
            }

            if (preg_match('/(\d+:\d+:\d+|\d+d\d+h\d+m)\s*$/', $rest, $um)) {
                $uptime = $um[1];
            }

            $routes[] = [
                'prefix' => $prefix,
                'next_hop' => $nextHop,
                'interface' => $iface,
                'protocol' => $typeMap[$typeCode] ?? $typeCode,
                'metric' => $metric,
                'uptime' => $uptime,
            ];
        }

        return $routes;
    }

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
                    'type' => $this->detectInterfaceType($m[1]),
                    'ip' => $m[2] === '-' ? '' : $m[2],
                    'mac' => $m[3] === 'n/a' ? '' : $m[3],
                    'mtu' => (int) $m[5],
                    'state' => $m[6],
                    'description' => trim($m[7] ?? ''),
                ];
            } elseif (preg_match('/^\s+(\S+\/\d+)/', $line, $m) && !empty($interfaces)) {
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

    protected function parseCounters(string $output): array
    {
        if (empty($output)) {
            return [];
        }

        $lines = explode("\n", trim($output));
        $counters = [];

        foreach ($lines as $line) {
            $trimmed = trim($line);
            if (empty($trimmed) || str_starts_with($trimmed, '---') || str_starts_with($trimmed, '===')) {
                continue;
            }
            if (preg_match('/^Interface\s+/i', $trimmed)) {
                continue;
            }

            if (preg_match('/^(\S+)\s+(\d+)\s+(\d+)\s+(\d+)\s+(\d+)/', $trimmed, $m)) {
                $counters[] = [
                    'name' => $m[1],
                    'rx_packets' => (int) $m[2],
                    'rx_bytes' => (int) $m[3],
                    'tx_packets' => (int) $m[4],
                    'tx_bytes' => (int) $m[5],
                ];
            }
        }

        return $counters;
    }

    protected function detectInterfaceType(string $name): string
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
        return 'ethernet';
    }
}
