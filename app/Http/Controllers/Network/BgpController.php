<?php

namespace App\Http\Controllers\Network;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Concerns\InteractsWithVyos;
use Illuminate\Http\Request;
use Inertia\Inertia;

class BgpController extends Controller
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
        $bgpConfig = [];
        $bgpSummary = null;
        $error = null;

        try {
            $result = $client->showConfigSafe(['protocols', 'bgp']);
            $bgpConfig = $this->unwrapConfig($result['data'] ?? [], ['protocols', 'bgp']);
        } catch (\Exception $e) {
            $bgpConfig = [];
        }

        try {
            $summary = $client->show(['ip', 'bgp', 'summary']);
            $bgpSummary = $summary['data'] ?? null;
        } catch (\Exception $e) {
            // BGP may not be running
        }

        // Parse neighbors from config + operational status
        $statusMap = $this->parseBgpSummary($bgpSummary);

        $neighbors = [];
        if (isset($bgpConfig['neighbor']) && is_array($bgpConfig['neighbor'])) {
            foreach ($bgpConfig['neighbor'] as $ip => $config) {
                $opStatus = $statusMap[$ip] ?? [];
                $neighbors[] = [
                    'ip' => $ip,
                    'remote_as' => $config['remote-as'] ?? '',
                    'description' => $config['description'] ?? '',
                    'update_source' => $config['update-source'] ?? '',
                    'address_family' => $config['address-family'] ?? [],
                    'route_map' => $this->extractRouteMaps($config),
                    'status' => $opStatus['status'] ?? 'Unknown',
                    'uptime' => $opStatus['uptime'] ?? '',
                    'prefixes_received' => $opStatus['prefixes'] ?? 0,
                    'msg_rcvd' => $opStatus['msg_rcvd'] ?? 0,
                    'msg_sent' => $opStatus['msg_sent'] ?? 0,
                ];
            }
        }

        // Fetch route maps and prefix lists
        $routeMaps = [];
        $prefixLists = [];
        $asPathLists = [];
        try {
            $policyConfig = $client->showConfigSafe(['policy']);
            $policyData = $this->unwrapConfig($policyConfig['data'] ?? [], ['policy']);
            if (isset($policyData['route-map'])) {
                foreach ($policyData['route-map'] as $name => $rmConfig) {
                    $rules = [];
                    if (isset($rmConfig['rule']) && is_array($rmConfig['rule'])) {
                        foreach ($rmConfig['rule'] as $num => $ruleConfig) {
                            $rules[] = [
                                'number' => $num,
                                'action' => $ruleConfig['action'] ?? '',
                                'match' => $ruleConfig['match'] ?? [],
                                'set' => $ruleConfig['set'] ?? [],
                                'description' => $ruleConfig['description'] ?? '',
                            ];
                        }
                    }
                    $routeMaps[] = [
                        'name' => $name,
                        'rules' => $rules,
                    ];
                }
            }
            if (isset($policyData['prefix-list'])) {
                foreach ($policyData['prefix-list'] as $name => $plConfig) {
                    $rules = [];
                    if (isset($plConfig['rule']) && is_array($plConfig['rule'])) {
                        foreach ($plConfig['rule'] as $num => $ruleConfig) {
                            $rules[] = [
                                'number' => $num,
                                'action' => $ruleConfig['action'] ?? '',
                                'prefix' => $ruleConfig['prefix'] ?? '',
                                'ge' => $ruleConfig['ge'] ?? '',
                                'le' => $ruleConfig['le'] ?? '',
                                'description' => $ruleConfig['description'] ?? '',
                            ];
                        }
                    }
                    $prefixLists[] = [
                        'name' => $name,
                        'rules' => $rules,
                    ];
                }
            }
            if (isset($policyData['as-path-list'])) {
                foreach ($policyData['as-path-list'] as $name => $apConfig) {
                    $rules = [];
                    if (isset($apConfig['rule']) && is_array($apConfig['rule'])) {
                        foreach ($apConfig['rule'] as $num => $ruleConfig) {
                            $rules[] = [
                                'number' => $num,
                                'action' => $ruleConfig['action'] ?? '',
                                'regex' => $ruleConfig['regex'] ?? '',
                            ];
                        }
                    }
                    $asPathLists[] = [
                        'name' => $name,
                        'rules' => $rules,
                    ];
                }
            }
        } catch (\Exception) {
        }

        $neighborCount = count($neighbors);
        $establishedCount = count(array_filter($neighbors, fn($n) => $n['status'] === 'Established'));

        return Inertia::render('Network/Bgp', [
            'node' => $node->only('id', 'name', 'host'),
            'config' => [
                'system_as' => $bgpConfig['system-as'] ?? '',
                'router_id' => $bgpConfig['parameters']['router-id'] ?? '',
            ],
            'neighbors' => $neighbors,
            'neighborCount' => $neighborCount,
            'establishedCount' => $establishedCount,
            'bgpSummary' => $bgpSummary,
            'routeMaps' => $routeMaps,
            'prefixLists' => $prefixLists,
            'asPathLists' => $asPathLists,
            'error' => $error,
        ]);
    }

    /**
     * Looking glass: query routes from the router.
     */
    public function lookingGlass(Request $request)
    {
        $node = $this->getActiveNode();

        if (!$node) {
            return response()->json(['error' => 'No active node'], 400);
        }

        $request->validate([
            'query_type' => 'required|string|in:route,summary,neighbors,prefix,aspath,community',
            'query_value' => 'nullable|string|max:255',
            'neighbor' => 'nullable|string|max:255',
            'route_type' => 'nullable|string|in:all,received,advertised',
        ]);

        $client = $this->makeClient($node);
        $output = '';
        $error = null;

        try {
            $queryType = $request->query_type;
            $queryValue = $request->query_value;
            $neighbor = $request->neighbor;
            $routeType = $request->route_type ?? 'all';

            switch ($queryType) {
                case 'summary':
                    $result = $client->show(['ip', 'bgp', 'summary']);
                    $output = $result['data'] ?? '';
                    break;

                case 'route':
                    if ($queryValue) {
                        $result = $client->show(['ip', 'bgp', 'route', $queryValue]);
                    } else {
                        $result = $client->show(['ip', 'bgp']);
                    }
                    $output = $result['data'] ?? '';
                    break;

                case 'neighbors':
                    if ($neighbor && $routeType === 'received') {
                        $result = $client->show(['ip', 'bgp', 'neighbors', $neighbor, 'received-routes']);
                    } elseif ($neighbor && $routeType === 'advertised') {
                        $result = $client->show(['ip', 'bgp', 'neighbors', $neighbor, 'advertised-routes']);
                    } elseif ($neighbor) {
                        $result = $client->show(['ip', 'bgp', 'neighbors', $neighbor]);
                    } else {
                        $result = $client->show(['ip', 'bgp', 'neighbors']);
                    }
                    $output = $result['data'] ?? '';
                    break;

                case 'prefix':
                    if ($queryValue) {
                        $result = $client->show(['ip', 'bgp', 'route', $queryValue, 'longer-prefixes']);
                    } else {
                        $result = $client->show(['ip', 'bgp']);
                    }
                    $output = $result['data'] ?? '';
                    break;

                case 'aspath':
                    if ($queryValue) {
                        $result = $client->show(['ip', 'bgp', 'regexp', $queryValue]);
                    } else {
                        $result = $client->show(['ip', 'bgp']);
                    }
                    $output = $result['data'] ?? '';
                    break;

                case 'community':
                    if ($queryValue) {
                        $result = $client->show(['ip', 'bgp', 'community', $queryValue]);
                    } else {
                        $result = $client->show(['ip', 'bgp']);
                    }
                    $output = $result['data'] ?? '';
                    break;
            }

            if (!is_string($output)) {
                $output = json_encode($output, JSON_PRETTY_PRINT);
            }
        } catch (\Exception $e) {
            $error = $e->getMessage();
        }

        return response()->json([
            'output' => $output,
            'error' => $error,
        ]);
    }

    /**
     * Fetch received/advertised routes per peer via AJAX.
     */
    public function peerRoutes(Request $request)
    {
        $node = $this->getActiveNode();

        if (!$node) {
            return response()->json(['error' => 'No active node'], 400);
        }

        $client = $this->makeClient($node);
        $neighbor = $request->query('neighbor');
        $type = $request->query('type', 'received');
        $output = '';
        $error = null;

        try {
            if ($type === 'advertised') {
                $result = $client->show(['ip', 'bgp', 'neighbors', $neighbor, 'advertised-routes']);
            } else {
                $result = $client->show(['ip', 'bgp', 'neighbors', $neighbor, 'received-routes']);
            }
            $output = $result['data'] ?? '';
            if (!is_string($output)) {
                $output = json_encode($output, JSON_PRETTY_PRINT);
            }
        } catch (\Exception $e) {
            $error = $e->getMessage();
        }

        return response()->json([
            'output' => $output,
            'error' => $error,
        ]);
    }

    private function parseBgpSummary(?string $summary): array
    {
        if (!$summary) {
            return [];
        }

        $statusMap = [];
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
                $upDown = $parts[8];
                $stateOrPfx = $parts[9];

                if (is_numeric($stateOrPfx)) {
                    $statusMap[$ip] = [
                        'status' => 'Established',
                        'uptime' => $upDown,
                        'prefixes' => (int) $stateOrPfx,
                        'msg_rcvd' => (int) ($parts[3] ?? 0),
                        'msg_sent' => (int) ($parts[4] ?? 0),
                    ];
                } else {
                    $statusMap[$ip] = [
                        'status' => $stateOrPfx,
                        'uptime' => $upDown,
                        'prefixes' => 0,
                        'msg_rcvd' => (int) ($parts[3] ?? 0),
                        'msg_sent' => (int) ($parts[4] ?? 0),
                    ];
                }
            }
        }

        return $statusMap;
    }

    private function extractRouteMaps(array $config): array
    {
        $maps = ['in' => '', 'out' => ''];

        if (isset($config['address-family']) && is_array($config['address-family'])) {
            foreach ($config['address-family'] as $af => $afConfig) {
                if (isset($afConfig['route-map']['import'])) {
                    $maps['in'] = $afConfig['route-map']['import'];
                }
                if (isset($afConfig['route-map']['export'])) {
                    $maps['out'] = $afConfig['route-map']['export'];
                }
                break;
            }
        }

        return $maps;
    }
}
