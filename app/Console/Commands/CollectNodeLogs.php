<?php

namespace App\Console\Commands;

use App\Models\AggregatedLog;
use App\Models\Node;
use App\Services\Vyos\VyosClient;
use Carbon\Carbon;
use Illuminate\Console\Command;

class CollectNodeLogs extends Command
{
    protected $signature = 'logs:collect';
    protected $description = 'Collect syslog entries from all managed VyOS nodes';

    /**
     * Map syslog priority keywords to severity levels.
     */
    private const FACILITY_MAP = [
        'kern' => 'kern',
        'user' => 'user',
        'mail' => 'mail',
        'daemon' => 'daemon',
        'auth' => 'auth',
        'syslog' => 'syslog',
        'lpr' => 'lpr',
        'news' => 'news',
        'cron' => 'cron',
        'local0' => 'local0',
        'local1' => 'local1',
        'local2' => 'local2',
        'local3' => 'local3',
        'local4' => 'local4',
        'local5' => 'local5',
        'local6' => 'local6',
        'local7' => 'local7',
    ];

    public function handle(): int
    {
        $nodes = Node::all();
        $collected = 0;

        foreach ($nodes as $node) {
            try {
                $client = new VyosClient(
                    $node->host,
                    (int) $node->port,
                    $node->api_key,
                    $node->verify_ssl,
                    15
                );

                $result = $client->show(['log', 'tail', '100']);
                $raw = $result['data'] ?? '';

                if (empty($raw)) {
                    continue;
                }

                // Get the last collected log timestamp for this node
                $lastLog = AggregatedLog::where('node_id', $node->id)
                    ->orderByDesc('logged_at')
                    ->first();
                $lastTimestamp = $lastLog?->logged_at;

                $lines = explode("\n", trim($raw));
                $year = now()->year;

                foreach ($lines as $line) {
                    $parsed = $this->parseSyslogLine($line, $year);
                    if (!$parsed) {
                        continue;
                    }

                    // Skip if we already have this log entry (dedup by timestamp)
                    if ($lastTimestamp && $parsed['logged_at']->lte($lastTimestamp)) {
                        continue;
                    }

                    AggregatedLog::create([
                        'node_id' => $node->id,
                        'facility' => $parsed['facility'],
                        'severity' => $parsed['severity'],
                        'process' => $parsed['process'],
                        'message' => $parsed['message'],
                        'logged_at' => $parsed['logged_at'],
                    ]);

                    $collected++;
                }
            } catch (\Exception $e) {
                $this->warn("Failed to collect logs from {$node->name}: {$e->getMessage()}");
            }
        }

        $this->info("Collected {$collected} new log entries.");

        return self::SUCCESS;
    }

    /**
     * Parse a VyOS syslog line.
     * Format: "Mar 14 15:30:01 vyos systemd[1]: Started Session 42."
     */
    private function parseSyslogLine(string $line, int $year): ?array
    {
        $line = trim($line);
        if (empty($line)) {
            return null;
        }

        // Standard syslog format: Month Day HH:MM:SS hostname process[pid]: message
        if (!preg_match('/^(\w{3})\s+(\d{1,2})\s+(\d{2}:\d{2}:\d{2})\s+(\S+)\s+(\S+?)(?:\[(\d+)\])?:\s*(.*)$/', $line, $m)) {
            // Try without process/pid (kernel messages etc.)
            if (!preg_match('/^(\w{3})\s+(\d{1,2})\s+(\d{2}:\d{2}:\d{2})\s+(\S+)\s+(.*)$/', $line, $m2)) {
                return null;
            }

            $timestamp = $this->parseTimestamp($m2[1], $m2[2], $m2[3], $year);
            if (!$timestamp) {
                return null;
            }

            return [
                'logged_at' => $timestamp,
                'facility' => null,
                'severity' => $this->guessSeverity($m2[5]),
                'process' => null,
                'message' => $m2[5],
            ];
        }

        $timestamp = $this->parseTimestamp($m[1], $m[2], $m[3], $year);
        if (!$timestamp) {
            return null;
        }

        $process = $m[5];
        $message = $m[7];

        // Determine facility from process name
        $facility = $this->guessFacility($process);
        $severity = $this->guessSeverity($message);

        return [
            'logged_at' => $timestamp,
            'facility' => $facility,
            'severity' => $severity,
            'process' => $process,
            'message' => $message,
        ];
    }

    private function parseTimestamp(string $month, string $day, string $time, int $year): ?Carbon
    {
        try {
            return Carbon::createFromFormat('Y M j H:i:s', "{$year} {$month} {$day} {$time}");
        } catch (\Exception) {
            return null;
        }
    }

    private function guessFacility(string $process): ?string
    {
        $proc = strtolower($process);

        if (str_contains($proc, 'kernel') || str_contains($proc, 'kern')) {
            return 'kern';
        }
        if (str_contains($proc, 'sshd') || str_contains($proc, 'login') || str_contains($proc, 'sudo') || str_contains($proc, 'pam')) {
            return 'auth';
        }
        if (str_contains($proc, 'cron') || str_contains($proc, 'anacron')) {
            return 'cron';
        }
        if (str_contains($proc, 'systemd') || str_contains($proc, 'bgpd') || str_contains($proc, 'ospfd') || str_contains($proc, 'zebra') || str_contains($proc, 'vyos')) {
            return 'daemon';
        }

        return null;
    }

    private function guessSeverity(string $message): string
    {
        $msg = strtolower($message);

        if (preg_match('/\b(panic|emerg)\b/', $msg)) {
            return 'emerg';
        }
        if (preg_match('/\balert\b/', $msg)) {
            return 'alert';
        }
        if (preg_match('/\b(crit|critical|fatal)\b/', $msg)) {
            return 'crit';
        }
        if (preg_match('/\b(error|err|fail|failed|failure)\b/', $msg)) {
            return 'err';
        }
        if (preg_match('/\b(warn|warning)\b/', $msg)) {
            return 'warning';
        }
        if (preg_match('/\bnotice\b/', $msg)) {
            return 'notice';
        }
        if (preg_match('/\bdebug\b/', $msg)) {
            return 'debug';
        }

        return 'info';
    }
}
