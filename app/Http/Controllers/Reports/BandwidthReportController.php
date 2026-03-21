<?php

namespace App\Http\Controllers\Reports;

use App\Http\Controllers\Controller;
use App\Models\Node;
use App\Models\NodeMetric;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\StreamedResponse;

class BandwidthReportController extends Controller
{
    public function index()
    {
        $nodes = Node::select('id', 'name')->orderBy('name')->get();

        return Inertia::render('Reports/BandwidthReport', [
            'nodes' => $nodes,
        ]);
    }

    public function generate(Request $request)
    {
        $request->validate([
            'node_id' => 'required|integer|exists:nodes,id',
            'interface' => 'required|string|max:100',
            'period' => 'required|in:day,week,month',
        ]);

        $nodeId = $request->input('node_id');
        $interface = $request->input('interface');
        $period = $request->input('period');

        $now = now();
        $from = match ($period) {
            'day' => $now->copy()->subDay(),
            'week' => $now->copy()->subWeek(),
            'month' => $now->copy()->subMonth(),
        };

        // Fetch RX metrics
        $rxMetrics = NodeMetric::where('node_id', $nodeId)
            ->where('metric_type', 'interface_rx')
            ->where('metric_key', $interface)
            ->whereBetween('recorded_at', [$from, $now])
            ->orderBy('recorded_at')
            ->get();

        // Fetch TX metrics
        $txMetrics = NodeMetric::where('node_id', $nodeId)
            ->where('metric_type', 'interface_tx')
            ->where('metric_key', $interface)
            ->whereBetween('recorded_at', [$from, $now])
            ->orderBy('recorded_at')
            ->get();

        // Build 5-minute interval buckets
        $intervalSeconds = 300; // 5 minutes
        $buckets = [];
        $cursor = $from->copy();

        while ($cursor->lt($now)) {
            $bucketKey = $cursor->format('Y-m-d H:i');
            $buckets[$bucketKey] = [
                'time' => $bucketKey,
                'rx_values' => [],
                'tx_values' => [],
            ];
            $cursor->addSeconds($intervalSeconds);
        }

        // Assign metrics to buckets
        foreach ($rxMetrics as $metric) {
            $bucketKey = $metric->recorded_at->copy()->startOfMinute()
                ->subMinutes($metric->recorded_at->minute % 5)
                ->format('Y-m-d H:i');

            if (isset($buckets[$bucketKey])) {
                $buckets[$bucketKey]['rx_values'][] = $metric->value;
            }
        }

        foreach ($txMetrics as $metric) {
            $bucketKey = $metric->recorded_at->copy()->startOfMinute()
                ->subMinutes($metric->recorded_at->minute % 5)
                ->format('Y-m-d H:i');

            if (isset($buckets[$bucketKey])) {
                $buckets[$bucketKey]['tx_values'][] = $metric->value;
            }
        }

        // Calculate averages per bucket
        $timeSeries = [];
        $allRxRates = [];
        $allTxRates = [];

        foreach ($buckets as $bucket) {
            $rxAvg = count($bucket['rx_values']) > 0
                ? array_sum($bucket['rx_values']) / count($bucket['rx_values'])
                : 0;
            $txAvg = count($bucket['tx_values']) > 0
                ? array_sum($bucket['tx_values']) / count($bucket['tx_values'])
                : 0;

            $timeSeries[] = [
                'time' => $bucket['time'],
                'rx' => round($rxAvg, 2),
                'tx' => round($txAvg, 2),
            ];

            if ($rxAvg > 0) $allRxRates[] = $rxAvg;
            if ($txAvg > 0) $allTxRates[] = $txAvg;
        }

        // Calculate 95th percentile
        $rx95 = $this->percentile($allRxRates, 95);
        $tx95 = $this->percentile($allTxRates, 95);
        $combined95 = max($rx95, $tx95);

        // Calculate stats
        $rxPeak = count($allRxRates) > 0 ? max($allRxRates) : 0;
        $txPeak = count($allTxRates) > 0 ? max($allTxRates) : 0;
        $rxAverage = count($allRxRates) > 0 ? array_sum($allRxRates) / count($allRxRates) : 0;
        $txAverage = count($allTxRates) > 0 ? array_sum($allTxRates) / count($allTxRates) : 0;
        $rxMin = count($allRxRates) > 0 ? min($allRxRates) : 0;
        $txMin = count($allTxRates) > 0 ? min($allTxRates) : 0;

        // Total transferred (sum of all averages * interval)
        $rxTotal = array_sum($allRxRates) * $intervalSeconds;
        $txTotal = array_sum($allTxRates) * $intervalSeconds;

        return response()->json([
            'summary' => [
                'percentile_95' => round($combined95, 2),
                'rx_95' => round($rx95, 2),
                'tx_95' => round($tx95, 2),
                'rx_peak' => round($rxPeak, 2),
                'tx_peak' => round($txPeak, 2),
                'rx_average' => round($rxAverage, 2),
                'tx_average' => round($txAverage, 2),
                'rx_min' => round($rxMin, 2),
                'tx_min' => round($txMin, 2),
                'rx_total_bytes' => round($rxTotal),
                'tx_total_bytes' => round($txTotal),
                'period' => $period,
                'from' => $from->format('Y-m-d H:i'),
                'to' => $now->format('Y-m-d H:i'),
                'interface' => $interface,
                'sample_count' => count($allRxRates) + count($allTxRates),
            ],
            'time_series' => $timeSeries,
        ]);
    }

    public function export(Request $request): StreamedResponse
    {
        $data = json_decode($this->generate($request)->getContent(), true);

        $filename = 'bandwidth-report-' . ($data['summary']['interface'] ?? 'all') . '-' . now()->format('Y-m-d') . '.csv';

        return response()->streamDownload(function () use ($data) {
            $handle = fopen('php://output', 'w');

            // Summary
            fputcsv($handle, ['Bandwidth Report']);
            fputcsv($handle, ['Interface', $data['summary']['interface'] ?? '']);
            fputcsv($handle, ['Period', $data['summary']['from'] . ' to ' . $data['summary']['to']]);
            fputcsv($handle, ['95th Percentile (bps)', $data['summary']['percentile_95']]);
            fputcsv($handle, ['RX 95th', $data['summary']['rx_95']]);
            fputcsv($handle, ['TX 95th', $data['summary']['tx_95']]);
            fputcsv($handle, ['RX Peak', $data['summary']['rx_peak']]);
            fputcsv($handle, ['TX Peak', $data['summary']['tx_peak']]);
            fputcsv($handle, ['RX Average', $data['summary']['rx_average']]);
            fputcsv($handle, ['TX Average', $data['summary']['tx_average']]);
            fputcsv($handle, []);

            // Time series
            fputcsv($handle, ['Time', 'RX (bps)', 'TX (bps)']);
            foreach ($data['time_series'] as $row) {
                fputcsv($handle, [$row['time'], $row['rx'], $row['tx']]);
            }

            fclose($handle);
        }, $filename, [
            'Content-Type' => 'text/csv',
        ]);
    }

    private function percentile(array $values, float $percentile): float
    {
        if (empty($values)) {
            return 0;
        }

        sort($values);
        $count = count($values);
        $index = ($percentile / 100) * ($count - 1);
        $lower = floor($index);
        $upper = ceil($index);
        $fraction = $index - $lower;

        if ($lower === $upper || $upper >= $count) {
            return $values[(int) $lower];
        }

        return $values[(int) $lower] + $fraction * ($values[(int) $upper] - $values[(int) $lower]);
    }
}
