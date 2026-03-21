<?php

namespace App\Console\Commands;

use App\Models\Node;
use App\Models\NodeMetric;
use App\Services\Vyos\VyosClient;
use Illuminate\Console\Command;

class CollectNodeMetrics extends Command
{
    protected $signature = 'metrics:collect';

    protected $description = 'Collect CPU, memory, disk, and interface metrics from all enabled nodes';

    public function handle(): int
    {
        $nodes = Node::all();
        $now = now();

        foreach ($nodes as $node) {
            try {
                $client = new VyosClient(
                    $node->host,
                    $node->port,
                    $node->api_key,
                    $node->verify_ssl,
                    15
                );

                $this->collectCpu($client, $node, $now);
                $this->collectMemory($client, $node, $now);
                $this->collectDisk($client, $node, $now);
                $this->collectInterfaces($client, $node, $now);

                $this->info("Collected metrics for {$node->name}");
            } catch (\Exception $e) {
                $this->warn("Failed to collect metrics for {$node->name}: {$e->getMessage()}");
            }
        }

        return self::SUCCESS;
    }

    private function collectCpu(VyosClient $client, Node $node, $now): void
    {
        try {
            $result = $client->show(['system', 'uptime']);
            $raw = $result['data'] ?? '';

            $percent = 0;
            if (preg_match('/1\s+minute:\s+([\d.]+)%/', $raw, $m)) {
                $percent = (float) $m[1];
            }

            NodeMetric::create([
                'node_id' => $node->id,
                'metric_type' => 'cpu',
                'metric_key' => null,
                'value' => $percent,
                'recorded_at' => $now,
            ]);
        } catch (\Exception $e) {
            $this->warn("  CPU collection failed for {$node->name}: {$e->getMessage()}");
        }
    }

    private function collectMemory(VyosClient $client, Node $node, $now): void
    {
        try {
            $result = $client->show(['system', 'memory']);
            $raw = $result['data'] ?? '';

            $total = 0;
            $used = 0;

            foreach (['Total' => 'total', 'Used' => 'used'] as $label => $key) {
                if (preg_match('/' . $label . ':\s+([\d.]+)\s*(GB|MB|KB|B)?/i', $raw, $m)) {
                    $val = (float) $m[1];
                    $unit = strtoupper($m[2] ?? 'KB');
                    $$key = match ($unit) {
                        'GB' => $val * 1024,
                        'MB' => $val,
                        'KB' => $val / 1024,
                        default => $val / (1024 * 1024),
                    };
                }
            }

            $percent = $total > 0 ? round(($used / $total) * 100, 2) : 0;

            NodeMetric::create([
                'node_id' => $node->id,
                'metric_type' => 'memory',
                'metric_key' => null,
                'value' => $percent,
                'recorded_at' => $now,
            ]);
        } catch (\Exception $e) {
            $this->warn("  Memory collection failed for {$node->name}: {$e->getMessage()}");
        }
    }

    private function collectDisk(VyosClient $client, Node $node, $now): void
    {
        try {
            $result = $client->show(['system', 'storage']);
            $raw = $result['data'] ?? '';

            $percent = 0;
            $lines = explode("\n", trim($raw));
            foreach ($lines as $line) {
                if (preg_match('/^(\S+)\s+(\S+)\s+(\S+)\s+(\S+)\s+(\d+)%\s+(.+)$/', trim($line), $m)) {
                    if (trim($m[6]) === '/') {
                        $percent = (int) $m[5];
                        break;
                    }
                    // Take first match if no root found yet
                    if ($percent === 0) {
                        $percent = (int) $m[5];
                    }
                }
            }

            NodeMetric::create([
                'node_id' => $node->id,
                'metric_type' => 'disk',
                'metric_key' => null,
                'value' => $percent,
                'recorded_at' => $now,
            ]);
        } catch (\Exception $e) {
            $this->warn("  Disk collection failed for {$node->name}: {$e->getMessage()}");
        }
    }

    private function collectInterfaces(VyosClient $client, Node $node, $now): void
    {
        try {
            $result = $client->show(['interfaces', 'counters']);
            $raw = $result['data'] ?? '';

            if (empty($raw)) {
                return;
            }

            $lines = explode("\n", trim($raw));
            foreach ($lines as $line) {
                // VyOS "show interfaces counters" format:
                // Interface  RX Packets  RX Bytes  TX Packets  TX Bytes
                // eth0       123456      789012345 654321      123456789
                if (preg_match('/^(\S+)\s+(\d+)\s+(\d+)\s+(\d+)\s+(\d+)/', trim($line), $m)) {
                    $ifName = $m[1];

                    // Skip header-like lines
                    if (in_array(strtolower($ifName), ['interface', 'name', '---'])) {
                        continue;
                    }

                    $rxBytes = (float) $m[3];
                    $txBytes = (float) $m[5];
                    $rxPackets = (float) $m[2];
                    $txPackets = (float) $m[4];

                    NodeMetric::insert([
                        [
                            'node_id' => $node->id,
                            'metric_type' => 'interface_rx',
                            'metric_key' => $ifName,
                            'value' => $rxBytes,
                            'recorded_at' => $now,
                        ],
                        [
                            'node_id' => $node->id,
                            'metric_type' => 'interface_tx',
                            'metric_key' => $ifName,
                            'value' => $txBytes,
                            'recorded_at' => $now,
                        ],
                        [
                            'node_id' => $node->id,
                            'metric_type' => 'interface_rx_packets',
                            'metric_key' => $ifName,
                            'value' => $rxPackets,
                            'recorded_at' => $now,
                        ],
                        [
                            'node_id' => $node->id,
                            'metric_type' => 'interface_tx_packets',
                            'metric_key' => $ifName,
                            'value' => $txPackets,
                            'recorded_at' => $now,
                        ],
                    ]);
                }
            }
        } catch (\Exception $e) {
            $this->warn("  Interface collection failed for {$node->name}: {$e->getMessage()}");
        }
    }
}
