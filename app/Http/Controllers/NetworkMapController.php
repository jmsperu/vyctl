<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\InteractsWithVyos;
use Illuminate\Http\JsonResponse;
use Inertia\Inertia;

class NetworkMapController extends Controller
{
    use InteractsWithVyos;

    public function index()
    {
        $node = $this->getActiveNode();

        if (!$node) {
            return redirect()->route('nodes.create')
                ->with('error', 'Please add a VyOS node first.');
        }

        return Inertia::render('NetworkMap', [
            'node' => $node->only('id', 'name', 'host'),
        ]);
    }

    public function data(): JsonResponse
    {
        $node = $this->getActiveNode();

        if (!$node) {
            return response()->json(['error' => 'No active node'], 400);
        }

        $client = $this->makeClient($node);
        $nodes = [];
        $edges = [];
        $errors = [];

        // Center node: this VyOS router
        $hostname = $node->name;
        $routerId = 'router';
        $nodes[] = [
            'id' => $routerId,
            'label' => $hostname,
            'group' => 'router',
            'title' => "VyOS Router: {$hostname}\nHost: {$node->host}",
        ];

        // Track interface IPs for ARP/network matching
        $interfaceIps = [];
        $interfaceSubnets = [];

        // 1. Interfaces
        try {
            $result = $client->show(['interfaces']);
            $raw = $result['data'] ?? '';
            if (is_string($raw)) {
                $interfaces = $this->parseInterfaces($raw);
                foreach ($interfaces as $iface) {
                    $ifaceId = 'iface_' . $iface['name'];
                    $label = $iface['name'];
                    if ($iface['ip']) {
                        $label .= "\n" . $iface['ip'];
                    }

                    $tooltip = "Interface: {$iface['name']}";
                    if ($iface['ip']) $tooltip .= "\nIP: {$iface['ip']}";
                    if ($iface['mac']) $tooltip .= "\nMAC: {$iface['mac']}";
                    if ($iface['state']) $tooltip .= "\nState: {$iface['state']}";
                    if ($iface['description']) $tooltip .= "\nDescription: {$iface['description']}";

                    $nodes[] = [
                        'id' => $ifaceId,
                        'label' => $label,
                        'group' => 'interface',
                        'title' => $tooltip,
                        'state' => $iface['state'],
                        'mac' => $iface['mac'],
                        'ip' => $iface['ip'],
                    ];

                    $edges[] = [
                        'from' => $routerId,
                        'to' => $ifaceId,
                        'label' => $iface['name'],
                        'color' => $iface['state'] === 'u/u' ? '#22c55e' : '#ef4444',
                        'width' => 2,
                    ];

                    // Track IP addresses and derive subnets for network nodes
                    if ($iface['ip']) {
                        foreach (explode(', ', $iface['ip']) as $cidr) {
                            $cidr = trim($cidr);
                            if (preg_match('/^(\d+\.\d+\.\d+\.\d+)\/(\d+)$/', $cidr, $cm)) {
                                $interfaceIps[$iface['name']] = $cm[1];
                                $subnet = $this->networkAddress($cm[1], (int)$cm[2]) . '/' . $cm[2];
                                $interfaceSubnets[$iface['name']] = $subnet;

                                // Create network/subnet node
                                $netId = 'net_' . str_replace(['.', '/'], '_', $subnet);
                                if (!$this->nodeExists($nodes, $netId)) {
                                    $nodes[] = [
                                        'id' => $netId,
                                        'label' => $subnet,
                                        'group' => 'network',
                                        'title' => "Network: {$subnet}\nConnected via: {$iface['name']}",
                                    ];
                                }

                                $edges[] = [
                                    'from' => $ifaceId,
                                    'to' => $netId,
                                    'color' => '#9ca3af',
                                    'width' => 1,
                                    'dashes' => [4, 4],
                                ];
                            }
                        }
                    }
                }
            }
        } catch (\Exception $e) {
            $errors[] = 'Interfaces: ' . $e->getMessage();
        }

        // 2. LLDP neighbors
        try {
            $result = $client->show(['lldp', 'neighbors']);
            $raw = $result['data'] ?? '';
            if (is_string($raw)) {
                $neighbors = $this->parseLldpNeighbors($raw);
                foreach ($neighbors as $neighbor) {
                    $neighborId = 'lldp_' . md5($neighbor['chassis_id'] . $neighbor['local_port']);
                    $label = $neighbor['system_name'] ?: $neighbor['chassis_id'];
                    if ($neighbor['platform']) {
                        $label .= "\n" . $neighbor['platform'];
                    }

                    $tooltip = "LLDP Neighbor";
                    if ($neighbor['system_name']) $tooltip .= "\nName: {$neighbor['system_name']}";
                    if ($neighbor['chassis_id']) $tooltip .= "\nChassis: {$neighbor['chassis_id']}";
                    if ($neighbor['platform']) $tooltip .= "\nPlatform: {$neighbor['platform']}";
                    if ($neighbor['capability']) $tooltip .= "\nCapability: {$neighbor['capability']}";
                    if ($neighbor['remote_port']) $tooltip .= "\nRemote Port: {$neighbor['remote_port']}";
                    $tooltip .= "\nLocal Port: {$neighbor['local_port']}";

                    // Determine group based on LLDP capability
                    $group = 'neighbor';
                    $cap = strtolower($neighbor['capability'] ?? '');
                    if (str_contains($cap, 'router') || str_contains($cap, 'r')) {
                        $group = 'neighbor-router';
                    } elseif (str_contains($cap, 'bridge') || str_contains($cap, 'switch') || str_contains($cap, 'b')) {
                        $group = 'neighbor-switch';
                    }

                    $nodes[] = [
                        'id' => $neighborId,
                        'label' => $label,
                        'group' => $group,
                        'title' => $tooltip,
                    ];

                    // Connect to the local interface if it exists
                    $localIfaceId = 'iface_' . $neighbor['local_port'];
                    $edgeTarget = $this->nodeExists($nodes, $localIfaceId) ? $localIfaceId : $routerId;

                    $edges[] = [
                        'from' => $edgeTarget,
                        'to' => $neighborId,
                        'dashes' => true,
                        'color' => '#f97316',
                        'label' => $neighbor['local_port'] . ($neighbor['remote_port'] ? ' -> ' . $neighbor['remote_port'] : ''),
                    ];
                }
            }
        } catch (\Exception $e) {
            $errors[] = 'LLDP: ' . $e->getMessage();
        }

        // 3. ARP entries (hosts discovered on each interface)
        try {
            $result = $client->show(['arp']);
            $raw = $result['data'] ?? '';
            if (is_string($raw)) {
                $arpEntries = $this->parseArpTable($raw);
                // Group ARP entries by interface, limit to avoid clutter
                $arpByIface = [];
                foreach ($arpEntries as $entry) {
                    $iface = $entry['interface'];
                    if (!isset($arpByIface[$iface])) {
                        $arpByIface[$iface] = [];
                    }
                    // Skip entries that match the router's own IPs
                    if (isset($interfaceIps[$iface]) && $interfaceIps[$iface] === $entry['address']) {
                        continue;
                    }
                    $arpByIface[$iface][] = $entry;
                }

                foreach ($arpByIface as $iface => $entries) {
                    // If more than 10 hosts on an interface, show a summary node instead
                    if (count($entries) > 10) {
                        $arpGroupId = 'arp_group_' . $iface;
                        $hostList = array_map(fn($e) => "{$e['address']} ({$e['mac']})", array_slice($entries, 0, 20));
                        $nodes[] = [
                            'id' => $arpGroupId,
                            'label' => count($entries) . " hosts\n({$iface})",
                            'group' => 'arp-group',
                            'title' => "ARP Hosts on {$iface}: " . count($entries) . "\n" .
                                implode("\n", $hostList) .
                                (count($entries) > 20 ? "\n..." : ''),
                            'hosts' => array_map(fn($e) => ['ip' => $e['address'], 'mac' => $e['mac']], $entries),
                        ];

                        $localIfaceId = 'iface_' . $iface;
                        // Connect to subnet node if available, otherwise to interface
                        $netId = isset($interfaceSubnets[$iface])
                            ? 'net_' . str_replace(['.', '/'], '_', $interfaceSubnets[$iface])
                            : null;
                        $target = ($netId && $this->nodeExists($nodes, $netId)) ? $netId
                            : ($this->nodeExists($nodes, $localIfaceId) ? $localIfaceId : $routerId);

                        $edges[] = [
                            'from' => $target,
                            'to' => $arpGroupId,
                            'color' => '#6b7280',
                            'width' => 1,
                            'dashes' => [2, 3],
                        ];
                    } else {
                        foreach ($entries as $entry) {
                            $arpId = 'arp_' . str_replace('.', '_', $entry['address']);
                            if ($this->nodeExists($nodes, $arpId)) continue;

                            $nodes[] = [
                                'id' => $arpId,
                                'label' => $entry['address'],
                                'group' => 'arp-host',
                                'title' => "ARP Host\nIP: {$entry['address']}\nMAC: {$entry['mac']}\nInterface: {$entry['interface']}",
                                'ip' => $entry['address'],
                                'mac' => $entry['mac'],
                            ];

                            // Connect to subnet node if available, otherwise to interface
                            $localIfaceId = 'iface_' . $iface;
                            $netId = isset($interfaceSubnets[$iface])
                                ? 'net_' . str_replace(['.', '/'], '_', $interfaceSubnets[$iface])
                                : null;
                            $target = ($netId && $this->nodeExists($nodes, $netId)) ? $netId
                                : ($this->nodeExists($nodes, $localIfaceId) ? $localIfaceId : $routerId);

                            $edges[] = [
                                'from' => $target,
                                'to' => $arpId,
                                'color' => '#9ca3af',
                                'width' => 1,
                            ];
                        }
                    }
                }
            }
        } catch (\Exception $e) {
            $errors[] = 'ARP: ' . $e->getMessage();
        }

        // 4. BGP peers
        try {
            $result = $client->show(['ip', 'bgp', 'summary']);
            $raw = $result['data'] ?? '';
            if (is_string($raw)) {
                $bgpPeers = $this->parseBgpPeers($raw);
                foreach ($bgpPeers as $peer) {
                    $peerId = 'bgp_' . str_replace(['.', ':'], '_', $peer['neighbor']);
                    $label = $peer['neighbor'] . "\nAS " . $peer['as'];

                    $tooltip = "BGP Peer: {$peer['neighbor']}";
                    $tooltip .= "\nAS: {$peer['as']}";
                    $tooltip .= "\nState: {$peer['state']}";
                    if ($peer['pfx_rcvd'] !== null) {
                        $tooltip .= "\nPrefixes Received: {$peer['pfx_rcvd']}";
                    }
                    if ($peer['uptime']) {
                        $tooltip .= "\nUptime: {$peer['uptime']}";
                    }

                    $isEstablished = is_numeric($peer['state']) || strtolower($peer['state']) === 'established';

                    $nodes[] = [
                        'id' => $peerId,
                        'label' => $label,
                        'group' => 'bgp-peer',
                        'title' => $tooltip,
                        'established' => $isEstablished,
                        'ip' => $peer['neighbor'],
                    ];

                    $edges[] = [
                        'from' => $routerId,
                        'to' => $peerId,
                        'label' => 'eBGP',
                        'color' => $isEstablished ? '#a855f7' : '#ef4444',
                        'width' => $isEstablished ? 2 : 1,
                        'dashes' => !$isEstablished,
                    ];
                }
            }
        } catch (\Exception $e) {
            $errors[] = 'BGP: ' . $e->getMessage();
        }

        // 5. Static routes — next-hops as nodes
        try {
            $result = $client->show(['ip', 'route', 'static']);
            $raw = $result['data'] ?? '';
            if (is_string($raw)) {
                $nextHops = $this->parseStaticRouteNextHops($raw);
                foreach ($nextHops as $nh) {
                    $nhId = 'nexthop_' . str_replace(['.', ':', '/'], '_', $nh['gateway']);
                    if ($this->nodeExists($nodes, $nhId)) continue;

                    $nodes[] = [
                        'id' => $nhId,
                        'label' => $nh['gateway'] . "\n(next-hop)",
                        'group' => 'nexthop',
                        'title' => "Static Route Next-Hop\nGateway: {$nh['gateway']}\nRoutes: " . implode(', ', $nh['routes']),
                    ];

                    $edges[] = [
                        'from' => $routerId,
                        'to' => $nhId,
                        'color' => '#64748b',
                        'dashes' => [5, 5],
                        'label' => count($nh['routes']) . ' route(s)',
                    ];
                }
            }
        } catch (\Exception $e) {
            $errors[] = 'Static routes: ' . $e->getMessage();
        }

        return response()->json([
            'nodes' => $nodes,
            'edges' => $edges,
            'errors' => $errors,
        ]);
    }

