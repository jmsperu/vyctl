<?php

namespace App\Console\Commands;

use App\Models\AggregatedLog;
use App\Models\SystemSetting;
use Illuminate\Console\Command;

class PruneAggregatedLogs extends Command
{
    protected $signature = 'logs:prune-aggregated {--days=7 : Number of days to retain}';
    protected $description = 'Delete aggregated log entries older than the specified retention period';

    public function handle(): int
    {
        // Check SystemSetting for configurable retention, fallback to option
        $days = (int) SystemSetting::get('aggregated_log_retention_days', $this->option('days'));

        $cutoff = now()->subDays($days);

        $deleted = AggregatedLog::where('logged_at', '<', $cutoff)->delete();

        $this->info("Pruned {$deleted} aggregated log entries older than {$days} days.");

        return self::SUCCESS;
    }
}
