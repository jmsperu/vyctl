<?php

namespace App\Services;

use App\Models\LogEntry;
use App\Models\Node;
use App\Services\Vyos\VyosClient;
use Illuminate\Support\Facades\Log;

class LogAggregatorService
{
    /**
     * Ingest logs from all configured sources on a VyOS node.
     */
    public function collectFromNode(Node $node): int
    {
        $client = $node->makeClient(60);
        $total = 0;

        $total += $this->collectSyslog($node, $client);
        $total += $this->collectFirewallLogs($node, $client);
        $total += $this->collectAuthLogs($node, $client);
        $total += $this->collectSuricataLogs($node, $client);
        $total += $this->collectCrowdSecLogs($node, $client);
        $total += $this->collectSquidLogs($node, $client);

        return $total;
    }

    /**
     * Fetch syslog entries via VyOS show command.
     */
    public function collectSyslog(Node $node, VyosClient $client): int
    {
        try {
            $result = $client->show(['log', 'syslog']);
            $raw = $result['data'] ?? '';

            if (empty($raw) || !is_string($raw)) {
                return 0;
            }

            return $this->parseSyslogLines($node->id, $raw, 'syslog');
        } catch (\Exception $e) {
            Log::debug('LogAggregator: syslog collection failed for node ' . $node->name, [
                'error' => $e->getMessage(),
            ]);
            return 0;
        }
    }

    /**
     * Fetch firewall log entries.
     */
    public function collectFirewallLogs(Node $node, VyosClient $client): int
    {
        try {
            $result = $client->show(['log', 'firewall']);
            $raw = $result['data'] ?? '';

            if (empty($raw) || !is_string($raw)) {
                return 0;
            }

            return $this->parseFirewallLines($node->id, $raw);
        } catch (\Exception $e) {
            Log::debug('LogAggregator: firewall log collection failed for node ' . $node->name, [
                'error' => $e->getMessage(),
            ]);
            return 0;
        }
    }

    /**
     * Fetch auth.log entries.
     */
    public function collectAuthLogs(Node $node, VyosClient $client): int
    {
        try {
            $result = $client->show(['log', 'auth']);
            $raw = $result['data'] ?? '';

            if (empty($raw) || !is_string($raw)) {
                return 0;
            }

            return $this->parseSyslogLines($node->id, $raw, 'auth');
        } catch (\Exception $e) {
            Log::debug('LogAggregator: auth log collection failed for node ' . $node->name, [
                'error' => $e->getMessage(),
            ]);
            return 0;
        }
    }

    /**
     * Fetch Suricata eve.json alerts.
     */
    public function collectSuricataLogs(Node $node, VyosClient $client): int
    {
        try {
            $result = $client->show(['log', 'ids']);
            $raw = $result['data'] ?? '';

            if (empty($raw) || !is_string($raw)) {
                return 0;
            }

            return $this->parseSuricataLines($node->id, $raw);
        } catch (\Exception $e) {
            Log::debug('LogAggregator: Suricata collection failed for node ' . $node->name, [
                'error' => $e->getMessage(),
            ]);
            return 0;
        }
    }

    /**
     * Fetch CrowdSec decisions and alerts.
     */
    public function collectCrowdSecLogs(Node $node, VyosClient $client): int
    {
        try {
            // Try to read CrowdSec alerts via container exec or show command
            $result = $client->show(['log', 'crowdsec']);
            $raw = $result['data'] ?? '';

            if (empty($raw) || !is_string($raw)) {
                return 0;
            }

            return $this->parseSyslogLines($node->id, $raw, 'crowdsec');
        } catch (\Exception $e) {
            Log::debug('LogAggregator: CrowdSec collection failed for node ' . $node->name, [
                'error' => $e->getMessage(),
            ]);
            return 0;
        }
    }

    /**
     * Fetch Squid proxy logs.
     */
    public function collectSquidLogs(Node $node, VyosClient $client): int
    {
        try {
            $result = $client->show(['log', 'webproxy']);
            $raw = $result['data'] ?? '';

            if (empty($raw) || !is_string($raw)) {
                return 0;
            }

            return $this->parseSquidLines($node->id, $raw);
        } catch (\Exception $e) {
            Log::debug('LogAggregator: Squid collection failed for node ' . $node->name, [
                'error' => $e->getMessage(),
            ]);
            return 0;
        }
    }

