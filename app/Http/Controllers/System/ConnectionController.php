<?php

namespace App\Http\Controllers\System;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Concerns\InteractsWithVyos;
use Illuminate\Http\Request;
use Inertia\Inertia;

class ConnectionController extends Controller
{
    use InteractsWithVyos;

    public function index()
    {
        $node = $this->getActiveNode();

        if (!$node) {
            return redirect()->route('nodes.create')
                ->with('error', 'Please add a VyOS node first.');
        }

        return Inertia::render('System/Connections', [
            'node' => $node->only('id', 'name', 'host'),
        ]);
    }

    public function refresh(Request $request)
    {
        $node = $this->getActiveNode();

        if (!$node) {
            return response()->json(['error' => 'No active node'], 400);
        }

        $client = $this->makeClient($node);
        $connections = [];
        $error = null;

        try {
            $result = $client->show(['conntrack', 'table', 'ipv4']);
            $raw = $result['data'] ?? '';

            if (is_string($raw)) {
                $connections = $this->parseConntrackTable($raw);
            }
        } catch (\Exception $e) {
            $error = $e->getMessage();
        }

        // Compute stats
        $total = count($connections);
        $byProtocol = [];
        $byState = [];

        foreach ($connections as $conn) {
            $proto = $conn['protocol'] ?? 'OTHER';
            $byProtocol[$proto] = ($byProtocol[$proto] ?? 0) + 1;

            $state = $conn['state'] ?? 'NONE';
            $byState[$state] = ($byState[$state] ?? 0) + 1;
        }

        return response()->json([
            'connections' => $connections,
            'stats' => [
                'total' => $total,
                'by_protocol' => $byProtocol,
                'by_state' => $byState,
            ],
            'error' => $error,
        ]);
    }

    /**
     * Parse VyOS "show conntrack table ipv4" output.
     *
     * VyOS format (table with columns):
     * Id          Original src           Original dst          Reply src             Reply dst              Protocol    State        Timeout    Mark    Zone
     * ----------  ---------------------  --------------------  --------------------  ---------------------  ----------  -----------  ---------  ------  ------
     * 4016782633  172.17.4.2:38511       198.51.100.3:10051   198.51.100.3:10051   192.0.2.155:38511    tcp         TIME_WAIT    78         0
     */
    private function parseConntrackTable(string $raw): array
    {
        $connections = [];
        $lines = explode("\n", trim($raw));

        foreach ($lines as $line) {
            $line = trim($line);
            if (empty($line)) continue;

            // Skip header and separator lines
            if (str_starts_with($line, 'Id') || str_starts_with($line, '---')) {
                continue;
            }

            // Split by 2+ whitespace to get columns
            $cols = preg_split('/\s{2,}/', $line);
            if (count($cols) < 7) continue;

            // Columns: Id, Original src, Original dst, Reply src, Reply dst, Protocol, State, Timeout, Mark, Zone
            $origSrc = $cols[1] ?? '';
            $origDst = $cols[2] ?? '';
            $replySrc = $cols[3] ?? '';
            $replyDst = $cols[4] ?? '';
            $protocol = strtoupper($cols[5] ?? '');
            $state = $cols[6] ?? '';
            $timeout = (int) ($cols[7] ?? 0);

            // Parse ip:port from "172.17.4.2:38511"
            [$src, $sport] = $this->splitIpPort($origSrc);
            [$dst, $dport] = $this->splitIpPort($origDst);
            [$rSrc, $rSport] = $this->splitIpPort($replySrc);
            [$rDst, $rDport] = $this->splitIpPort($replyDst);

            $connections[] = [
                'protocol' => $protocol,
                'timeout' => $timeout,
                'state' => $state,
                'src' => $src,
                'dst' => $dst,
                'sport' => $sport,
                'dport' => $dport,
                'reply_src' => $rSrc,
                'reply_dst' => $rDst,
                'reply_sport' => $rSport,
                'reply_dport' => $rDport,
            ];
        }

        return $connections;
    }

    private function splitIpPort(string $value): array
    {
        // Handle "ip:port" or just "ip"
        if (preg_match('/^(.+):(\d+)$/', $value, $m)) {
            return [$m[1], $m[2]];
        }
        return [$value, ''];
    }
}
