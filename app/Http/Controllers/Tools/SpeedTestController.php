<?php

namespace App\Http\Controllers\Tools;

use App\Http\Controllers\Controller;
use App\Models\Node;
use Illuminate\Http\Request;
use Inertia\Inertia;

class SpeedTestController extends Controller
{
    public function index()
    {
        return Inertia::render('Tools/SpeedTest');
    }

    public function run(Request $request)
    {
        $request->validate([
            'node_id' => 'required|exists:nodes,id',
        ]);

        $node = Node::findOrFail($request->node_id);

        $client = $node->makeClient(60);

        $results = [
            'download_mbps' => null,
            'upload_mbps' => null,
            'latency_ms' => null,
            'timestamp' => now()->toISOString(),
            'node_name' => $node->name,
        ];

        // Measure latency via traceroute API (VyOS 2026 has /traceroute but no /ping)
        try {
            $trResult = $client->traceroute('8.8.8.8');
            $trRaw = $trResult['data'] ?? '';

            // VyOS returns mtr JSON as a string
            if (is_string($trRaw)) {
                $trData = json_decode(str_replace("'", '"', $trRaw), true);
            } else {
                $trData = $trRaw;
            }

            // Extract latency from the last hop (destination)
            $hubs = $trData['report']['hubs'] ?? [];
            if (!empty($hubs)) {
                $lastHop = end($hubs);
                $results['latency_ms'] = round((float) ($lastHop['Avg'] ?? $lastHop['Last'] ?? 0), 2);
            }
        } catch (\Exception $e) {
            $results['latency_error'] = $e->getMessage();
        }

        // Run speed test via SSH (VyOS API doesn't support arbitrary commands)
        try {
            $ssh = new \phpseclib3\Net\SSH2($node->host, 22);
            $ssh->setTimeout(30);

            $sshPassword = $node->notes ?: 'vyos';
            if (!$ssh->login('vyos', $sshPassword)) {
                throw new \Exception('SSH authentication failed');
            }

            // Run iperf3 with JSON output, falling back to curl — all in one command
            $output = $ssh->exec(
                'if command -v iperf3 >/dev/null 2>&1; then '
                . 'iperf3 -c bouygues.iperf.fr -t 5 -J 2>&1; '
                . 'else '
                . 'echo "CURL_FALLBACK"; '
                . 'curl -o /dev/null -s -w "DL:%{speed_download}" http://speed.cloudflare.com/__down?bytes=10000000 2>&1; '
                . 'fi'
            );

            $ssh->disconnect();

            if (str_contains($output, 'CURL_FALLBACK')) {
                // Parse curl output
                if (preg_match('/DL:([\d.]+)/', $output, $m)) {
                    $speedBps = (float) $m[1];
                    if ($speedBps > 0) {
                        $results['download_mbps'] = round(($speedBps * 8) / 1_000_000, 2);
                    }
                }
            } else {
                // Parse iperf3 JSON
                $iperfData = json_decode($output, true);
                if ($iperfData && isset($iperfData['end'])) {
                    $sent = $iperfData['end']['sum_sent'] ?? [];
                    $recv = $iperfData['end']['sum_received'] ?? [];

                    if (!empty($sent['bits_per_second'])) {
                        $results['upload_mbps'] = round($sent['bits_per_second'] / 1_000_000, 2);
                    }
                    if (!empty($recv['bits_per_second'])) {
                        $results['download_mbps'] = round($recv['bits_per_second'] / 1_000_000, 2);
                    }
                } elseif ($iperfData && isset($iperfData['error'])) {
                    $results['download_error'] = 'iperf3: ' . $iperfData['error'];
                } else {
                    $results['download_error'] = 'Could not parse iperf3 output';
                }
            }
        } catch (\Exception $e) {
            $results['download_error'] = 'Speed test via SSH failed: ' . $e->getMessage();
        }

        return response()->json($results);
    }
}
