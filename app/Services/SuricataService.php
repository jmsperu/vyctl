<?php

namespace App\Services;

use App\Models\Node;
use App\Models\SuricataAlert;
use App\Services\Vyos\VyosClient;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Log;

class SuricataService
{
    private const EVE_LOG_PATH = '/var/log/suricata/eve.json';
    private const FAST_LOG_PATH = '/var/log/suricata/fast.log';

    /**
     * Fetch and parse recent Suricata alerts from a VyOS node.
     * Uses the VyOS operational-mode API to read log files.
     */
    public function fetchAlerts(Node $node, int $lines = 500): array
    {
        $client = $node->makeClient(60);
        $alerts = [];

        // Try EVE JSON log first (structured)
        try {
            $result = $client->show(['log', 'tail', self::EVE_LOG_PATH, (string) $lines]);
            $raw = $result['data'] ?? '';
            $alerts = $this->parseEveLog($raw);
        } catch (\Exception $e) {
            Log::debug("Suricata EVE log not available on {$node->name}: {$e->getMessage()}");
        }

        // Fallback to fast.log if EVE unavailable
        if (empty($alerts)) {
            try {
                $result = $client->show(['log', 'tail', self::FAST_LOG_PATH, (string) $lines]);
                $raw = $result['data'] ?? '';
                $alerts = $this->parseFastLog($raw);
            } catch (\Exception $e) {
                Log::debug("Suricata fast.log not available on {$node->name}: {$e->getMessage()}");
            }
        }

        return $alerts;
    }

    /**
     * Sync alerts from a node into the database.
     * Only imports alerts newer than the last stored alert.
     */
    public function syncAlerts(Node $node, int $lines = 1000): int
    {
        $alerts = $this->fetchAlerts($node, $lines);

        if (empty($alerts)) {
            return 0;
        }

        $lastAlert = SuricataAlert::where('node_id', $node->id)
            ->orderByDesc('alert_timestamp')
            ->first();

        $cutoff = $lastAlert?->alert_timestamp;
        $imported = 0;

        foreach ($alerts as $alert) {
            $ts = Carbon::parse($alert['timestamp']);

            if ($cutoff && $ts->lte($cutoff)) {
                continue;
            }

            SuricataAlert::create([
                'node_id' => $node->id,
                'alert_timestamp' => $ts,
                'signature_id' => $alert['signature_id'] ?? null,
                'signature' => $alert['signature'] ?? null,
                'severity' => $alert['severity'] ?? 3,
                'category' => $alert['category'] ?? null,
                'src_ip' => $alert['src_ip'] ?? null,
                'src_port' => $alert['src_port'] ?? null,
                'dest_ip' => $alert['dest_ip'] ?? null,
                'dest_port' => $alert['dest_port'] ?? null,
                'protocol' => $alert['protocol'] ?? null,
                'action' => $alert['action'] ?? null,
                'raw' => $alert['raw'] ?? null,
            ]);

            $imported++;
        }

        return $imported;
    }

    /**
     * Parse EVE JSON log lines into alert arrays.
     * EVE format: one JSON object per line, alert events have event_type="alert".
     */
    public function parseEveLog(string $raw): array
    {
        $alerts = [];
        $lines = explode("\n", trim($raw));

        foreach ($lines as $line) {
            $line = trim($line);
            if (empty($line)) {
                continue;
            }

            $event = json_decode($line, true);
            if (!$event || ($event['event_type'] ?? '') !== 'alert') {
                continue;
            }

            $alertData = $event['alert'] ?? [];

            $alerts[] = [
                'timestamp' => $event['timestamp'] ?? now()->toIso8601String(),
                'signature_id' => $alertData['signature_id'] ?? null,
                'signature' => $alertData['signature'] ?? null,
                'severity' => $alertData['severity'] ?? 3,
                'category' => $alertData['category'] ?? null,
                'src_ip' => $event['src_ip'] ?? null,
                'src_port' => $event['src_port'] ?? null,
                'dest_ip' => $event['dest_ip'] ?? null,
                'dest_port' => $event['dest_port'] ?? null,
                'protocol' => $event['proto'] ?? null,
                'action' => $alertData['action'] ?? $event['action'] ?? null,
                'raw' => $event,
            ];
        }

        return $alerts;
    }

