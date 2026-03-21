<?php

namespace App\Services;

use App\Models\BackupDestination;
use App\Models\BackupLog;
use App\Models\BackupSchedule;
use App\Models\Node;
use App\Services\Vyos\VyosClient;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;

class BackupService
{
    /**
     * Execute a backup for the given node to the given destination.
     */
    public function executeBackup(
        Node $node,
        BackupDestination $destination,
        ?BackupSchedule $schedule = null,
        bool $isManual = false
    ): BackupLog {
        $startTime = microtime(true);

        $log = BackupLog::create([
            'backup_schedule_id' => $schedule?->id,
            'node_id' => $node->id,
            'backup_destination_id' => $destination->id,
            'status' => 'running',
            'is_manual' => $isManual,
        ]);

        try {
            // Fetch config from VyOS
            $client = new VyosClient(
                $node->host,
                $node->port,
                $node->api_key,
                $node->verify_ssl
            );

            $result = $client->showConfigSafe();
            $data = $result['data'] ?? [];
            $content = json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);

            // Generate filename
            $nodeName = preg_replace('/[^a-zA-Z0-9_-]/', '_', $node->name);
            $filename = sprintf('%s-%s.json', $nodeName, now()->format('Y-m-d-His'));

            // Store to destination
            $config = $destination->config;
            match ($destination->type) {
                's3' => $this->storeToS3($content, $filename, $config),
                'gcs' => $this->storeToGcs($content, $filename, $config),
                'dropbox' => $this->storeToDropbox($content, $filename, $config),
                'nfs' => $this->storeToNfs($content, $filename, $config),
                'smb' => $this->storeToSmb($content, $filename, $config),
                'local' => $this->storeToLocal($content, $filename, $config),
                default => throw new \RuntimeException("Unsupported destination type: {$destination->type}"),
            };

            $duration = round(microtime(true) - $startTime, 2);

            $log->update([
                'status' => 'success',
                'filename' => $filename,
                'size_bytes' => strlen($content),
                'duration_seconds' => $duration,
            ]);
        } catch (\Exception $e) {
            $duration = round(microtime(true) - $startTime, 2);

            $log->update([
                'status' => 'failed',
                'error_message' => $e->getMessage(),
                'duration_seconds' => $duration,
            ]);

            Log::error("Backup failed for node {$node->name} to {$destination->name}: {$e->getMessage()}");
        }

