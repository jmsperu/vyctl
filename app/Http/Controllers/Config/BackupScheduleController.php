<?php

namespace App\Http\Controllers\Config;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Concerns\InteractsWithVyos;
use App\Models\BackupDestination;
use App\Models\BackupLog;
use App\Models\BackupSchedule;
use App\Models\Node;
use App\Services\BackupService;
use Illuminate\Http\Request;
use Inertia\Inertia;

class BackupScheduleController extends Controller
{
    use InteractsWithVyos;

    public function index()
    {
        $node = $this->getActiveNode();

        $destinations = BackupDestination::orderBy('name')
            ->get()
            ->map(fn ($d) => [
                'id' => $d->id,
                'name' => $d->name,
                'type' => $d->type,
                'config' => $this->sanitizeConfig($d->config, $d->type),
                'is_active' => $d->is_active,
                'last_tested_at' => $d->last_tested_at?->format('Y-m-d H:i:s'),
                'created_at' => $d->created_at->format('Y-m-d H:i:s'),
            ]);

        $schedules = BackupSchedule::with(['node:id,name', 'destination:id,name,type'])
            ->orderByDesc('created_at')
            ->get()
            ->map(fn ($s) => [
                'id' => $s->id,
                'node_id' => $s->node_id,
                'node_name' => $s->node->name ?? 'Unknown',
                'backup_destination_id' => $s->backup_destination_id,
                'destination_name' => $s->destination->name ?? 'Unknown',
                'destination_type' => $s->destination->type ?? 'unknown',
                'frequency' => $s->frequency,
                'cron_expression' => $s->cron_expression,
                'time' => $s->time,
                'day_of_week' => $s->day_of_week,
                'day_of_month' => $s->day_of_month,
                'retention_count' => $s->retention_count,
                'is_active' => $s->is_active,
                'last_run_at' => $s->last_run_at?->format('Y-m-d H:i:s'),
                'next_run_at' => $s->next_run_at?->format('Y-m-d H:i:s'),
            ]);

        $logs = BackupLog::with([
                'node:id,name',
                'destination:id,name,type',
                'schedule:id,frequency',
            ])
            ->orderByDesc('created_at')
            ->limit(100)
            ->get()
            ->map(fn ($l) => [
                'id' => $l->id,
                'node_name' => $l->node->name ?? 'Unknown',
                'destination_name' => $l->destination->name ?? 'Unknown',
                'destination_type' => $l->destination->type ?? 'unknown',
                'status' => $l->status,
                'filename' => $l->filename,
                'size_bytes' => $l->size_bytes,
                'error_message' => $l->error_message,
                'duration_seconds' => $l->duration_seconds,
                'is_manual' => $l->is_manual,
                'created_at' => $l->created_at->format('Y-m-d H:i:s'),
            ]);

        $nodes = Node::orderBy('name')->get(['id', 'name']);

        return Inertia::render('Config/BackupSchedules', [
            'node' => $node ? $node->only('id', 'name', 'host') : null,
            'destinations' => $destinations,
            'schedules' => $schedules,
            'logs' => $logs,
            'nodes' => $nodes,
        ]);
    }

    public function storeDestination(Request $request)
    {
        $request->validate([
            'name' => 'required|string|max:255',
            'type' => 'required|string|in:s3,gcs,dropbox,nfs,smb,local',
            'config' => 'required|array',
        ]);

        BackupDestination::create([
            'name' => $request->input('name'),
            'type' => $request->input('type'),
            'config' => $request->input('config'),
            'is_active' => true,
        ]);

        return back()->with('success', 'Backup destination created.');
    }

    public function testDestination(int $id, BackupService $backupService)
    {
        $destination = BackupDestination::findOrFail($id);

        try {
            $backupService->testDestination($destination);
            return back()->with('success', "Connection to '{$destination->name}' successful.");
        } catch (\Exception $e) {
            return back()->with('error', "Connection test failed: {$e->getMessage()}");
        }
    }

    public function destroyDestination(int $id)
    {
        $destination = BackupDestination::findOrFail($id);
        $destination->delete();

        return back()->with('success', 'Backup destination deleted.');
    }

