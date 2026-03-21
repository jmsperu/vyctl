<?php

namespace App\Console\Commands;

use App\Models\IpAllocation;
use App\Models\Node;
use App\Services\Vyos\VyosClient;
use Illuminate\Console\Command;

class SyncIpAllocations extends Command
{
    protected $signature = 'ipam:sync';

    protected $description = 'Sync IP allocations from all VyOS nodes';

    public function handle(): int
    {
        $nodes = Node::all();
        $synced = 0;

        foreach ($nodes as $node) {
            $this->info("Syncing node: {$node->name} ({$node->host})");

            try {
                $client = new VyosClient(
                    $node->host,
                    (int) $node->port,
                    $node->api_key,
                    $node->verify_ssl,
                    15
                );

                // Fetch interface IPs
                $synced += $this->syncInterfaces($client, $node);

                // Fetch DHCP static mappings
                $synced += $this->syncDhcpStaticMappings($client, $node);

                // Fetch VRRP VIPs
                $synced += $this->syncVrrpAddresses($client, $node);

            } catch (\Exception $e) {
                $this->error("  Failed: {$e->getMessage()}");
            }
        }

        $this->info("Synced {$synced} IP allocations.");

        return self::SUCCESS;
    }

    private function syncInterfaces(VyosClient $client, Node $node): int
    {
        $count = 0;

        try {
            $result = $client->show(['interfaces']);
            $raw = $result['data'] ?? '';
            if (empty($raw)) {
                return 0;
            }

            $lines = explode("\n", trim($raw));
            foreach ($lines as $line) {
                // Parse: interface  IP  S/L  ...  state  desc
                if (preg_match('/^(\S+)\s+(\d+\.\d+\.\d+\.\d+\/\d+)\s+/', $line, $m)) {
                    $ifName = $m[1];
                    $ipCidr = $m[2];
                    [$ip, $prefix] = explode('/', $ipCidr);
                    $subnet = $this->calculateSubnet($ip, (int) $prefix);
                    $type = $this->detectType($ifName);

                    IpAllocation::updateOrCreate(
                        ['ip_address' => $ip, 'subnet' => $subnet],
                        [
                            'node_id' => $node->id,
                            'hostname' => $node->hostname_cache ?? $node->name,
                            'interface' => $ifName,
                            'type' => $type,
                            'last_seen_at' => now(),
                        ]
                    );
                    $count++;
                }
            }
        } catch (\Exception $e) {
            // non-critical
        }

        return $count;
    }

    private function syncDhcpStaticMappings(VyosClient $client, Node $node): int
    {
        $count = 0;

        try {
            $result = $client->showConfigSafe(['service', 'dhcp-server']);
            $data = $result['data'] ?? null;
            if (!is_array($data)) {
                return 0;
            }

            $sharedNetworks = $data['shared-network-name'] ?? [];
            foreach ($sharedNetworks as $netName => $netConfig) {
                $subnets = $netConfig['subnet'] ?? [];
                foreach ($subnets as $subnetCidr => $subnetConfig) {
                    $mappings = $subnetConfig['static-mapping'] ?? [];
                    foreach ($mappings as $mappingName => $mapping) {
                        $ip = $mapping['ip-address'] ?? null;
                        if (!$ip) {
                            continue;
                        }

                        IpAllocation::updateOrCreate(
                            ['ip_address' => $ip, 'subnet' => $subnetCidr],
                            [
                                'node_id' => $node->id,
                                'hostname' => $mappingName,
                                'interface' => null,
                                'type' => 'dhcp',
                                'last_seen_at' => now(),
                            ]
                        );
                        $count++;
                    }
                }
            }
        } catch (\Exception $e) {
            // non-critical
        }

        return $count;
    }

    private function syncVrrpAddresses(VyosClient $client, Node $node): int
    {
        $count = 0;

        try {
            $result = $client->showConfigSafe(['high-availability', 'vrrp']);
            $data = $result['data'] ?? null;
            if (!is_array($data)) {
                return 0;
            }

            $groups = $data['group'] ?? [];
            foreach ($groups as $groupName => $groupConfig) {
                $vips = $groupConfig['virtual-address'] ?? [];
                if (is_string($vips)) {
                    $vips = [$vips];
                }
                foreach ($vips as $vip) {
                    $vip = trim($vip);
                    if (str_contains($vip, '/')) {
                        [$ip, $prefix] = explode('/', $vip);
                        $subnet = $this->calculateSubnet($ip, (int) $prefix);
                    } else {
                        $ip = $vip;
                        $subnet = $vip . '/32';
                    }

                    $iface = $groupConfig['interface'] ?? null;

                    IpAllocation::updateOrCreate(
                        ['ip_address' => $ip, 'subnet' => $subnet],
                        [
                            'node_id' => $node->id,
                            'hostname' => "vrrp-{$groupName}",
                            'interface' => $iface,
                            'type' => 'vip',
                            'last_seen_at' => now(),
                        ]
                    );
                    $count++;
                }
            }
        } catch (\Exception $e) {
            // non-critical
        }

        return $count;
    }

    private function detectType(string $ifName): string
    {
        if (str_starts_with($ifName, 'lo')) {
            return 'loopback';
        }
        if (str_starts_with($ifName, 'wg') || str_starts_with($ifName, 'vti') || str_starts_with($ifName, 'tun')) {
            return 'static';
        }
        return 'static';
    }

    private function calculateSubnet(string $ip, int $prefix): string
    {
        $long = ip2long($ip);
        $mask = -1 << (32 - $prefix);
        $network = long2ip($long & $mask);
        return "{$network}/{$prefix}";
    }
}
