<?php

namespace App\Http\Controllers\Routing;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Concerns\InteractsWithVyos;
use Illuminate\Http\Request;
use Inertia\Inertia;

class BgpRouteController extends Controller
{
    use InteractsWithVyos;

    public function index()
    {
        $node = $this->getActiveNode();

        if (!$node) {
            return redirect()->route('nodes.create')
                ->with('error', 'Please add a VyOS node first.');
        }

        $client = $this->makeClient($node);
        $neighbors = [];

        try {
            $summary = $client->show(['ip', 'bgp', 'summary']);
            $summaryText = $summary['data'] ?? null;
            if ($summaryText) {
                $neighbors = $this->parseNeighborsFromSummary($summaryText);
            }
        } catch (\Exception $e) {
            // BGP may not be running
        }

        return Inertia::render('Routing/Bgp/Routes', [
            'node' => $node->only('id', 'name', 'host'),
            'neighbors' => $neighbors,
        ]);
    }

    public function routes(Request $request)
    {
        $node = $this->getActiveNode();

        if (!$node) {
            return response()->json(['error' => 'No active node'], 400);
        }

        $client = $this->makeClient($node);
        $neighbor = $request->query('neighbor');
        $type = $request->query('type', 'all');
        $routes = [];
        $error = null;

        try {
            if ($neighbor && $type === 'received') {
                $result = $client->show(['ip', 'bgp', 'neighbors', $neighbor, 'received-routes']);
                $routes = $this->parseBgpTable($result['data'] ?? '');
            } elseif ($neighbor && $type === 'advertised') {
                $result = $client->show(['ip', 'bgp', 'neighbors', $neighbor, 'advertised-routes']);
                $routes = $this->parseBgpTable($result['data'] ?? '');
            } else {
                $result = $client->show(['ip', 'bgp']);
                $routes = $this->parseBgpTable($result['data'] ?? '');
            }
        } catch (\Exception $e) {
            $error = $e->getMessage();
        }

        $totalRoutes = count($routes);
        $bestRoutes = count(array_filter($routes, fn($r) => $r['best']));
        $uniquePrefixes = count(array_unique(array_column($routes, 'prefix')));

        return response()->json([
            'routes' => $routes,
            'stats' => [
                'total' => $totalRoutes,
                'best' => $bestRoutes,
                'prefixes' => $uniquePrefixes,
            ],
            'error' => $error,
        ]);
    }

    private function parseBgpTable(string $output): array
    {
        if (empty(trim($output))) {
            return [];
        }

        $routes = [];
        $lines = explode("\n", $output);
        $inTable = false;
        $currentPrefix = null;

        foreach ($lines as $line) {
            // Skip empty lines
            if (trim($line) === '') {
                continue;
            }

            // Detect the header line that precedes route entries
            if (preg_match('/^\s*Network\s+Next\s*Hop/i', $line)) {
                $inTable = true;
                continue;
            }

            // Skip informational lines before table
            if (!$inTable) {
                continue;
            }

            // Stop at summary lines like "Displayed ..." or "Total number ..."
            if (preg_match('/^(Displayed|Total number)/i', trim($line))) {
                break;
            }

            // Parse route line
            // Format: status_codes network next_hop metric locprf weight path
            // Status codes are in columns 0-2 (e.g., "*>", "*=", "* ")
            // Network may be blank for continuation lines (same prefix, different path)
            $route = $this->parseRouteLine($line, $currentPrefix);
            if ($route) {
                $currentPrefix = $route['prefix'];
                $routes[] = $route;
            }
        }

        return $routes;
    }