    public function storeSchedule(Request $request)
    {
        $request->validate([
            'node_id' => 'required|exists:nodes,id',
            'backup_destination_id' => 'required|exists:backup_destinations,id',
            'frequency' => 'required|string|in:hourly,daily,weekly,monthly,custom',
            'cron_expression' => 'nullable|string|max:255',
            'time' => 'nullable|string|max:5',
            'day_of_week' => 'nullable|string|max:1',
            'day_of_month' => 'nullable|string|max:2',
            'retention_count' => 'nullable|integer|min:1|max:9999',
        ]);

        $schedule = BackupSchedule::create([
            'node_id' => $request->input('node_id'),
            'backup_destination_id' => $request->input('backup_destination_id'),
            'frequency' => $request->input('frequency'),
            'cron_expression' => $request->input('cron_expression'),
            'time' => $request->input('time', '02:00'),
            'day_of_week' => $request->input('day_of_week'),
            'day_of_month' => $request->input('day_of_month'),
            'retention_count' => $request->input('retention_count', 30),
            'is_active' => true,
        ]);

        $schedule->update(['next_run_at' => $schedule->calculateNextRunAt()]);

        return back()->with('success', 'Backup schedule created.');
    }

    public function updateSchedule(Request $request, int $id)
    {
        $schedule = BackupSchedule::findOrFail($id);

        $request->validate([
            'frequency' => 'sometimes|string|in:hourly,daily,weekly,monthly,custom',
            'cron_expression' => 'nullable|string|max:255',
            'time' => 'nullable|string|max:5',
            'day_of_week' => 'nullable|string|max:1',
            'day_of_month' => 'nullable|string|max:2',
            'retention_count' => 'nullable|integer|min:1|max:9999',
            'is_active' => 'sometimes|boolean',
        ]);

        $schedule->update($request->only([
            'frequency',
            'cron_expression',
            'time',
            'day_of_week',
            'day_of_month',
            'retention_count',
            'is_active',
        ]));

        // Recalculate next run if frequency/time settings changed
        if ($request->hasAny(['frequency', 'time', 'day_of_week', 'day_of_month', 'cron_expression'])) {
            $schedule->update(['next_run_at' => $schedule->calculateNextRunAt()]);
        }

        return back()->with('success', 'Backup schedule updated.');
    }

    public function destroySchedule(int $id)
    {
        $schedule = BackupSchedule::findOrFail($id);
        $schedule->delete();

        return back()->with('success', 'Backup schedule deleted.');
    }

    public function runNow(Request $request, BackupService $backupService)
    {
        $request->validate([
            'node_id' => 'required|exists:nodes,id',
            'backup_destination_id' => 'required|exists:backup_destinations,id',
        ]);

        $node = Node::findOrFail($request->input('node_id'));
        $destination = BackupDestination::findOrFail($request->input('backup_destination_id'));

        $log = $backupService->executeBackup($node, $destination, null, true);

        if ($log->status === 'success') {
            return back()->with('success', "Backup completed: {$log->filename} ({$this->formatBytes($log->size_bytes)})");
        }

        return back()->with('error', "Backup failed: {$log->error_message}");
    }

    public function logs(Request $request)
    {
        $query = BackupLog::with([
            'node:id,name',
            'destination:id,name,type',
        ])->orderByDesc('created_at');

        if ($request->filled('node_id')) {
            $query->where('node_id', $request->input('node_id'));
        }
        if ($request->filled('destination_id')) {
            $query->where('backup_destination_id', $request->input('destination_id'));
        }
        if ($request->filled('status')) {
            $query->where('status', $request->input('status'));
        }

        $logs = $query->paginate(50);

        return response()->json($logs);
    }

    /**
     * Sanitize config for frontend display (hide sensitive fields).
     */
    private function sanitizeConfig(array $config, string $type): array
    {
        $safe = $config;

        // Mask sensitive fields
        $sensitiveKeys = ['secret_access_key', 'access_token', 'password'];
        foreach ($sensitiveKeys as $key) {
            if (isset($safe[$key]) && strlen($safe[$key]) > 0) {
                $safe[$key] = str_repeat('*', 8);
            }
        }

        return $safe;
    }

    private function formatBytes(?int $bytes): string
    {
        if ($bytes === null) return '0 B';
        if ($bytes < 1024) return $bytes . ' B';
        if ($bytes < 1024 * 1024) return round($bytes / 1024, 1) . ' KB';
        return round($bytes / (1024 * 1024), 1) . ' MB';
    }
}
