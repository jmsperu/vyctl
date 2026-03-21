<?php

namespace App\Console\Commands;

use App\Models\InAppNotification;
use App\Models\ScheduledReboot;
use App\Services\Vyos\VyosClient;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;

class ExecuteScheduledReboots extends Command
{
    protected $signature = 'reboots:execute';
    protected $description = 'Execute pending scheduled reboots that are due';

    public function handle(): int
    {
        $reboots = ScheduledReboot::pending()
            ->where('scheduled_at', '<=', now())
            ->with('node')
            ->get();

        foreach ($reboots as $reboot) {
            $this->executeReboot($reboot);
        }

        if ($reboots->count()) {
            $this->info("Processed {$reboots->count()} scheduled reboot(s).");
        }

        return self::SUCCESS;
    }

    private function executeReboot(ScheduledReboot $reboot): void
    {
        $node = $reboot->node;
        if (!$node) {
            $reboot->update(['status' => 'failed', 'executed_at' => now()]);
            return;
        }

        $reboot->update(['status' => 'executing']);

        try {
            $client = new VyosClient(
                $node->host,
                (int) $node->port,
                $node->api_key,
                $node->verify_ssl,
                30
            );

            $client->reboot();

            $reboot->update([
                'status' => 'completed',
                'executed_at' => now(),
            ]);

            InAppNotification::create([
                'user_id' => null,
                'type' => 'reboot',
                'title' => "Scheduled reboot executed: {$node->name}",
                'body' => "Scheduled reboot for {$node->name} has been executed." . ($reboot->reason ? " Reason: {$reboot->reason}" : ''),
                'link' => '/alerting',
                'created_at' => now(),
            ]);

            Log::info('Scheduled reboot executed', ['node' => $node->name, 'reboot_id' => $reboot->id]);
        } catch (\Exception $e) {
            $reboot->update([
                'status' => 'failed',
                'executed_at' => now(),
            ]);

            InAppNotification::create([
                'user_id' => null,
                'type' => 'reboot',
                'title' => "Scheduled reboot failed: {$node->name}",
                'body' => "Scheduled reboot for {$node->name} failed: {$e->getMessage()}",
                'link' => '/alerting',
                'created_at' => now(),
            ]);

            Log::error('Scheduled reboot failed', [
                'node' => $node->name,
                'reboot_id' => $reboot->id,
                'error' => $e->getMessage(),
            ]);
        }
    }
}
