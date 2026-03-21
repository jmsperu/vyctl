<?php

namespace App\Console\Commands;

use App\Models\BackupSchedule;
use App\Services\BackupService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;

class RunBackupSchedules extends Command
{
    protected $signature = 'backup:run';

    protected $description = 'Run all due backup schedules';

    public function handle(BackupService $backupService): int
    {
        $schedules = BackupSchedule::active()
            ->due()
            ->with(['node', 'destination'])
            ->get();

        if ($schedules->isEmpty()) {
            $this->info('No backup schedules are due.');
            return self::SUCCESS;
        }

        $this->info("Found {$schedules->count()} due schedule(s).");

        foreach ($schedules as $schedule) {
            if (!$schedule->node || !$schedule->destination) {
                Log::warning("Skipping schedule #{$schedule->id}: missing node or destination.");
                continue;
            }

            if (!$schedule->destination->is_active) {
                Log::info("Skipping schedule #{$schedule->id}: destination '{$schedule->destination->name}' is inactive.");
                continue;
            }

            $this->info("Running backup: {$schedule->node->name} -> {$schedule->destination->name}");

            try {
                $log = $backupService->executeBackup(
                    $schedule->node,
                    $schedule->destination,
                    $schedule,
                    false
                );

                if ($log->status === 'success') {
                    $this->info("  Success: {$log->filename} ({$log->size_bytes} bytes, {$log->duration_seconds}s)");

                    // Clean up old backups
                    $backupService->cleanupOldBackups($schedule);
                } else {
                    $this->error("  Failed: {$log->error_message}");
                }
            } catch (\Exception $e) {
                $this->error("  Exception: {$e->getMessage()}");
                Log::error("Backup schedule #{$schedule->id} failed with exception: {$e->getMessage()}");
            }

            // Update schedule timing
            $schedule->update([
                'last_run_at' => now(),
                'next_run_at' => $schedule->calculateNextRunAt(),
            ]);
        }

        $this->info('Backup run complete.');

        return self::SUCCESS;
    }
}
