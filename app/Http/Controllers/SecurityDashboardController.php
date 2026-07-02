<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\InteractsWithVyos;
use App\Models\CrowdSecDecision;
use App\Models\SuricataAlert;
use App\Services\CrowdSecService;
use App\Services\SuricataService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;

class SecurityDashboardController extends Controller
{
    use InteractsWithVyos;

    public function __construct(
        private SuricataService $suricata,
        private CrowdSecService $crowdsec,
    ) {}

    /**
     * Main Security Dashboard page.
     */
    public function index()
    {
        $node = $this->getActiveNode();

        if (!$node) {
            return redirect()->route('dashboard')
                ->with('error', 'No active node selected.');
        }

        $suricataStats = $this->suricata->getStats($node->id);
        $crowdsecStats = $this->crowdsec->getStats($node->id);
        $recentAlerts = $this->suricata->getRecentAlerts($node->id, 25);
        $activeDecisions = $this->crowdsec->getActiveDecisions($node->id, 25);

        // 24h comparison for trend
        $alerts24h = SuricataAlert::forNode($node->id)->recent(24)->count();
        $alertsPrev24h = SuricataAlert::forNode($node->id)
            ->where('alert_timestamp', '>=', now()->subHours(48))
            ->where('alert_timestamp', '<', now()->subHours(24))
            ->count();

        $trend = 'stable';
        if ($alerts24h > $alertsPrev24h * 1.2) {
            $trend = 'up';
        } elseif ($alerts24h < $alertsPrev24h * 0.8) {
            $trend = 'down';
        }

        // Top threat (most frequent signature in 24h)
        $topThreat = SuricataAlert::forNode($node->id)
            ->recent(24)
            ->whereNotNull('signature')
            ->selectRaw('signature, severity, COUNT(*) as count')
            ->groupBy('signature', 'severity')
            ->orderByDesc('count')
            ->first();

        return Inertia::render('Security/Dashboard', [
            'node' => $node->only('id', 'name', 'host'),
            'suricataStats' => $suricataStats,
            'crowdsecStats' => $crowdsecStats,
            'recentAlerts' => $recentAlerts,
            'activeDecisions' => $activeDecisions,
            'overview' => [
                'alerts_24h' => $alerts24h,
                'active_bans' => $crowdsecStats['active_bans'],
                'top_threat' => $topThreat ? [
                    'signature' => $topThreat->signature,
                    'severity' => $topThreat->severity,
                    'count' => $topThreat->count,
                ] : null,
                'trend' => $trend,
            ],
        ]);
    }

    /**
     * Refresh Suricata data from the node (AJAX).
     */
    public function refreshSuricata(): JsonResponse
    {
        $node = $this->getActiveNode();

        if (!$node) {
            return response()->json(['error' => 'No active node'], 404);
        }

        try {
            $imported = $this->suricata->syncAlerts($node);
            $stats = $this->suricata->getStats($node->id);
            $recent = $this->suricata->getRecentAlerts($node->id, 25);

            return response()->json([
                'imported' => $imported,
                'stats' => $stats,
                'recentAlerts' => $recent,
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'error' => 'Failed to fetch Suricata data: ' . $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Refresh CrowdSec data from the node (AJAX).
     */
    public function refreshCrowdsec(): JsonResponse
    {
        $node = $this->getActiveNode();

        if (!$node) {
            return response()->json(['error' => 'No active node'], 404);
        }

        try {
            $imported = $this->crowdsec->syncDecisions($node);
            $stats = $this->crowdsec->getStats($node->id);
            $decisions = $this->crowdsec->getActiveDecisions($node->id, 25);

            return response()->json([
                'imported' => $imported,
                'stats' => $stats,
                'activeDecisions' => $decisions,
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'error' => 'Failed to fetch CrowdSec data: ' . $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Widget data endpoint for the main dashboard.
     */
    public function widget(): JsonResponse
    {
        $node = $this->getActiveNode();

        if (!$node) {
            return response()->json(['error' => 'No active node'], 404);
        }

        $alerts24h = SuricataAlert::forNode($node->id)->recent(24)->count();
        $activeBans = CrowdSecDecision::forNode($node->id)->active()->count();

        $alertsPrev24h = SuricataAlert::forNode($node->id)
            ->where('alert_timestamp', '>=', now()->subHours(48))
            ->where('alert_timestamp', '<', now()->subHours(24))
            ->count();

        $trend = 'stable';
        if ($alerts24h > $alertsPrev24h * 1.2) {
            $trend = 'up';
        } elseif ($alerts24h < $alertsPrev24h * 0.8) {
            $trend = 'down';
        }

        $topThreat = SuricataAlert::forNode($node->id)
            ->recent(24)
            ->whereNotNull('signature')
            ->selectRaw('signature, COUNT(*) as count')
            ->groupBy('signature')
            ->orderByDesc('count')
            ->first();

        return response()->json([
            'alerts_24h' => $alerts24h,
            'active_bans' => $activeBans,
            'top_threat' => $topThreat?->signature ?? 'None',
            'top_threat_count' => $topThreat?->count ?? 0,
            'trend' => $trend,
        ]);
    }
}
