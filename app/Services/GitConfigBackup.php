<?php

namespace App\Services;

use App\Models\GitBackupSetting;
use App\Models\Node;
use App\Services\Vyos\VyosClient;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Process;

class GitConfigBackup
{
    private ?string $tempDir = null;
    private ?string $sshKeyFile = null;

    /**
     * Push configs for all nodes to the configured git repo.
     */
    public function pushConfigs(): array
    {
        $settings = GitBackupSetting::current();

        if (!$settings) {
            throw new \RuntimeException('Git backup settings not configured.');
        }

        $results = [];

        try {
            $this->tempDir = sys_get_temp_dir() . '/vyos-git-backup-' . uniqid();
            mkdir($this->tempDir, 0700, true);

            // Set up SSH key if provided
            $env = $this->buildGitEnv($settings);

            // Clone or init repo
            $this->cloneRepo($settings, $env);

            $nodes = Node::all();

            if ($nodes->isEmpty()) {
                throw new \RuntimeException('No nodes configured.');
            }

            $hasChanges = false;

            foreach ($nodes as $node) {
                try {
                    $client = new VyosClient(
                        $node->host,
                        $node->port,
                        $node->api_key,
                        $node->verify_ssl
                    );

                    // Fetch configuration commands
                    $result = $client->show(['configuration', 'commands']);
                    $configText = $result['data'] ?? '';

                    if (is_array($configText)) {
                        $configText = implode("\n", $configText);
                    }

                    $nodeName = preg_replace('/[^a-zA-Z0-9_-]/', '_', $node->name);
                    $filePath = "{$this->tempDir}/{$nodeName}.conf";

                    file_put_contents($filePath, $configText);

                    // Git add
                    Process::path($this->tempDir)
                        ->env($env)
                        ->run("git add {$nodeName}.conf");

                    $results[$node->name] = 'success';
                    $hasChanges = true;
                } catch (\Exception $e) {
                    $results[$node->name] = 'error: ' . $e->getMessage();
                    Log::warning("Git backup failed for node {$node->name}: {$e->getMessage()}");
                }
            }

            if ($hasChanges) {
                // Check if there are actual changes to commit
                $statusResult = Process::path($this->tempDir)
                    ->env($env)
                    ->run('git status --porcelain');

                if (trim($statusResult->output()) !== '') {
                    $timestamp = now()->format('Y-m-d H:i:s');
                    $message = "Config backup " . now()->format('Y-m-d H:i:s');

                    Process::path($this->tempDir)
                        ->env($env)
                        ->run([
                            'git', 'commit', '-m', $message,
                            '--author', 'VyOS UI <vyos-ui@localhost>',
                        ]);

                    // Push
                    $pushResult = Process::path($this->tempDir)
                        ->env($env)
                        ->timeout(60)
                        ->run("git push origin {$settings->branch}");

                    if ($pushResult->failed()) {
                        throw new \RuntimeException('Git push failed: ' . $pushResult->errorOutput());
                    }

                    $settings->update([
                        'last_pushed_at' => now(),
                        'last_error' => null,
                    ]);
                } else {
                    $results['_status'] = 'No changes detected.';
                }
            }
        } catch (\Exception $e) {
            if (isset($settings)) {
                $settings->update(['last_error' => $e->getMessage()]);
            }
            throw $e;
        } finally {
            $this->cleanup();
        }

        return $results;
    }

    /**
     * Test git connection by cloning/pulling the repo.
     */
    public function testConnection(): bool
    {
        $settings = GitBackupSetting::current();

        if (!$settings) {
            throw new \RuntimeException('Git backup settings not configured.');
        }

        try {
            $this->tempDir = sys_get_temp_dir() . '/vyos-git-test-' . uniqid();
            mkdir($this->tempDir, 0700, true);

            $env = $this->buildGitEnv($settings);

            $result = Process::path($this->tempDir)
                ->env($env)
                ->timeout(30)
                ->run("git clone --depth 1 --branch {$settings->branch} {$settings->repo_url} .");

            if ($result->failed()) {
                // Try without branch (might not exist yet)
                $result2 = Process::path($this->tempDir)
                    ->env($env)
                    ->timeout(30)
                    ->run("git clone --depth 1 {$settings->repo_url} .");

                if ($result2->failed()) {
                    throw new \RuntimeException($result2->errorOutput());
                }
            }

            return true;
        } finally {
            $this->cleanup();
        }
    }

