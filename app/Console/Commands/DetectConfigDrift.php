<?php

namespace App\Console\Commands;

use App\Models\ConfigBaseline;
use App\Models\ConfigDriftEvent;
use App\Models\InAppNotification;
use App\Models\Node;
use App\Models\User;
use App\Services\Vyos\VyosClient;
use Illuminate\Console\Command;

class DetectConfigDrift extends Command
{
    protected $signature = 'config:detect-drift';

    protected $description = 'Detect configuration drift from baselines on all nodes';

    public function handle(): int
    {
        $nodes = Node::whereHas('configBaselines')->with('configBaselines')->get();

        if ($nodes->isEmpty()) {
            $this->info('No nodes with baselines found.');
            return self::SUCCESS;
        }

        foreach ($nodes as $node) {
            try {
                $client = new VyosClient(
                    $node->host,
                    $node->port,
                    $node->api_key,
                    $node->verify_ssl,
                    30
                );

                $result = $client->show(['configuration', 'commands']);
                $currentConfig = $result['data'] ?? '';

                if (empty($currentConfig)) {
                    $this->warn("Empty config returned for {$node->name}, skipping.");
                    continue;
                }

                $currentLines = array_filter(array_map('trim', explode("\n", $currentConfig)));

                // Compare against the latest baseline for this node
                $baseline = $node->configBaselines()->latest()->first();
                if (!$baseline) {
                    continue;
                }

                $baselineLines = array_filter(array_map('trim', explode("\n", $baseline->config_commands)));

                $added = array_values(array_diff($currentLines, $baselineLines));
                $removed = array_values(array_diff($baselineLines, $currentLines));

                if (empty($added) && empty($removed)) {
                    $this->info("No drift detected for {$node->name}.");
                    continue;
                }

                $addedCount = count($added);
                $removedCount = count($removed);

                $event = ConfigDriftEvent::create([
                    'node_id' => $node->id,
                    'baseline_id' => $baseline->id,
                    'added_lines' => $added,
                    'removed_lines' => $removed,
                    'detected_at' => now(),
                ]);

                $this->warn("Drift detected on {$node->name}: +{$addedCount} / -{$removedCount} lines.");

                // Create in-app notification for all admin users

                $adminUsers = User::where('role', 'admin')->get();
                foreach ($adminUsers as $user) {
                    InAppNotification::create([
                        'user_id' => $user->id,
                        'type' => 'drift',
                        'title' => "Config drift on {$node->name}",
                        'body' => "+{$addedCount} added, -{$removedCount} removed lines vs baseline \"{$baseline->name}\"",
                        'link' => '/config/drift',
                        'created_at' => now(),
                    ]);
                }
            } catch (\Exception $e) {
                $this->error("Failed to check drift for {$node->name}: {$e->getMessage()}");
            }
        }

        return self::SUCCESS;
    }
}
