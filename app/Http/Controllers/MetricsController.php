<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\InteractsWithVyos;
use App\Models\NodeMetric;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class MetricsController extends Controller
{
    use InteractsWithVyos;

    /**
     * Return interface RX/TX time series as rate (bytes/sec) for charting.
     */
    public function interfaceHistory(Request $request): JsonResponse
    {
        $request->validate([
            'node_id' => 'required|integer|exists:nodes,id',
            'interface' => 'required|string',
            'period' => 'required|in:1h,6h,24h,7d,30d',
        ]);

        $nodeId = $request->input('node_id');
        $interface = $request->input('interface');
        $period = $request->input('period');

        [$from, $groupSeconds, $dateFormat] = $this->periodParams($period);

        $rxRaw = NodeMetric::where('node_id', $nodeId)
            ->forType('interface_rx')
            ->forKey($interface)
            ->between($from, now())
            ->orderBy('recorded_at')
            ->get(['value', 'recorded_at']);

        $txRaw = NodeMetric::where('node_id', $nodeId)
            ->forType('interface_tx')
            ->forKey($interface)
            ->between($from, now())
            ->orderBy('recorded_at')
            ->get(['value', 'recorded_at']);

        // Calculate rates (bytes/sec) from cumulative counter differences
        $rxRates = $this->calculateRates($rxRaw, $groupSeconds);
        $txRates = $this->calculateRates($txRaw, $groupSeconds);

        // Merge timelines
        $allTimes = collect(array_merge(array_keys($rxRates), array_keys($txRates)))->unique()->sort()->values();

        $labels = [];
        $rxData = [];
        $txData = [];

        foreach ($allTimes as $time) {
            $labels[] = date($dateFormat, $time);
            $rxData[] = round($rxRates[$time] ?? 0, 2);
            $txData[] = round($txRates[$time] ?? 0, 2);
        }

        // Summary stats (in bits/sec)
        $rxBits = array_map(fn($v) => $v * 8, $rxData);
        $txBits = array_map(fn($v) => $v * 8, $txData);

        return response()->json([
            'labels' => $labels,
            'datasets' => [
                ['label' => 'RX', 'data' => $rxData],
                ['label' => 'TX', 'data' => $txData],
            ],
            'summary' => [
                'peak_rx' => !empty($rxBits) ? max($rxBits) : 0,
                'peak_tx' => !empty($txBits) ? max($txBits) : 0,
                'avg_rx' => !empty($rxBits) ? array_sum($rxBits) / count($rxBits) : 0,
                'avg_tx' => !empty($txBits) ? array_sum($txBits) / count($txBits) : 0,
                'total_rx' => $rxRaw->count() >= 2 ? max(0, $rxRaw->last()->value - $rxRaw->first()->value) : 0,
                'total_tx' => $txRaw->count() >= 2 ? max(0, $txRaw->last()->value - $txRaw->first()->value) : 0,
            ],
        ]);
    }

    /**
     * Return CPU/memory/disk time series for a node.
     */
    public function systemHistory(Request $request): JsonResponse
    {
        $request->validate([
            'node_id' => 'required|integer|exists:nodes,id',
            'period' => 'required|in:1h,6h,24h,7d,30d',
        ]);

        $nodeId = $request->input('node_id');
        $period = $request->input('period');

        [$from, $groupSeconds, $dateFormat] = $this->periodParams($period);

        $cpuData = $this->groupedAverage($nodeId, 'cpu', null, $from, $groupSeconds, $dateFormat);
        $memoryData = $this->groupedAverage($nodeId, 'memory', null, $from, $groupSeconds, $dateFormat);
        $diskData = $this->groupedAverage($nodeId, 'disk', null, $from, $groupSeconds, $dateFormat);

        // Merge all timelines
        $allTimes = collect(array_merge(
            array_keys($cpuData),
            array_keys($memoryData),
            array_keys($diskData)
        ))->unique()->sort()->values();

        $labels = [];
        $cpu = [];
        $memory = [];
        $disk = [];

        foreach ($allTimes as $time) {
            $labels[] = date($dateFormat, $time);
            $cpu[] = round($cpuData[$time] ?? 0, 1);
            $memory[] = round($memoryData[$time] ?? 0, 1);
            $disk[] = round($diskData[$time] ?? 0, 1);
        }

        return response()->json([
            'labels' => $labels,
            'cpu' => $cpu,
            'memory' => $memory,
            'disk' => $disk,
        ]);
    }

    /**
     * Return period parameters: [Carbon from, group interval seconds, date format].
     */
    private function periodParams(string $period): array
    {
        return match ($period) {
            '1h'  => [now()->subHour(), 60, 'H:i'],
            '6h'  => [now()->subHours(6), 300, 'H:i'],
            '24h' => [now()->subDay(), 900, 'H:i'],
            '7d'  => [now()->subDays(7), 3600, 'M d H:i'],
            '30d' => [now()->subDays(30), 21600, 'M d'],
        };
    }

    /**
     * Calculate rates (delta/sec) from cumulative counter readings.
     * Returns [bucket_timestamp => rate_bytes_per_sec].
     */
    private function calculateRates($readings, int $groupSeconds): array
    {
        if ($readings->count() < 2) {
            return [];
        }

        $rates = [];

        for ($i = 1; $i < $readings->count(); $i++) {
            $prev = $readings[$i - 1];
            $curr = $readings[$i];

            $elapsed = $curr->recorded_at->diffInSeconds($prev->recorded_at);
            if ($elapsed <= 0) continue;

            $delta = $curr->value - $prev->value;
            // Handle counter reset (wrap-around)
            if ($delta < 0) $delta = 0;

            $rate = $delta / $elapsed;
            $bucket = (int) floor($curr->recorded_at->timestamp / $groupSeconds) * $groupSeconds;

            if (!isset($rates[$bucket])) {
                $rates[$bucket] = ['sum' => 0, 'count' => 0];
            }
            $rates[$bucket]['sum'] += $rate;
            $rates[$bucket]['count']++;
        }

        // Average rates per bucket
        $result = [];
        foreach ($rates as $bucket => $data) {
            $result[$bucket] = $data['count'] > 0 ? $data['sum'] / $data['count'] : 0;
        }

        return $result;
    }

    /**
     * Get grouped average values for a gauge metric (CPU, memory, disk).
     * Returns [bucket_timestamp => avg_value].
     */
    private function groupedAverage(int $nodeId, string $type, ?string $key, $from, int $groupSeconds, string $dateFormat): array
    {
        $query = NodeMetric::where('node_id', $nodeId)
            ->forType($type)
            ->between($from, now())
            ->orderBy('recorded_at');

        if ($key !== null) {
            $query->forKey($key);
        }

        $readings = $query->get(['value', 'recorded_at']);

        $buckets = [];
        foreach ($readings as $r) {
            $bucket = (int) floor($r->recorded_at->timestamp / $groupSeconds) * $groupSeconds;
            if (!isset($buckets[$bucket])) {
                $buckets[$bucket] = ['sum' => 0, 'count' => 0];
            }
            $buckets[$bucket]['sum'] += $r->value;
            $buckets[$bucket]['count']++;
        }

        $result = [];
        foreach ($buckets as $bucket => $data) {
            $result[$bucket] = $data['count'] > 0 ? $data['sum'] / $data['count'] : 0;
        }

        return $result;
    }
}