    /**
     * Get recent git log entries.
     */
    public function getHistory(int $limit = 20): array
    {
        $settings = GitBackupSetting::current();

        if (!$settings) {
            return [];
        }

        try {
            $this->tempDir = sys_get_temp_dir() . '/vyos-git-history-' . uniqid();
            mkdir($this->tempDir, 0700, true);

            $env = $this->buildGitEnv($settings);

            $cloneResult = Process::path($this->tempDir)
                ->env($env)
                ->timeout(30)
                ->run("git clone --branch {$settings->branch} {$settings->repo_url} .");

            if ($cloneResult->failed()) {
                return [];
            }

            $logResult = Process::path($this->tempDir)
                ->env($env)
                ->run("git log --oneline --format='%H|%ai|%s' -n {$limit}");

            if ($logResult->failed()) {
                return [];
            }

            $entries = [];
            foreach (explode("\n", trim($logResult->output())) as $line) {
                if (empty($line)) continue;
                $parts = explode('|', $line, 3);
                if (count($parts) === 3) {
                    $entries[] = [
                        'hash' => $parts[0],
                        'date' => $parts[1],
                        'message' => $parts[2],
                    ];
                }
            }

            return $entries;
        } finally {
            $this->cleanup();
        }
    }

    private function cloneRepo(GitBackupSetting $settings, array $env): void
    {
        $result = Process::path($this->tempDir)
            ->env($env)
            ->timeout(60)
            ->run("git clone --branch {$settings->branch} {$settings->repo_url} .");

        if ($result->failed()) {
            // Branch might not exist, try default clone then create branch
            $result2 = Process::path($this->tempDir)
                ->env($env)
                ->timeout(60)
                ->run("git clone {$settings->repo_url} .");

            if ($result2->failed()) {
                // Repo might be empty, init and add remote
                Process::path($this->tempDir)->run('git init');
                Process::path($this->tempDir)
                    ->env($env)
                    ->run("git remote add origin {$settings->repo_url}");
                Process::path($this->tempDir)
                    ->run("git checkout -b {$settings->branch}");
            } else {
                Process::path($this->tempDir)
                    ->run("git checkout -b {$settings->branch}");
            }
        }

        // Configure git user for commits
        Process::path($this->tempDir)->run('git config user.email "vyos-ui@localhost"');
        Process::path($this->tempDir)->run('git config user.name "VyOS UI"');
    }

    private function buildGitEnv(GitBackupSetting $settings): array
    {
        $env = [
            'GIT_TERMINAL_PROMPT' => '0',
        ];

        if ($settings->ssh_private_key) {
            $this->sshKeyFile = sys_get_temp_dir() . '/vyos-git-key-' . uniqid();
            file_put_contents($this->sshKeyFile, $settings->ssh_private_key);
            chmod($this->sshKeyFile, 0600);

            $env['GIT_SSH_COMMAND'] = "ssh -i {$this->sshKeyFile} -o StrictHostKeyChecking=no -o UserKnownHostsFile=/dev/null";
        }

        if ($settings->token && $settings->username) {
            // For HTTPS auth, rewrite the repo URL with credentials
            // The token is used via credential helper or embedded in URL
            $env['GIT_ASKPASS'] = 'echo';
            $env['GIT_USERNAME'] = $settings->username;
            $env['GIT_PASSWORD'] = $settings->token;
        }

        return $env;
    }

    private function cleanup(): void
    {
        if ($this->sshKeyFile && file_exists($this->sshKeyFile)) {
            unlink($this->sshKeyFile);
            $this->sshKeyFile = null;
        }

        if ($this->tempDir && is_dir($this->tempDir)) {
            Process::run("rm -rf {$this->tempDir}");
            $this->tempDir = null;
        }
    }
}