    /**
     * Calculate network address from IP and prefix length.
     */
    private function networkAddress(string $ip, int $prefix): string
    {
        $ipLong = ip2long($ip);
        $mask = -1 << (32 - $prefix);
        $network = $ipLong & $mask;
        return long2ip($network);
    }

    private function nodeExists(array $nodes, string $id): bool
    {
        foreach ($nodes as $node) {
            if ($node['id'] === $id) return true;
        }
        return false;
    }

    private function parseInterfaces(string $output): array
    {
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
                    'ip' => $m[2] === '-' ? '' : $m[2],
                    'mac' => $m[3] === 'n/a' ? '' : $m[3],
                    'state' => $m[6],
                    'description' => trim($m[7] ?? ''),
                ];
            }
        }

        return $interfaces;
    }

    private function parseLldpNeighbors(string $output): array
    {
        $lines = explode("\n", trim($output));
        $neighbors = [];

        foreach ($lines as $line) {
            $line = trim($line);
            if (empty($line) || str_starts_with($line, '---') || str_starts_with($line, 'Capability') || str_starts_with($line, 'Interface')) {
                continue;
            }

            // VyOS LLDP output: Interface  Chassis ID  Port ID  System Name  Capability  Platform
            if (preg_match('/^(\S+)\s+(\S+)\s+(\S+)\s+(.*?)\s{2,}(\S+)\s+(.*)$/', $line, $m)) {
                $neighbors[] = [
                    'local_port' => $m[1],
                    'chassis_id' => $m[2],
                    'remote_port' => $m[3],
                    'system_name' => trim($m[4]),
                    'capability' => trim($m[5]),
                    'platform' => trim($m[6]),
                ];
            } elseif (preg_match('/^(\S+)\s+(\S+)\s+(\S+)\s+(\S*)/', $line, $m)) {
                $neighbors[] = [
                    'local_port' => $m[1],
                    'chassis_id' => $m[2],
                    'remote_port' => $m[3],
                    'system_name' => trim($m[4] ?? ''),
                    'capability' => '',
                    'platform' => '',
                ];
            }
        }

        return $neighbors;
    }

    private function parseBgpPeers(string $output): array
    {
        $lines = explode("\n", trim($output));
        $peers = [];

        foreach ($lines as $line) {
            $line = trim($line);
            if (empty($line)) continue;

            // BGP summary line: Neighbor  V  AS  MsgRcvd  MsgSent  TblVer  InQ  OutQ  Up/Down  State/PfxRcd
            if (preg_match('/^(\d+\.\d+\.\d+\.\d+)\s+\d+\s+(\d+)\s+\d+\s+\d+\s+\d+\s+\d+\s+\d+\s+(\S+)\s+(\S+)/', $line, $m)) {
                $state = $m[4];
                $pfxRcvd = is_numeric($state) ? (int) $state : null;

                $peers[] = [
                    'neighbor' => $m[1],
                    'as' => $m[2],
                    'uptime' => $m[3],
                    'state' => $state,
                    'pfx_rcvd' => $pfxRcvd,
                ];
            }
            // IPv6 peers
            elseif (preg_match('/^([0-9a-f:]+)\s+\d+\s+(\d+)\s+\d+\s+\d+\s+\d+\s+\d+\s+\d+\s+(\S+)\s+(\S+)/i', $line, $m)) {
                $state = $m[4];
                $pfxRcvd = is_numeric($state) ? (int) $state : null;

                $peers[] = [
                    'neighbor' => $m[1],
                    'as' => $m[2],
                    'uptime' => $m[3],
                    'state' => $state,
                    'pfx_rcvd' => $pfxRcvd,
                ];
            }
        }

        return $peers;
    }

    private function parseStaticRouteNextHops(string $output): array
    {
        $lines = explode("\n", trim($output));
        $gateways = [];

        foreach ($lines as $line) {
            if (preg_match('/via\s+(\d+\.\d+\.\d+\.\d+)/', $line, $m)) {
                $gw = $m[1];
                $route = '';
                if (preg_match('/\s+(\d+\.\d+\.\d+\.\d+\/\d+)/', $line, $rm)) {
                    $route = $rm[1];
                }

                if (!isset($gateways[$gw])) {
                    $gateways[$gw] = ['gateway' => $gw, 'routes' => []];
                }
                if ($route && !in_array($route, $gateways[$gw]['routes'])) {
                    $gateways[$gw]['routes'][] = $route;
                }
            }
        }

        return array_values($gateways);
    }

    /**
     * Parse ARP table output (VyOS format).
     */
    private function parseArpTable(string $output): array
    {
        if (empty($output)) {
            return [];
        }

        $lines = explode("\n", trim($output));
        $entries = [];

        foreach ($lines as $line) {
            $trimmed = trim($line);
            if (empty($trimmed) || preg_match('/^Address\s/i', $trimmed) || preg_match('/^-{3,}/', $trimmed)) {
                continue;
            }

            // VyOS format: Address  Interface  Link-layer-address  State
            if (preg_match('/^(\S+)\s+(\S+)\s+([0-9a-fA-F:]+)\s+(\S+)/', $trimmed, $m)) {
                $entries[] = [
                    'address' => $m[1],
                    'interface' => $m[2],
                    'mac' => $m[3],
                    'state' => $m[4],
                ];
            }
        }

        return $entries;
    }
}
