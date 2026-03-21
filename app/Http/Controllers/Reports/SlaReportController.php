<?php

namespace App\Http\Controllers\Reports;

use App\Http\Controllers\Controller;
use App\Models\Node;
use App\Models\WanEvent;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\StreamedResponse;

class SlaReportController extends Controller
{
    public function index()
    {
        $nodes = Node::select('id', 'name')->orderBy('name')->get();

        return Inertia::render('Reports/SlaReport', [
            'nodes' => $nodes,
        ]);
    }

    public function generate(Request $request)
    {
        $request->validate([
            'node_id' => 'nullable|integer|exists:nodes,id',
            'from' => 'required|date',
            'to' => 'required|date|after_or_equal:from',
        ]);

        $from = Carbon::parse($request->input('from'))->startOfDay();
        $to = Carbon::parse($request->input('to'))->endOfDay();
        $nodeId = $request->input('node_id');

        $query = WanEvent::query()
            ->whereBetween('recorded_at', [$from, $to])
            ->orderBy('recorded_at');

        if ($nodeId) {
            $query->where('node_id', $nodeId);
        }

        $events = $query->with('node:id,name')->get();

        // Group events by node_id + interface
        $grouped = [];
        foreach ($events as $event) {
            $key = "{$event->node_id}:{$event->interface}";
            if (!isset($grouped[$key])) {
                $grouped[$key] = [
                    'node_id' => $event->node_id,
                    'node_name' => $event->node->name ?? 'Unknown',
                    'interface' => $event->interface,
                    'events' => [],
                ];
            }
            $grouped[$key]['events'][] = $event;
        }

        $totalSeconds = $from->diffInSeconds($to);
        $report = [];

        foreach ($grouped as $key => $group) {
            $incidents = [];
            $downtimeSeconds = 0;
            $currentDown = null;

            foreach ($group['events'] as $event) {
                if ($event->event_type === 'down' && $currentDown === null) {
                    $currentDown = $event->recorded_at;
                } elseif ($event->event_type === 'up' && $currentDown !== null) {
                    $downDuration = Carbon::parse($currentDown)->diffInSeconds($event->recorded_at);
                    $downtimeSeconds += $downDuration;
                    $incidents[] = [
                        'start' => Carbon::parse($currentDown)->format('Y-m-d H:i:s'),
                        'end' => $event->recorded_at->format('Y-m-d H:i:s'),
                        'duration_seconds' => $downDuration,
                        'duration_human' => $this->formatDuration($downDuration),
                    ];
                    $currentDown = null;
                }
            }

            // If still down at end of period
            if ($currentDown !== null) {
                $downDuration = Carbon::parse($currentDown)->diffInSeconds($to);
                $downtimeSeconds += $downDuration;
                $incidents[] = [
                    'start' => Carbon::parse($currentDown)->format('Y-m-d H:i:s'),
                    'end' => $to->format('Y-m-d H:i:s'),
                    'duration_seconds' => $downDuration,
                    'duration_human' => $this->formatDuration($downDuration),
                    'ongoing' => true,
                ];
            }

            $uptimeSeconds = $totalSeconds - $downtimeSeconds;
            $uptimePercentage = $totalSeconds > 0 ? round(($uptimeSeconds / $totalSeconds) * 100, 4) : 100;

            $report[] = [
                'node_id' => $group['node_id'],
                'node_name' => $group['node_name'],
                'interface' => $group['interface'],
                'total_seconds' => $totalSeconds,
                'uptime_seconds' => $uptimeSeconds,
                'downtime_seconds' => $downtimeSeconds,
                'uptime_percentage' => $uptimePercentage,
                'downtime_human' => $this->formatDuration($downtimeSeconds),
                'incident_count' => count($incidents),
                'incidents' => $incidents,
            ];
        }

        // Overall summary
        $totalDowntime = array_sum(array_column($report, 'downtime_seconds'));
        $totalIncidents = array_sum(array_column($report, 'incident_count'));
        $overallUptime = $totalSeconds > 0 && count($report) > 0
            ? round((1 - ($totalDowntime / ($totalSeconds * count($report)))) * 100, 4)
            : 100;

        return response()->json([
            'summary' => [
                'overall_uptime' => $overallUptime,
                'total_downtime_seconds' => $totalDowntime,
                'total_downtime_human' => $this->formatDuration($totalDowntime),
                'total_incidents' => $totalIncidents,
                'period_from' => $from->format('Y-m-d'),
                'period_to' => $to->format('Y-m-d'),
            ],
            'interfaces' => $report,
        ]);
    }

    public function export(Request $request): StreamedResponse
    {
        $request->validate([
            'node_id' => 'nullable|integer|exists:nodes,id',
            'from' => 'required|date',
            'to' => 'required|date|after_or_equal:from',
        ]);

        // Reuse the generate logic
        $data = json_decode($this->generate($request)->getContent(), true);

        return response()->streamDownload(function () use ($data) {
            $handle = fopen('php://output', 'w');

            // Header
            fputcsv($handle, [
                'Node',
                'Interface',
                'Uptime %',
                'Downtime',
                'Incidents',
                'Downtime Seconds',
            ]);

            foreach ($data['interfaces'] as $row) {
                fputcsv($handle, [
                    $row['node_name'],
                    $row['interface'],
                    $row['uptime_percentage'] . '%',
                    $row['downtime_human'],
                    $row['incident_count'],
                    $row['downtime_seconds'],
                ]);
            }

            // Summary row
            fputcsv($handle, []);
            fputcsv($handle, [
                'Overall Uptime: ' . $data['summary']['overall_uptime'] . '%',
                'Total Downtime: ' . $data['summary']['total_downtime_human'],
                'Total Incidents: ' . $data['summary']['total_incidents'],
                'Period: ' . $data['summary']['period_from'] . ' to ' . $data['summary']['period_to'],
            ]);

            fclose($handle);
        }, 'sla-report-' . now()->format('Y-m-d') . '.csv', [
            'Content-Type' => 'text/csv',
        ]);
    }

    private function formatDuration(int $seconds): string
    {
        if ($seconds < 60) {
            return "{$seconds}s";
        }
        if ($seconds < 3600) {
            $m = floor($seconds / 60);
            $s = $seconds % 60;
            return "{$m}m {$s}s";
        }

        $h = floor($seconds / 3600);
        $m = floor(($seconds % 3600) / 60);
        return "{$h}h {$m}m";
    }
}
