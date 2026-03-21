<?php

namespace App\Console\Commands;

use App\Services\GitConfigBackup;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;

class GitBackupConfigs extends Command
{
    protected $signature = 'config:git-backup';

    protected $description = 'Push VyOS configuration backups to a Git repository';

    public function handle(GitConfigBackup $service): int
    {
        $this->info('Starting Git config backup...');

        try {
            $results = $service->pushConfigs();

            foreach ($results as $node => $status) {
                if ($node === '_status') {
                    $this->info($status);
                    continue;
                }

                if ($status === 'success') {
                    $this->info("  {$node}: OK");
                } else {
                    $this->warn("  {$node}: {$status}");
                }
            }

            $this->info('Git backup complete.');
            return self::SUCCESS;
        } catch (\Exception $e) {
            $this->error("Git backup failed: {$e->getMessage()}");
            Log::error("Git backup command failed: {$e->getMessage()}");
            return self::FAILURE;
        }
    }
}
