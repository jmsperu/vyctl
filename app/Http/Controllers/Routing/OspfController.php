<?php

namespace App\Http\Controllers\Routing;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Concerns\InteractsWithVyos;
use Illuminate\Http\Request;
use Inertia\Inertia;

class OspfController extends Controller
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
        $ospfConfig = [];
        $ospfNeighbors = null;
        $error = null;

        try {
            $result = $client->showConfigSafe(['protocols', 'ospf']);
            $ospfConfig = $this->unwrapConfig($result['data'] ?? [], ['protocols', 'ospf']);
        } catch (\Exception $e) {
            $ospfConfig = [];
        }

        try {
            $nbrs = $client->show(['ip', 'ospf', 'neighbor']);
            $ospfNeighbors = $nbrs['data'] ?? null;
        } catch (\Exception) {
        }

        // Parse areas
        $areas = [];
        if (isset($ospfConfig['area']) && is_array($ospfConfig['area'])) {
            foreach ($ospfConfig['area'] as $areaId => $areaConfig) {
                $networks = [];
                if (isset($areaConfig['network']) && is_array($areaConfig['network'])) {
                    $networks = array_keys($areaConfig['network']);
                }
                $areas[] = [
                    'id' => $areaId,
                    'networks' => $networks,
                    'type' => isset($areaConfig['area-type']) ? array_key_first($areaConfig['area-type']) : 'normal',
                ];
            }
        }

        // Passive interfaces
        $passiveInterfaces = [];
        if (isset($ospfConfig['passive-interface']) && is_array($ospfConfig['passive-interface'])) {
            $passiveInterfaces = $ospfConfig['passive-interface'];
        } elseif (isset($ospfConfig['passive-interface'])) {
            $passiveInterfaces = [$ospfConfig['passive-interface']];
        }

        // Redistribution
        $redistribute = [];
        if (isset($ospfConfig['redistribute']) && is_array($ospfConfig['redistribute'])) {
            foreach ($ospfConfig['redistribute'] as $type => $config) {
                $redistribute[] = [
                    'type' => $type,
                    'metric' => $config['metric'] ?? '',
                    'metric_type' => $config['metric-type'] ?? '',
                    'route_map' => $config['route-map'] ?? '',
                ];
            }
        }

        // Parse neighbor status
        $neighborStatus = $this->parseOspfNeighbors($ospfNeighbors);

        return Inertia::render('Routing/Ospf', [
            'node' => $node->only('id', 'name', 'host'),
            'config' => [
                'router_id' => $ospfConfig['parameters']['router-id'] ?? '',
                'reference_bandwidth' => $ospfConfig['parameters']['rfc1583-compatibility'] ?? '',
            ],
            'areas' => $areas,
            'passiveInterfaces' => $passiveInterfaces,
            'redistribute' => $redistribute,
            'neighborStatus' => $neighborStatus,
            'error' => $error,
        ]);
    }

    public function update(Request $request)
    {
        $request->validate([
            'router_id' => 'nullable|ip',
            'areas' => 'nullable|array',
            'areas.*.id' => 'required|string',
            'areas.*.networks' => 'nullable|array',
            'passive_interfaces' => 'nullable|array',
            'redistribute' => 'nullable|array',
        ]);

        $node = $this->getActiveNode();
        $client = $this->makeClient($node);

        try {
            // Delete existing OSPF config and rebuild
            try {
                $client->delete(['protocols', 'ospf']);
            } catch (\Exception) {
                // May not exist yet
            }

            if ($request->router_id) {
                $client->set(['protocols', 'ospf', 'parameters', 'router-id'], $request->router_id);
            }

            // Areas and networks
            if ($request->areas) {
                foreach ($request->areas as $area) {
                    $areaId = $area['id'];
                    if (!empty($area['networks'])) {
                        foreach ($area['networks'] as $network) {
                            if (!empty($network)) {
                                $client->set(['protocols', 'ospf', 'area', $areaId, 'network', $network]);
                            }
                        }
                    }
                }
            }

            // Passive interfaces
            if ($request->passive_interfaces) {
                foreach ($request->passive_interfaces as $iface) {
                    if (!empty($iface)) {
                        $client->set(['protocols', 'ospf', 'passive-interface'], $iface);
                    }
                }
            }

            // Redistribution
            if ($request->redistribute) {
                foreach ($request->redistribute as $redist) {
                    $type = $redist['type'];
                    $client->set(['protocols', 'ospf', 'redistribute', $type]);

                    if (!empty($redist['metric'])) {
                        $client->set(['protocols', 'ospf', 'redistribute', $type, 'metric'], (string) $redist['metric']);
                    }
                    if (!empty($redist['metric_type'])) {
                        $client->set(['protocols', 'ospf', 'redistribute', $type, 'metric-type'], (string) $redist['metric_type']);
                    }
                    if (!empty($redist['route_map'])) {
                        $client->set(['protocols', 'ospf', 'redistribute', $type, 'route-map'], $redist['route_map']);
                    }
                }
            }

            $client->commit();
            $this->audit($node, 'set', ['protocols', 'ospf']);

            return back()->with('success', 'OSPF configuration updated.');
        } catch (\Exception $e) {
            return back()->with('error', "Failed to update OSPF: {$e->getMessage()}");
        }
    }

    private function parseOspfNeighbors(?string $output): array
    {
        if (!$output) {
            return [];
        }

        $neighbors = [];
        $lines = explode("\n", $output);

        foreach ($lines as $line) {
            $line = trim($line);
            // Parse: Neighbor ID Pri State Dead Time Address Interface
            $parts = preg_split('/\s+/', $line);
            if (count($parts) >= 6 && filter_var($parts[0], FILTER_VALIDATE_IP)) {
                $neighbors[] = [
                    'neighbor_id' => $parts[0],
                    'priority' => $parts[1],
                    'state' => $parts[2],
                    'dead_time' => $parts[3],
                    'address' => $parts[4],
                    'interface' => $parts[5] ?? '',
                ];
            }
        }

        return $neighbors;
    }
}