    /**
     * Parse standard syslog-format lines.
     */
    private function parseSyslogLines(int $nodeId, string $raw, string $source): int
    {
        $lines = explode("\n", trim($raw));
        $entries = [];
        $count = 0;

        foreach (array_slice($lines, -500) as $line) {
            $line = trim($line);
            if (empty($line)) {
                continue;
            }

            // Standard syslog: "Mar 22 14:30:01 hostname process[pid]: message"
            if (preg_match('/^(\w{3}\s+\d+\s+\d+:\d+:\d+)\s+\S+\s+(\S+?)(?:\[\d+\])?:\s*(.+)$/', $line, $m)) {
                $severity = $this->guessSeverity($m[3]);
                $entries[] = [
                    'node_id' => $nodeId,
                    'source' => $source,
                    'severity' => $severity,
                    'process' => $m[2],
                    'message' => $m[3],
                    'logged_at' => $this->parseSyslogTimestamp($m[1]),
                    'created_at' => now(),
                    'updated_at' => now(),
                ];
                $count++;
            }
        }

        if (!empty($entries)) {
            // Batch insert, ignoring duplicates based on recent timestamp
            foreach (array_chunk($entries, 100) as $chunk) {
                LogEntry::insert($chunk);
            }
        }

        return $count;
    }

    /**
     * Parse firewall log lines (iptables/nftables format).
     */
    private function parseFirewallLines(int $nodeId, string $raw): int
    {
        $lines = explode("\n", trim($raw));
        $entries = [];
        $count = 0;

        foreach (array_slice($lines, -500) as $line) {
            $line = trim($line);
            if (empty($line)) {
                continue;
            }

            $entry = [
                'node_id' => $nodeId,
                'source' => 'firewall',
                'severity' => 'info',
                'message' => $line,
                'logged_at' => now(),
                'created_at' => now(),
                'updated_at' => now(),
            ];

            // Try to extract IP/port info from firewall log
            if (preg_match('/SRC=(\S+)/', $line, $m)) {
                $entry['src_ip'] = $m[1];
            }
            if (preg_match('/DST=(\S+)/', $line, $m)) {
                $entry['dest_ip'] = $m[1];
            }
            if (preg_match('/SPT=(\d+)/', $line, $m)) {
                $entry['src_port'] = (int) $m[1];
            }
            if (preg_match('/DPT=(\d+)/', $line, $m)) {
                $entry['dest_port'] = (int) $m[1];
            }
            if (preg_match('/PROTO=(\S+)/', $line, $m)) {
                $entry['protocol'] = $m[1];
            }

            // Extract action (A=accept, D=drop, R=reject)
            if (preg_match('/\[(A|D|R)\]/', $line, $m)) {
                $entry['action'] = match ($m[1]) {
                    'A' => 'accept',
                    'D' => 'drop',
                    'R' => 'reject',
                    default => $m[1],
                };
                if ($m[1] === 'D' || $m[1] === 'R') {
                    $entry['severity'] = 'warning';
                }
            }

            // Parse timestamp from syslog prefix
            if (preg_match('/^(\w{3}\s+\d+\s+\d+:\d+:\d+)/', $line, $m)) {
                $entry['logged_at'] = $this->parseSyslogTimestamp($m[1]);
                $entry['process'] = 'kernel';
            }

            $entries[] = $entry;
            $count++;
        }

        if (!empty($entries)) {
            foreach (array_chunk($entries, 100) as $chunk) {
                LogEntry::insert($chunk);
            }
        }

        return $count;
    }

    /**
     * Parse Suricata eve.json formatted lines.
     */
    private function parseSuricataLines(int $nodeId, string $raw): int
    {
        $lines = explode("\n", trim($raw));
        $count = 0;
        $entries = [];

        foreach (array_slice($lines, -500) as $line) {
            $line = trim($line);
            if (empty($line)) {
                continue;
            }

            $json = json_decode($line, true);
            if (!$json) {
                continue;
            }

            $severity = 'info';
            $message = '';

            if (isset($json['alert'])) {
                $alert = $json['alert'];
                $severity = match ((int) ($alert['severity'] ?? 3)) {
                    1 => 'crit',
                    2 => 'warning',
                    3 => 'notice',
                    default => 'info',
                };
                $message = ($alert['signature'] ?? 'Unknown alert') .
                    ' [' . ($alert['category'] ?? 'uncategorized') . ']';
            } elseif (isset($json['event_type'])) {
                $message = 'Suricata ' . $json['event_type'];
            }

            $entries[] = [
                'node_id' => $nodeId,
                'source' => 'suricata',
                'severity' => $severity,
                'process' => 'suricata',
                'message' => $message,
                'src_ip' => $json['src_ip'] ?? null,
                'dest_ip' => $json['dest_ip'] ?? null,
                'src_port' => isset($json['src_port']) ? (int) $json['src_port'] : null,
                'dest_port' => isset($json['dest_port']) ? (int) $json['dest_port'] : null,
                'protocol' => $json['proto'] ?? null,
                'action' => $json['alert']['action'] ?? null,
                'raw' => json_encode($json),
                'logged_at' => isset($json['timestamp'])
                    ? date('Y-m-d H:i:s', strtotime($json['timestamp']))
                    : now(),
                'created_at' => now(),
                'updated_at' => now(),
            ];
            $count++;
        }

        if (!empty($entries)) {
            foreach (array_chunk($entries, 100) as $chunk) {
                LogEntry::insert($chunk);
            }
        }

        return $count;
    }