    private function parseRouteLine(string $line, ?string $lastPrefix): ?array
    {
        // BGP table lines typically look like:
        // *> 198.51.100.0/24 0.0.0.0                  0         32768 i
        // *>i10.0.0.0/8        192.168.1.1         0    100      0 65001 65002 i
        // *                    192.168.1.2         0    100      0 65001 65003 i

        // Minimum length check
        if (strlen($line) < 20) {
            return null;
        }

        // Extract status codes (first 3 chars typically)
        $statusPart = substr($line, 0, 4);
        $statusCodes = trim(preg_replace('/[^*>=sdhi rRS]/', '', $statusPart));

        $best = str_contains($statusPart, '>');

        // Remove leading status chars and parse the rest
        $rest = substr($line, 1); // skip first char which is usually * or space

        // Try to match the route pattern
        // The line after status may start with > or = or space, then network or spaces
        $rest = preg_replace('/^[>=\s]{0,3}/', '', $rest);

        // Try to extract prefix (CIDR notation)
        $prefix = null;
        if (preg_match('/^(\d{1,3}\.\d{1,3}\.\d{1,3}\.\d{1,3}\/\d{1,2})/', $rest, $m)) {
            $prefix = $m[1];
            $rest = substr($rest, strlen($prefix));
        } elseif (preg_match('/^(0\.0\.0\.0\/0)/', $rest, $m)) {
            $prefix = $m[1];
            $rest = substr($rest, strlen($prefix));
        } else {
            // Continuation line - no prefix, reuse last one
            $prefix = $lastPrefix;
        }

        if (!$prefix) {
            return null;
        }

        // Now parse: next_hop metric locprf weight path
        $rest = trim($rest);
        $parts = preg_split('/\s+/', $rest);

        if (count($parts) < 2) {
            return null;
        }

        $nextHop = $parts[0] ?? '';
        // Validate next hop looks like an IP
        if (!preg_match('/^\d{1,3}\.\d{1,3}\.\d{1,3}\.\d{1,3}$/', $nextHop)) {
            return null;
        }

        // Remaining parts: metric locprf weight path... origin
        // These are positional but some may be blank in the raw output
        // In the split output they appear sequentially
        $remaining = array_slice($parts, 1);

        // Origin is always the last element: i, e, or ?
        $origin = '';
        $asPath = '';
        $metric = '';
        $localPref = '';
        $weight = '';

        if (!empty($remaining)) {
            $last = end($remaining);
            if (in_array($last, ['i', 'e', '?'])) {
                $origin = $last;
                array_pop($remaining);
            }
        }

        // First up to 3 numeric values are metric, locprf, weight
        // Then the rest is AS path
        $numericCount = 0;
        $numericValues = [];
        $asNumbers = [];

        foreach ($remaining as $part) {
            if ($numericCount < 3 && is_numeric($part) && empty($asNumbers)) {
                $numericValues[] = $part;
                $numericCount++;
            } else {
                // Once we hit AS path numbers, everything else is AS path
                $asNumbers[] = $part;
            }
        }

        // Assign numeric values based on count
        // FRR output: metric locprf weight
        // Sometimes metric is missing (shown as spaces), sometimes locprf is missing
        if (count($numericValues) >= 3) {
            $metric = $numericValues[0];
            $localPref = $numericValues[1];
            $weight = $numericValues[2];
        } elseif (count($numericValues) === 2) {
            // Could be metric+weight or locprf+weight
            $metric = $numericValues[0];
            $weight = $numericValues[1];
        } elseif (count($numericValues) === 1) {
            $weight = $numericValues[0];
        }

        $asPath = implode(' ', $asNumbers);

        return [
            'prefix' => $prefix,
            'next_hop' => $nextHop,
            'metric' => $metric,
            'local_pref' => $localPref,
            'weight' => $weight,
            'as_path' => $asPath,
            'origin' => $origin,
            'status_codes' => $statusCodes,
            'best' => $best,
        ];
    }

    private function parseNeighborsFromSummary(string $summary): array
    {
        $neighbors = [];
        $lines = explode("\n", $summary);
        $inTable = false;

        foreach ($lines as $line) {
            $line = trim($line);

            if (str_starts_with($line, 'Neighbor')) {
                $inTable = true;
                continue;
            }

            if (!$inTable || empty($line)) {
                continue;
            }

            $parts = preg_split('/\s+/', $line);
            if (count($parts) >= 10) {
                $ip = $parts[0];
                $as = $parts[2];
                $stateOrPfx = $parts[9];

                $state = is_numeric($stateOrPfx) ? 'Established' : $stateOrPfx;

                $neighbors[] = [
                    'ip' => $ip,
                    'as' => $as,
                    'state' => $state,
                ];
            }
        }

        return $neighbors;
    }
}
