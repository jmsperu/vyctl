<?php

namespace App\Console\Commands;

use App\Models\Node;
use App\Services\SquidService;
use Illuminate\Console\Command;

class CollectWebProxyLogs extends Command
{
    protected $signature = 'webproxy:collect';
    protected $description = 'Collect Squid web proxy access logs from all managed VyOS nodes';

    public function handle(): int
    {
        $nodes = Node::where('is_demo', false)->get();
        $totalStored = 0;

        $squidService = new SquidService();

        foreach ($nodes as $node) {
            try {
                $entries = $squidService->fetchLogs($node);

                if (empty($entries)) {
                    $this->line("  {$node->name}: no proxy logs found.");
                    continue;
                }

                $stored = $squidService->storeLogs($node, $entries);
                $totalStored += $stored;

                $this->line("  {$node->name}: fetched " . count($entries) . " entries, stored {$stored} new.");
            } catch (\Exception $e) {
                $this->warn("  Failed to collect proxy logs from {$node->name}: {$e->getMessage()}");
            }
        }

        $this->info("Collected {$totalStored} new web proxy log entries.");

        return self::SUCCESS;
    }
}
