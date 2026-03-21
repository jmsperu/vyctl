<?php

namespace App\Http\Controllers\Services;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Concerns\InteractsWithVyos;
use Illuminate\Http\Request;
use Inertia\Inertia;

class DhcpLeaseController extends Controller
{
    use InteractsWithVyos;

    public function index()
    {
        $node = $this->getActiveNode();

        if (!$node) {
            return redirect()->route('nodes.create')
                ->with('error', 'Please add a VyOS node first.');
        }

        return Inertia::render('Services/DhcpLeases', [
            'node' => $node->only('id', 'name', 'host'),
        ]);
    }

    public function refresh()
    {
        $node = $this->getActiveNode();

        if (!$node) {
            return response()->json(['error' => 'No active node'], 404);
        }

        $client = $this->makeClient($node);

        try {
            $result = $client->show(['dhcp', 'server', 'leases']);
            $leases = $this->parseDhcpLeases($result['data'] ?? '');

            return response()->json($leases);
        } catch (\Exception $e) {
            return response()->json(['error' => $e->getMessage()], 500);
        }
    }

    /**
     * Parse DHCP lease output into structured data.
     *
     * VyOS format:
     * IP Address    MAC Address        Hostname    Pool    Start               End                 Remaining    State
     * -----------   -----------------  --------    ----    -----               ---                 ---------    -----
     * 192.168.1.10  aa:bb:cc:dd:ee:ff  client1     LAN     2024/01/01 00:00    2024/01/02 00:00    23:59:59     active
     */
    protected function parseDhcpLeases(string $output): array
    {
        if (empty($output)) {
            return [];
        }

        $lines = explode("\n", trim($output));
        $leases = [];

        // Find the header line to determine column positions
        $headerLine = null;
        $headerIndex = null;
        foreach ($lines as $idx => $line) {
            if (preg_match('/^\s*IP\s+address/i', $line) || preg_match('/^\s*IP Address/i', $line)) {
                $headerLine = $line;
                $headerIndex = $idx;
                break;
            }
        }

        if ($headerLine === null) {
            // Try a simple whitespace-delimited parse for all lines
            foreach ($lines as $line) {
                $trimmed = trim($line);
                if (empty($trimmed) || preg_match('/^-{3,}/', $trimmed) || preg_match('/^IP\s/i', $trimmed)) {
                    continue;
                }

                $parts = preg_split('/\s{2,}/', $trimmed);
                if (count($parts) >= 4) {
                    $leases[] = [
                        'ip' => $parts[0] ?? '',
                        'mac' => $parts[1] ?? '',
                        'hostname' => $parts[2] ?? '',
                        'pool' => $parts[3] ?? '',
                        'start' => $parts[4] ?? '',
                        'end' => $parts[5] ?? '',
                        'remaining' => $parts[6] ?? '',
                        'state' => $parts[7] ?? 'active',
                    ];
                }
            }
            return $leases;
        }

        // Parse data lines after header (skip separator line)
        for ($i = $headerIndex + 1; $i < count($lines); $i++) {
            $trimmed = trim($lines[$i]);
            if (empty($trimmed) || preg_match('/^-{3,}/', $trimmed)) {
                continue;
            }

            $parts = preg_split('/\s{2,}/', $trimmed);
            if (count($parts) >= 4) {
                $leases[] = [
                    'ip' => $parts[0] ?? '',
                    'mac' => $parts[1] ?? '',
                    'hostname' => $parts[2] ?? '',
                    'pool' => $parts[3] ?? '',
                    'start' => $parts[4] ?? '',
                    'end' => $parts[5] ?? '',
                    'remaining' => $parts[6] ?? '',
                    'state' => $parts[7] ?? 'active',
                ];
            }
        }

        return $leases;
    }
}
