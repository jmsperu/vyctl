<?php

namespace App\Console\Commands;

use App\Models\AlertHistory;
use App\Models\AuditLog;
use App\Models\InAppNotification;
use App\Models\NodeMetric;
use App\Models\SystemSetting;
use Illuminate\Console\Command;

class PruneNodeMetrics extends Command
{
    protected $signature = 'metrics:prune {--days= : Override metrics retention days}';

    protected $description = 'Prune old metrics, alert history, audit logs, and notifications based on retention settings';

    public function handle(): int
    {
        // ── Metrics ──
        $metricsDays = (int) ($this->option('days') ?? SystemSetting::get('metrics_retention_days', '30'));
        $cutoff = now()->subDays($metricsDays);
        $deleted = NodeMetric::where('recorded_at', '<', $cutoff)->delete();
        $this->info("Pruned {$deleted} metrics older than {$metricsDays} days.");

        // ── Alert History ──
        $alertDays = (int) SystemSetting::get('alert_history_retention_days', '90');
        $cutoff = now()->subDays($alertDays);
        $deleted = AlertHistory::where('created_at', '<', $cutoff)->delete();
        $this->info("Pruned {$deleted} alert history entries older than {$alertDays} days.");

        // ── Audit Logs ──
        $auditDays = (int) SystemSetting::get('audit_log_retention_days', '365');
        $cutoff = now()->subDays($auditDays);
        $deleted = AuditLog::where('created_at', '<', $cutoff)->delete();
        $this->info("Pruned {$deleted} audit log entries older than {$auditDays} days.");

        // ── In-App Notifications ──
        $notifDays = (int) SystemSetting::get('notification_retention_days', '30');
        $cutoff = now()->subDays($notifDays);
        $deleted = InAppNotification::where('created_at', '<', $cutoff)->delete();
        $this->info("Pruned {$deleted} notifications older than {$notifDays} days.");

        return self::SUCCESS;
    }
}