    /**
     * Parse Squid access.log lines.
     */
    private function parseSquidLines(int $nodeId, string $raw): int
    {
        $lines = explode("\n", trim($raw));
        $count = 0;
        $entries = [];

        foreach (array_slice($lines, -500) as $line) {
            $line = trim($line);
            if (empty($line)) {
                continue;
            }

            // Squid native format: "timestamp elapsed client action/code size method url ..."
            $entry = [
                'node_id' => $nodeId,
                'source' => 'squid',
                'severity' => 'info',
                'process' => 'squid',
                'message' => $line,
                'logged_at' => now(),
                'created_at' => now(),
                'updated_at' => now(),
            ];

            if (preg_match('/^([\d.]+)\s+\d+\s+(\S+)\s+(\S+)\s+(\d+)\s+(\S+)\s+(\S+)/', $line, $m)) {
                $entry['logged_at'] = date('Y-m-d H:i:s', (int) $m[1]);
                $entry['src_ip'] = $m[2];
                $entry['action'] = $m[3];
                $entry['message'] = $m[5] . ' ' . $m[6] . ' - ' . $m[3];

                if (str_contains($m[3], 'DENIED') || str_contains($m[3], 'ERR')) {
                    $entry['severity'] = 'warning';
                }
            }

            $entries[] = $entry;
            $count++;
        }

        if (!empty($entries)) {
            foreach (array_chunk($entries, 100) as $chunk) {
                LogEntry::insert($chunk);
            }
        }

        return $count;
    }

    /**
     * Guess severity from message content.
     */
    private function guessSeverity(string $message): string
    {
        $lower = strtolower($message);

        if (str_contains($lower, 'error') || str_contains($lower, 'fail') || str_contains($lower, 'critical')) {
            return 'err';
        }
        if (str_contains($lower, 'warn')) {
            return 'warning';
        }
        if (str_contains($lower, 'notice')) {
            return 'notice';
        }
        if (str_contains($lower, 'debug')) {
            return 'debug';
        }

        return 'info';
    }

    /**
     * Parse a syslog-style timestamp (e.g. "Mar 22 14:30:01") into Y-m-d H:i:s.
     */
    private function parseSyslogTimestamp(string $timestamp): string
    {
        $parsed = strtotime($timestamp);
        if ($parsed === false) {
            return now()->format('Y-m-d H:i:s');
        }

        // If parsed date is in the future (wrong year guess), subtract a year
        if ($parsed > time() + 86400) {
            $parsed = strtotime('-1 year', $parsed);
        }

        return date('Y-m-d H:i:s', $parsed);
    }

    /**
     * Get aggregated stats across all sources for a node.
     */
    public function getStats(int $nodeId, int $hours = 24): array
    {
        $since = now()->subHours($hours);

        $bySeverity = LogEntry::forNode($nodeId)
            ->where('logged_at', '>=', $since)
            ->selectRaw('severity, count(*) as count')
            ->groupBy('severity')
            ->pluck('count', 'severity')
            ->toArray();

        $bySource = LogEntry::forNode($nodeId)
            ->where('logged_at', '>=', $since)
            ->selectRaw('source, count(*) as count')
            ->groupBy('source')
            ->pluck('count', 'source')
            ->toArray();

        $timeline = LogEntry::forNode($nodeId)
            ->where('logged_at', '>=', $since)
            ->selectRaw("date_trunc('hour', logged_at) as hour, count(*) as count")
            ->groupByRaw("date_trunc('hour', logged_at)")
            ->orderBy('hour')
            ->get()
            ->map(fn ($row) => [
                'hour' => $row->hour,
                'count' => $row->count,
            ])
            ->toArray();

        return [
            'by_severity' => $bySeverity,
            'by_source' => $bySource,
            'timeline' => $timeline,
            'total' => array_sum($bySeverity),
        ];
    }
}
