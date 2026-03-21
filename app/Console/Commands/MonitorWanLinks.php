<?php

namespace App\Console\Commands;

use App\Models\Node;
use App\Models\WanEvent;
use App\Services\Vyos\VyosClient;
use Illuminate\Console\Command;

class MonitorWanLinks extends Command
{
    protected $signature = 'wan:monitor';

    protected $description = 'Monitor WAN link states and record failover events';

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

                $this->checkInterfaces($client, $node, $now);
                $this->info("Checked WAN links for {$node->name}");
            } catch (\Exception $e) {
                $this->warn("Failed to check WAN links for {$node->name}: {$e->getMessage()}");
            }
        }

        return self::SUCCESS;
    }

    private function checkInterfaces(VyosClient $client, Node $node, $now): void
    {
        try {
            $result = $client->show(['interfaces']);
            $raw = $result['data'] ?? '';

            if (empty($raw)) {
                return;
            }

            $states = $this->parseInterfaceStates($raw);

            foreach ($states as $ifName => $currentState) {
                // Get last known event for this interface on this node
                $lastEvent = WanEvent::where('node_id', $node->id)
                    ->where('interface', $ifName)
                    ->orderBy('recorded_at', 'desc')
                    ->first();

                $lastState = $lastEvent?->event_type ?? 'unknown';

                // Map interface state to event type
                $eventType = $this->mapState($currentState);

                // If state changed, record a new event
                if ($eventType !== $lastState) {
                    WanEvent::create([
                        'node_id' => $node->id,
                        'interface' => $ifName,
                        'event_type' => $eventType,
                        'details' => "State changed from {$lastState} to {$eventType} (raw: {$currentState})",
                        'recorded_at' => $now,
                    ]);

                    $this->info("  {$ifName}: {$lastState} -> {$eventType}");
                }
            }
        } catch (\Exception $e) {
            $this->warn("  Interface check failed for {$node->name}: {$e->getMessage()}");
        }
    }

    private function parseInterfaceStates(string $raw): array
    {
        $states = [];
        $lines = explode("\n", trim($raw));

        foreach ($lines as $line) {
            // Match lines like: "eth0    u/u   198.51.100.225/28  1500  ..."
            // Or: "Interface  State  Address  ..."
            if (preg_match('/^(\S+)\s+(u\/u|u\/D|A\/D|u\/l)\s/', trim($line), $m)) {
                $ifName = $m[1];
                $state = $m[2];

                // Skip header-like lines
                if (in_array(strtolower($ifName), ['interface', 'name', '---'])) {
                    continue;
                }

                $states[$ifName] = $state;
            }
        }

        return $states;
    }

    private function mapState(string $rawState): string
    {
        return match ($rawState) {
            'u/u' => 'up',
            'u/D', 'A/D' => 'down',
            'u/l' => 'up', // loopback
            default => 'degraded',
        };
    }
}
