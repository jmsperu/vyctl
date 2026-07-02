<?php

namespace App\Services;

use App\Models\CrowdSecDecision;
use App\Models\Node;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class CrowdSecService
{
    private const DEFAULT_PORT = 8080;
    private const API_VERSION = 'v1';

    /**
     * Build the CrowdSec LAPI base URL for a node.
     */
    private function baseUrl(Node $node): string
    {
        return "http://{$node->host}:" . self::DEFAULT_PORT . '/' . self::API_VERSION;
    }

    /**
     * Get active decisions from CrowdSec LAPI.
     */
    public function fetchDecisions(Node $node): array
    {
        try {
            $response = Http::timeout(15)
                ->withHeaders([
                    'User-Agent' => 'VyCtl/1.0',
                ])
                ->get($this->baseUrl($node) . '/decisions');

            if (!$response->successful()) {
                Log::debug("CrowdSec API error on {$node->name}: HTTP {$response->status()}");
                return [];
            }

            return $response->json() ?? [];
        } catch (\Exception $e) {
            Log::debug("CrowdSec not available on {$node->name}: {$e->getMessage()}");
            return [];
        }
    }

    /**
     * Get CrowdSec alerts from LAPI.
     */
    public function fetchAlerts(Node $node): array
    {
        try {
            $response = Http::timeout(15)
                ->withHeaders([
                    'User-Agent' => 'VyCtl/1.0',
                ])
                ->get($this->baseUrl($node) . '/alerts');

            if (!$response->successful()) {
                return [];
            }

            return $response->json() ?? [];
        } catch (\Exception $e) {
            Log::debug("CrowdSec alerts not available on {$node->name}: {$e->getMessage()}");
            return [];
        }
    }

    /**
     * Get CrowdSec metrics from LAPI.
     */
    public function fetchMetrics(Node $node): array
    {
        try {
            $response = Http::timeout(15)
                ->withHeaders([
                    'User-Agent' => 'VyCtl/1.0',
                ])
                ->get($this->baseUrl($node) . '/metrics');

            if (!$response->successful()) {
                return [];
            }

            return $response->json() ?? [];
        } catch (\Exception $e) {
            Log::debug("CrowdSec metrics not available on {$node->name}: {$e->getMessage()}");
            return [];
        }
    }

    /**
     * Sync decisions from CrowdSec LAPI into the database.
     */
    public function syncDecisions(Node $node): int
    {
        $decisions = $this->fetchDecisions($node);

        if (empty($decisions)) {
            return 0;
        }

        // Mark existing active decisions for this node as potentially stale
        $existingIds = CrowdSecDecision::forNode($node->id)
            ->active()
            ->pluck('decision_id')
            ->toArray();

        $seenIds = [];
        $imported = 0;

        foreach ($decisions as $decision) {
            $decisionId = (string) ($decision['id'] ?? '');
            $seenIds[] = $decisionId;

            $existing = CrowdSecDecision::where('node_id', $node->id)
                ->where('decision_id', $decisionId)
                ->first();

            if ($existing) {
                // Update expiry if changed
                $existing->update([
                    'expires_at' => isset($decision['duration'])
                        ? $this->parseDuration($decision['duration'])
                        : $existing->expires_at,
                    'is_active' => true,
                ]);
                continue;
            }

            CrowdSecDecision::create([
                'node_id' => $node->id,
                'decision_id' => $decisionId,
                'origin' => $decision['origin'] ?? null,
                'type' => $decision['type'] ?? 'ban',
                'scope' => $decision['scope'] ?? 'Ip',
                'value' => $decision['value'] ?? null,
                'reason' => $decision['scenario'] ?? null,
                'country' => null,
                'as_name' => null,
                'started_at' => isset($decision['created_at'])
                    ? Carbon::parse($decision['created_at'])
                    : now(),
                'expires_at' => isset($decision['duration'])
                    ? $this->parseDuration($decision['duration'])
                    : null,
                'is_active' => true,
                'raw' => $decision,
            ]);

            $imported++;
        }

        // Deactivate decisions no longer present in LAPI
        if (!empty($seenIds)) {
            CrowdSecDecision::where('node_id', $node->id)
                ->where('is_active', true)
                ->whereNotIn('decision_id', $seenIds)
                ->update(['is_active' => false]);
        }

        return $imported;
    }

    /**
     * Parse CrowdSec duration string (e.g., "4h", "24h", "168h") into a datetime.
     */
    private function parseDuration(string $duration): Carbon
    {
        if (preg_match('/^(\d+)h$/', $duration, $m)) {
            return now()->addHours((int) $m[1]);
        }
        if (preg_match('/^(\d+)m$/', $duration, $m)) {
            return now()->addMinutes((int) $m[1]);
        }
        if (preg_match('/^(\d+)s$/', $duration, $m)) {
            return now()->addSeconds((int) $m[1]);
        }
        // Try ISO 8601 duration
        try {
            return now()->add(new \DateInterval($duration));
        } catch (\Exception) {
            return now()->addHours(4); // default
        }
    }

    /**
     * Get decision statistics for a node.
     */
    public function getStats(int $nodeId): array
    {
        $activeBans = CrowdSecDecision::forNode($nodeId)->active()->count();

        $topBannedIps = CrowdSecDecision::forNode($nodeId)
            ->active()
            ->whereNotNull('value')
            ->selectRaw('value, COUNT(*) as count')
            ->groupBy('value')
            ->orderByDesc('count')
            ->limit(10)
            ->pluck('count', 'value')
            ->toArray();

        $byReason = CrowdSecDecision::forNode($nodeId)
            ->active()
            ->whereNotNull('reason')
            ->selectRaw('reason, COUNT(*) as count')
            ->groupBy('reason')
            ->orderByDesc('count')
            ->limit(10)
            ->pluck('count', 'reason')
            ->toArray();

        $byOrigin = CrowdSecDecision::forNode($nodeId)
            ->active()
            ->selectRaw("COALESCE(origin, 'unknown') as origin, COUNT(*) as count")
            ->groupBy('origin')
            ->pluck('count', 'origin')
            ->toArray();

        $byType = CrowdSecDecision::forNode($nodeId)
            ->active()
            ->selectRaw("COALESCE(type, 'ban') as type, COUNT(*) as count")
            ->groupBy('type')
            ->pluck('count', 'type')
            ->toArray();

        // Recent decisions timeline (last 7 days, daily)
        $timeline = CrowdSecDecision::forNode($nodeId)
            ->where('started_at', '>=', now()->subDays(7))
            ->selectRaw("DATE_TRUNC('day', started_at) as day, COUNT(*) as count")
            ->groupBy('day')
            ->orderBy('day')
            ->get()
            ->map(fn ($row) => [
                'day' => Carbon::parse($row->day)->format('M d'),
                'count' => $row->count,
            ])
            ->toArray();

        return [
            'active_bans' => $activeBans,
            'top_banned_ips' => $topBannedIps,
            'by_reason' => $byReason,
            'by_origin' => $byOrigin,
            'by_type' => $byType,
            'timeline' => $timeline,
        ];
    }

    /**
     * Get active decisions for display.
     */
    public function getActiveDecisions(int $nodeId, int $limit = 50): array
    {
        return CrowdSecDecision::forNode($nodeId)
            ->active()
            ->orderByDesc('started_at')
            ->limit($limit)
            ->get()
            ->map(fn ($d) => [
                'id' => $d->id,
                'decision_id' => $d->decision_id,
                'origin' => $d->origin,
                'type' => $d->type,
                'scope' => $d->scope,
                'value' => $d->value,
                'reason' => $d->reason,
                'country' => $d->country,
                'as_name' => $d->as_name,
                'started_at' => $d->started_at?->toIso8601String(),
                'started_ago' => $d->started_at?->diffForHumans(),
                'expires_at' => $d->expires_at?->toIso8601String(),
                'expires_in' => $d->expires_at?->diffForHumans(),
            ])
            ->toArray();
    }
}