    /**
     * Parse Suricata fast.log format.
     * Format: MM/DD/YYYY-HH:MM:SS.FFFFFF  [**] [1:SIGID:REV] Signature [**] [Classification: Cat] [Priority: N] {PROTO} SRC:PORT -> DST:PORT
     */
    public function parseFastLog(string $raw): array
    {
        $alerts = [];
        $lines = explode("\n", trim($raw));

        foreach ($lines as $line) {
            $line = trim($line);
            if (empty($line)) {
                continue;
            }

            if (preg_match(
                '/^(\d{2}\/\d{2}\/\d{4}-\d{2}:\d{2}:\d{2}\.\d+)\s+'
                . '\[\*\*\]\s+\[(\d+):(\d+):(\d+)\]\s+(.+?)\s+\[\*\*\]'
                . '(?:\s+\[Classification:\s+(.+?)\])?'
                . '(?:\s+\[Priority:\s+(\d+)\])?'
                . '(?:\s+\{(\w+)\})?'
                . '(?:\s+([\d.]+):?(\d+)?\s+->\s+([\d.]+):?(\d+)?)?/',
                $line,
                $m
            )) {
                $alerts[] = [
                    'timestamp' => $this->parseFastLogTimestamp($m[1]),
                    'signature_id' => (int) $m[3],
                    'signature' => trim($m[5]),
                    'severity' => isset($m[7]) ? (int) $m[7] : 3,
                    'category' => $m[6] ?? null,
                    'src_ip' => $m[9] ?? null,
                    'src_port' => isset($m[10]) ? (int) $m[10] : null,
                    'dest_ip' => $m[11] ?? null,
                    'dest_port' => isset($m[12]) ? (int) $m[12] : null,
                    'protocol' => $m[8] ?? null,
                    'action' => null,
                    'raw' => ['fast_log_line' => $line],
                ];
            }
        }

        return $alerts;
    }

    private function parseFastLogTimestamp(string $ts): string
    {
        // MM/DD/YYYY-HH:MM:SS.FFFFFF -> Carbon
        try {
            return Carbon::createFromFormat('m/d/Y-H:i:s.u', $ts)->toIso8601String();
        } catch (\Exception) {
            return now()->toIso8601String();
        }
    }

    /**
     * Get alert statistics for a node.
     */
    public function getStats(int $nodeId, int $hours = 24): array
    {
        $since = now()->subHours($hours);

        $total = SuricataAlert::forNode($nodeId)->recent($hours)->count();

        $bySeverity = SuricataAlert::forNode($nodeId)
            ->recent($hours)
            ->selectRaw('severity, COUNT(*) as count')
            ->groupBy('severity')
            ->pluck('count', 'severity')
            ->toArray();

        $topAttackers = SuricataAlert::forNode($nodeId)
            ->recent($hours)
            ->whereNotNull('src_ip')
            ->selectRaw('src_ip, COUNT(*) as count')
            ->groupBy('src_ip')
            ->orderByDesc('count')
            ->limit(10)
            ->pluck('count', 'src_ip')
            ->toArray();

        $topSignatures = SuricataAlert::forNode($nodeId)
            ->recent($hours)
            ->whereNotNull('signature')
            ->selectRaw('signature, severity, COUNT(*) as count')
            ->groupBy('signature', 'severity')
            ->orderByDesc('count')
            ->limit(10)
            ->get()
            ->toArray();

        // Timeline: hourly alert counts for the last N hours
        $timeline = SuricataAlert::forNode($nodeId)
            ->where('alert_timestamp', '>=', $since)
            ->selectRaw("DATE_TRUNC('hour', alert_timestamp) as hour, COUNT(*) as count")
            ->groupBy('hour')
            ->orderBy('hour')
            ->get()
            ->map(fn ($row) => [
                'hour' => Carbon::parse($row->hour)->format('H:i'),
                'count' => $row->count,
            ])
            ->toArray();

        return [
            'total' => $total,
            'by_severity' => [
                'high' => $bySeverity[1] ?? 0,
                'medium' => $bySeverity[2] ?? 0,
                'low' => $bySeverity[3] ?? 0,
            ],
            'top_attackers' => $topAttackers,
            'top_signatures' => $topSignatures,
            'timeline' => $timeline,
        ];
    }

    /**
     * Get recent alerts for display.
     */
    public function getRecentAlerts(int $nodeId, int $limit = 50): array
    {
        return SuricataAlert::forNode($nodeId)
            ->orderByDesc('alert_timestamp')
            ->limit($limit)
            ->get()
            ->map(fn ($a) => [
                'id' => $a->id,
                'timestamp' => $a->alert_timestamp->toIso8601String(),
                'time_ago' => $a->alert_timestamp->diffForHumans(),
                'signature_id' => $a->signature_id,
                'signature' => $a->signature,
                'severity' => $a->severity,
                'severity_label' => $a->severityLabel(),
                'category' => $a->category,
                'src_ip' => $a->src_ip,
                'src_port' => $a->src_port,
                'dest_ip' => $a->dest_ip,
                'dest_port' => $a->dest_port,
                'protocol' => $a->protocol,
                'action' => $a->action,
            ])
            ->toArray();
    }
}