        return $log->fresh();
    }

    /**
     * Store backup content to AWS S3.
     */
    public function storeToS3(string $content, string $filename, array $config): void
    {
        $diskConfig = [
            'driver' => 's3',
            'key' => $config['access_key_id'] ?? '',
            'secret' => $config['secret_access_key'] ?? '',
            'region' => $config['region'] ?? 'us-east-1',
            'bucket' => $config['bucket'] ?? '',
        ];

        if (!empty($config['endpoint'])) {
            $diskConfig['endpoint'] = $config['endpoint'];
            $diskConfig['use_path_style_endpoint'] = true;
        }

        $prefix = trim($config['path_prefix'] ?? '', '/');
        $path = $prefix ? "{$prefix}/{$filename}" : $filename;

        Storage::build($diskConfig)->put($path, $content);
    }

    /**
     * Store backup content to Google Cloud Storage (via S3-compatible interop).
     */
    public function storeToGcs(string $content, string $filename, array $config): void
    {
        $diskConfig = [
            'driver' => 's3',
            'key' => $config['access_key_id'] ?? '',
            'secret' => $config['secret_access_key'] ?? '',
            'region' => 'auto',
            'bucket' => $config['bucket'] ?? '',
            'endpoint' => 'https://storage.googleapis.com',
            'use_path_style_endpoint' => true,
        ];

        $prefix = trim($config['path_prefix'] ?? '', '/');
        $path = $prefix ? "{$prefix}/{$filename}" : $filename;

        Storage::build($diskConfig)->put($path, $content);
    }

    /**
     * Store backup content to Dropbox via HTTP API.
     */
    public function storeToDropbox(string $content, string $filename, array $config): void
    {
        $token = $config['access_token'] ?? '';
        $prefix = trim($config['path_prefix'] ?? '', '/');
        $path = $prefix ? "/{$prefix}/{$filename}" : "/{$filename}";

        $response = Http::withToken($token)
            ->withHeaders([
                'Content-Type' => 'application/octet-stream',
                'Dropbox-API-Arg' => json_encode([
                    'path' => $path,
                    'mode' => 'overwrite',
                    'autorename' => false,
                    'mute' => true,
                ]),
            ])
            ->withBody($content, 'application/octet-stream')
            ->post('https://content.dropboxapi.com/2/files/upload');

        if ($response->failed()) {
            throw new \RuntimeException('Dropbox upload failed: ' . $response->body());
        }
    }

    /**
     * Store backup content to a mounted NFS path.
     */
    public function storeToNfs(string $content, string $filename, array $config): void
    {
        $mountPath = rtrim($config['mount_path'] ?? '/mnt/nfs/backups', '/');

        if (!is_dir($mountPath)) {
            throw new \RuntimeException("NFS mount path does not exist: {$mountPath}");
        }

        $filePath = "{$mountPath}/{$filename}";
        if (file_put_contents($filePath, $content) === false) {
            throw new \RuntimeException("Failed to write to NFS path: {$filePath}");
        }
    }

    /**
     * Store backup content to a mounted SMB share path.
     */
    public function storeToSmb(string $content, string $filename, array $config): void
    {
        $mountPath = rtrim($config['mount_path'] ?? '/mnt/smb/backups', '/');

        if (!is_dir($mountPath)) {
            throw new \RuntimeException("SMB mount path does not exist: {$mountPath}");
        }

        $filePath = "{$mountPath}/{$filename}";
        if (file_put_contents($filePath, $content) === false) {
            throw new \RuntimeException("Failed to write to SMB path: {$filePath}");
        }
    }

    /**
     * Store backup content to local storage.
     */
    public function storeToLocal(string $content, string $filename, array $config): void
    {
        $basePath = $config['path'] ?? 'backups';
        Storage::disk('local')->put("{$basePath}/{$filename}", $content);
    }

    /**
     * Test connectivity to a backup destination.
     */
    public function testDestination(BackupDestination $destination): bool
    {
        $config = $destination->config;

        try {
            match ($destination->type) {
                's3' => $this->testS3($config),
                'gcs' => $this->testGcs($config),
                'dropbox' => $this->testDropbox($config),
                'nfs' => $this->testMountPath($config['mount_path'] ?? '/mnt/nfs/backups'),
                'smb' => $this->testMountPath($config['mount_path'] ?? '/mnt/smb/backups'),
                'local' => $this->testLocal($config),
                default => throw new \RuntimeException("Unsupported type: {$destination->type}"),
            };

            $destination->update(['last_tested_at' => now()]);
            return true;
        } catch (\Exception $e) {
            Log::warning("Backup destination test failed for {$destination->name}: {$e->getMessage()}");
            throw $e;
        }
    }

    /**
     * Clean up old backups beyond the retention count.
     */
    public function cleanupOldBackups(BackupSchedule $schedule): void
    {
        $logs = BackupLog::where('backup_schedule_id', $schedule->id)
            ->where('status', 'success')
            ->orderByDesc('created_at')
            ->get();

        if ($logs->count() <= $schedule->retention_count) {
            return;
        }

        $toDelete = $logs->slice($schedule->retention_count);

        foreach ($toDelete as $log) {
            try {
                $this->deleteBackupFile($log);
            } catch (\Exception $e) {
                Log::warning("Failed to delete old backup file {$log->filename}: {$e->getMessage()}");
            }
            $log->delete();
        }
    }

    private function testS3(array $config): void
    {
        $diskConfig = [
            'driver' => 's3',
            'key' => $config['access_key_id'] ?? '',
            'secret' => $config['secret_access_key'] ?? '',
            'region' => $config['region'] ?? 'us-east-1',
            'bucket' => $config['bucket'] ?? '',
        ];

        if (!empty($config['endpoint'])) {
            $diskConfig['endpoint'] = $config['endpoint'];
            $diskConfig['use_path_style_endpoint'] = true;
        }

        $prefix = trim($config['path_prefix'] ?? '', '/');
        $testPath = $prefix ? "{$prefix}/.vyos-ui-test" : '.vyos-ui-test';

        $disk = Storage::build($diskConfig);
        $disk->put($testPath, 'test');
        $disk->delete($testPath);
    }

    private function testGcs(array $config): void
    {
        $diskConfig = [
            'driver' => 's3',
            'key' => $config['access_key_id'] ?? '',
            'secret' => $config['secret_access_key'] ?? '',
            'region' => 'auto',
            'bucket' => $config['bucket'] ?? '',
            'endpoint' => 'https://storage.googleapis.com',
            'use_path_style_endpoint' => true,
        ];

        $prefix = trim($config['path_prefix'] ?? '', '/');
        $testPath = $prefix ? "{$prefix}/.vyos-ui-test" : '.vyos-ui-test';

        $disk = Storage::build($diskConfig);
        $disk->put($testPath, 'test');
        $disk->delete($testPath);
    }

    private function testDropbox(array $config): void
    {
        $token = $config['access_token'] ?? '';

        $response = Http::withToken($token)
            ->post('https://api.dropboxapi.com/2/users/get_current_account');

        if ($response->failed()) {
            throw new \RuntimeException('Dropbox authentication failed: ' . $response->body());
        }
    }

    private function testMountPath(string $path): void
    {
        if (!is_dir($path)) {
            throw new \RuntimeException("Mount path does not exist: {$path}");
        }
        if (!is_writable($path)) {
            throw new \RuntimeException("Mount path is not writable: {$path}");
        }
    }

    private function testLocal(array $config): void
    {
        $basePath = $config['path'] ?? 'backups';
        Storage::disk('local')->put("{$basePath}/.vyos-ui-test", 'test');
        Storage::disk('local')->delete("{$basePath}/.vyos-ui-test");
    }

    private function deleteBackupFile(BackupLog $log): void
    {
        if (!$log->filename) {
            return;
        }

        $destination = $log->destination;
        if (!$destination) {
            return;
        }

        $config = $destination->config;

        match ($destination->type) {
            'local' => Storage::disk('local')->delete(($config['path'] ?? 'backups') . '/' . $log->filename),
            'nfs' => @unlink(rtrim($config['mount_path'] ?? '/mnt/nfs/backups', '/') . '/' . $log->filename),
            'smb' => @unlink(rtrim($config['mount_path'] ?? '/mnt/smb/backups', '/') . '/' . $log->filename),
            default => null, // S3/GCS/Dropbox cleanup can be implemented if needed
        };
    }
}
