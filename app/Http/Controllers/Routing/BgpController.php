<?php

namespace App\Http\Controllers\Routing;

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
            // No BGP config yet is fine
            $bgpConfig = [];
        }

        try {
            $summary = $client->show(['ip', 'bgp', 'summary']);
            $bgpSummary = $summary['data'] ?? null;
        } catch (\Exception $e) {
            // Operational command may fail if BGP not running
        }

        $neighbors = [];
        if (isset($bgpConfig['neighbor']) && is_array($bgpConfig['neighbor'])) {
            foreach ($bgpConfig['neighbor'] as $ip => $config) {
                $neighbors[] = [
                    'ip' => $ip,
                    'remote_as' => $config['remote-as'] ?? '',
                    'description' => $config['description'] ?? '',
                    'update_source' => $config['update-source'] ?? '',
                    'address_family' => $config['address-family'] ?? [],
                ];
            }
        }

        $neighborCount = count($neighbors);
        $establishedCount = 0;
        if ($bgpSummary) {
            $establishedCount = substr_count($bgpSummary, 'Established');
        }

        return Inertia::render('Routing/Bgp/Overview', [
            'node' => $node->only('id', 'name', 'host'),
            'config' => [
                'system_as' => $bgpConfig['system-as'] ?? '',
                'router_id' => $bgpConfig['parameters']['router-id'] ?? '',
                'bestpath' => $bgpConfig['parameters']['bestpath'] ?? [],
            ],
            'neighborCount' => $neighborCount,
            'establishedCount' => $establishedCount,
            'bgpSummary' => $bgpSummary,
            'error' => $error,
        ]);
    }

    public function neighbors()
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
        } catch (\Exception) {
        }

        // Parse operational status from bgp summary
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
                    'password' => isset($config['password']) ? '********' : '',
                    'address_family' => $config['address-family'] ?? [],
                    'route_map' => $this->extractRouteMaps($config),
                    'status' => $opStatus['status'] ?? 'Unknown',
                    'uptime' => $opStatus['uptime'] ?? '',
                    'prefixes_received' => $opStatus['prefixes'] ?? 0,
                ];
            }
        }

        // Get available route-maps and prefix-lists for the form
        $routeMaps = [];
        $prefixLists = [];
        try {
            $policyConfig = $client->showConfigSafe(['policy']);
            $policyData = $this->unwrapConfig($policyConfig['data'] ?? [], ['policy']);
            if (isset($policyData['route-map'])) {
                $routeMaps = array_keys($policyData['route-map']);
            }
            if (isset($policyData['prefix-list'])) {
                $prefixLists = array_keys($policyData['prefix-list']);
            }
        } catch (\Exception) {
        }

        return Inertia::render('Routing/Bgp/Neighbors', [
            'node' => $node->only('id', 'name', 'host'),
            'neighbors' => $neighbors,
            'routeMaps' => $routeMaps,
            'prefixLists' => $prefixLists,
            'error' => $error,
        ]);
    }

    public function updateGeneral(Request $request)
    {
        $request->validate([
            'system_as' => 'required|integer|min:1|max:4294967295',
            'router_id' => 'nullable|ip',
        ]);

        $node = $this->getActiveNode();
        $client = $this->makeClient($node);

        try {
            $client->set(['protocols', 'bgp', 'system-as'], (string) $request->system_as);

            if ($request->router_id) {
                $client->set(['protocols', 'bgp', 'parameters', 'router-id'], $request->router_id);
            }

            $client->commit();
            $this->audit($node, 'set', ['protocols', 'bgp', 'system-as'], (string) $request->system_as);

            return back()->with('success', 'BGP general settings updated.');
        } catch (\Exception $e) {
            return back()->with('error', "Failed to update BGP: {$e->getMessage()}");
        }
    }

    public function storeNeighbor(Request $request)
    {
        $request->validate([
            'ip' => 'required|ip',
            'remote_as' => 'required|integer|min:1|max:4294967295',
            'description' => 'nullable|string|max:255',
            'update_source' => 'nullable|string',
            'password' => 'nullable|string',
            'address_families' => 'nullable|array',
            'route_map_in' => 'nullable|string',
            'route_map_out' => 'nullable|string',
        ]);

        $node = $this->getActiveNode();
        $client = $this->makeClient($node);
        $ip = $request->ip;

        try {
            $client->set(['protocols', 'bgp', 'neighbor', $ip, 'remote-as'], (string) $request->remote_as);

            if ($request->description) {
                $client->set(['protocols', 'bgp', 'neighbor', $ip, 'description'], $request->description);
            }

            if ($request->update_source) {
                $client->set(['protocols', 'bgp', 'neighbor', $ip, 'update-source'], $request->update_source);
            }

            if ($request->password) {
                $client->set(['protocols', 'bgp', 'neighbor', $ip, 'password'], $request->password);
            }

            // Address families
            if ($request->address_families) {
                foreach ($request->address_families as $af) {
                    $client->set(['protocols', 'bgp', 'neighbor', $ip, 'address-family', $af]);
                }
            }

            // Route maps
            if ($request->route_map_in) {
                $afs = $request->address_families ?: ['ipv4-unicast'];
                foreach ($afs as $af) {
                    $client->set(
                        ['protocols', 'bgp', 'neighbor', $ip, 'address-family', $af, 'route-map', 'import'],
                        $request->route_map_in
                    );
                }
            }

            if ($request->route_map_out) {
                $afs = $request->address_families ?: ['ipv4-unicast'];
                foreach ($afs as $af) {
                    $client->set(
                        ['protocols', 'bgp', 'neighbor', $ip, 'address-family', $af, 'route-map', 'export'],
                        $request->route_map_out
                    );
                }
            }

            $client->commit();
            $this->audit($node, 'set', ['protocols', 'bgp', 'neighbor', $ip]);

            return back()->with('success', "BGP neighbor {$ip} added.");
        } catch (\Exception $e) {
            return back()->with('error', "Failed to add neighbor: {$e->getMessage()}");
        }
    }

    public function updateNeighbor(Request $request, string $neighbor)
    {
        $request->validate([
            'remote_as' => 'required|integer|min:1|max:4294967295',
            'description' => 'nullable|string|max:255',
            'update_source' => 'nullable|string',
            'password' => 'nullable|string',
            'address_families' => 'nullable|array',
            'route_map_in' => 'nullable|string',
            'route_map_out' => 'nullable|string',
        ]);

        $node = $this->getActiveNode();
        $client = $this->makeClient($node);

        try {
            // Delete existing neighbor config and rebuild
            $client->delete(['protocols', 'bgp', 'neighbor', $neighbor]);

            $client->set(['protocols', 'bgp', 'neighbor', $neighbor, 'remote-as'], (string) $request->remote_as);

            if ($request->description) {
                $client->set(['protocols', 'bgp', 'neighbor', $neighbor, 'description'], $request->description);
            }

            if ($request->update_source) {
                $client->set(['protocols', 'bgp', 'neighbor', $neighbor, 'update-source'], $request->update_source);
            }

            if ($request->password && $request->password !== '********') {
                $client->set(['protocols', 'bgp', 'neighbor', $neighbor, 'password'], $request->password);
            }

            if ($request->address_families) {
                foreach ($request->address_families as $af) {
                    $client->set(['protocols', 'bgp', 'neighbor', $neighbor, 'address-family', $af]);
                }
            }

            if ($request->route_map_in) {
                $afs = $request->address_families ?: ['ipv4-unicast'];
                foreach ($afs as $af) {
                    $client->set(
                        ['protocols', 'bgp', 'neighbor', $neighbor, 'address-family', $af, 'route-map', 'import'],
                        $request->route_map_in
                    );
                }
            }

            if ($request->route_map_out) {
                $afs = $request->address_families ?: ['ipv4-unicast'];
                foreach ($afs as $af) {
                    $client->set(
                        ['protocols', 'bgp', 'neighbor', $neighbor, 'address-family', $af, 'route-map', 'export'],
                        $request->route_map_out
                    );
                }
            }

            $client->commit();
            $this->audit($node, 'set', ['protocols', 'bgp', 'neighbor', $neighbor]);

            return back()->with('success', "BGP neighbor {$neighbor} updated.");
        } catch (\Exception $e) {
            return back()->with('error', "Failed to update neighbor: {$e->getMessage()}");
        }
    }

    public function destroyNeighbor(string $neighbor)
    {
        $node = $this->getActiveNode();
        $client = $this->makeClient($node);

        try {
            $client->delete(['protocols', 'bgp', 'neighbor', $neighbor]);
            $client->commit();
            $this->audit($node, 'delete', ['protocols', 'bgp', 'neighbor', $neighbor]);

            return back()->with('success', "BGP neighbor {$neighbor} deleted.");
        } catch (\Exception $e) {
            return back()->with('error', "Failed to delete neighbor: {$e->getMessage()}");
        }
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

            // Start parsing after header line
            if (str_starts_with($line, 'Neighbor')) {
                $inTable = true;
                continue;
            }

            if (!$inTable || empty($line)) {
                continue;
            }

            // Parse neighbor line: Neighbor V AS MsgRcvd MsgSent TblVer InQ OutQ Up/Down State/PfxRcd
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
                    ];
                } else {
                    $statusMap[$ip] = [
                        'status' => $stateOrPfx,
                        'uptime' => $upDown,
                        'prefixes' => 0,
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
                break; // Take first AF's route-maps
            }
        }

        return $maps;
    }
}
