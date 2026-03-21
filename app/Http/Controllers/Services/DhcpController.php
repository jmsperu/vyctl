<?php

namespace App\Http\Controllers\Services;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Concerns\InteractsWithVyos;
use Illuminate\Http\Request;
use Inertia\Inertia;

class DhcpController extends Controller
{
    use InteractsWithVyos;

    /**
     * Fetch all DHCP static mappings as a flat JSON array.
     */
    public function staticMappings()
    {
        $node = $this->getActiveNode();

        if (!$node) {
            return response()->json(['mappings' => [], 'subnets' => []], 200);
        }

        $client = $this->makeClient($node);
        $mappings = [];
        $subnetList = [];

        try {
            $result = $client->showConfigSafe(['service', 'dhcp-server']);
            $dhcpConfig = $this->unwrapConfig($result['data'] ?? [], ['service', 'dhcp-server']);

            if (!empty($dhcpConfig['shared-network-name'])) {
                foreach ($dhcpConfig['shared-network-name'] as $netName => $net) {
                    if (empty($net['subnet'])) continue;
                    foreach ($net['subnet'] as $cidr => $sub) {
                        $subnetList[] = ['network' => $netName, 'cidr' => $cidr, 'label' => "{$netName} — {$cidr}"];
                        if (!empty($sub['static-mapping'])) {
                            foreach ($sub['static-mapping'] as $hostname => $m) {
                                $mappings[] = [
                                    'subnet' => $netName,
                                    'hostname' => $hostname,
                                    'mac' => $m['mac'] ?? $m['mac-address'] ?? '',
                                    'ip' => $m['ip-address'] ?? '',
                                ];
                            }
                        }
                    }
                }
            }
        } catch (\Exception $e) {
            return response()->json(['mappings' => [], 'subnets' => [], 'error' => $e->getMessage()], 200);
        }

        return response()->json(['mappings' => $mappings, 'subnets' => $subnetList]);
    }

    /**
     * Add a DHCP static mapping via VyOS configure commands.
     */
    public function storeStaticMapping(Request $request)
    {
        $request->validate([
            'subnet' => 'required|string',
            'hostname' => 'required|string|max:255',
            'mac' => ['required', 'regex:/^([0-9A-Fa-f]{2}:){5}[0-9A-Fa-f]{2}$/'],
            'ip' => 'required|ip',
        ]);

        $subnet = $request->input('subnet');
        $hostname = $request->input('hostname');
        $mac = $request->input('mac');
        $ip = $request->input('ip');

        $basePath = ['service', 'dhcp-server', 'shared-network-name', $subnet, 'static-mapping', $hostname];

        $operations = [
            ['action' => 'set', 'path' => array_merge($basePath, ['mac-address']), 'value' => $mac],
            ['action' => 'set', 'path' => array_merge($basePath, ['ip-address']), 'value' => $ip],
        ];

        try {
            $this->applyConfig($operations);
            return response()->json(['success' => true, 'message' => "Static mapping '{$hostname}' added."]);
        } catch (\Exception $e) {
            return response()->json(['success' => false, 'message' => $e->getMessage()], 422);
        }
    }

    /**
     * Delete a DHCP static mapping.
     */
    public function destroyStaticMapping(Request $request)
    {
        $request->validate([
            'subnet' => 'required|string',
            'hostname' => 'required|string',
        ]);

        $subnet = $request->input('subnet');
        $hostname = $request->input('hostname');

        $operations = [
            ['action' => 'delete', 'path' => ['service', 'dhcp-server', 'shared-network-name', $subnet, 'static-mapping', $hostname]],
        ];

        try {
            $this->applyConfig($operations);
            return response()->json(['success' => true, 'message' => "Static mapping '{$hostname}' deleted."]);
        } catch (\Exception $e) {
            return response()->json(['success' => false, 'message' => $e->getMessage()], 422);
        }
    }

    public function index()
    {
        $node = $this->getActiveNode();

        if (!$node) {
            return redirect()->route('nodes.create')
                ->with('error', 'Please add a VyOS node first.');
        }

        $client = $this->makeClient($node);
        $dhcpConfig = [];
        $error = null;

        try {
            $result = $client->showConfigSafe(['service', 'dhcp-server']);
            $dhcpConfig = $this->unwrapConfig($result['data'] ?? [], ['service', 'dhcp-server']);
        } catch (\Exception $e) {
            $error = $e->getMessage();
        }

        return Inertia::render('Services/Dhcp', [
            'node' => $node->only('id', 'name', 'host'),
            'dhcpConfig' => $dhcpConfig,
            'error' => $error,
        ]);
    }

    public function update(Request $request)
    {
        $request->validate([
            'shared_networks' => 'required|array',
            'shared_networks.*.name' => 'required|string|max:255',
            'shared_networks.*.subnets' => 'required|array|min:1',
            'shared_networks.*.subnets.*.cidr' => 'required|string',
            'shared_networks.*.subnets.*.default_router' => 'nullable|string',
            'shared_networks.*.subnets.*.dns_server' => 'nullable|string',
            'shared_networks.*.subnets.*.domain_name' => 'nullable|string',
            'shared_networks.*.subnets.*.lease' => 'nullable|integer|min:60',
            'shared_networks.*.subnets.*.ranges' => 'nullable|array',
            'shared_networks.*.subnets.*.ranges.*.id' => 'nullable|string',
            'shared_networks.*.subnets.*.ranges.*.start' => 'required_with:shared_networks.*.subnets.*.ranges|string',
            'shared_networks.*.subnets.*.ranges.*.stop' => 'required_with:shared_networks.*.subnets.*.ranges|string',
            'shared_networks.*.subnets.*.static_mappings' => 'nullable|array',
            'shared_networks.*.subnets.*.static_mappings.*.hostname' => 'required_with:shared_networks.*.subnets.*.static_mappings|string',
            'shared_networks.*.subnets.*.static_mappings.*.ip' => 'required_with:shared_networks.*.subnets.*.static_mappings|string',
            'shared_networks.*.subnets.*.static_mappings.*.mac' => 'required_with:shared_networks.*.subnets.*.static_mappings|string',
        ]);

        $operations = [];

        // Delete existing config first
        $operations[] = ['action' => 'delete', 'path' => ['service', 'dhcp-server', 'shared-network-name']];

        foreach ($request->input('shared_networks') as $network) {
            $netName = $network['name'];
            $basePath = ['service', 'dhcp-server', 'shared-network-name', $netName];

            foreach ($network['subnets'] as $subnet) {
                $subnetPath = array_merge($basePath, ['subnet', $subnet['cidr']]);

                if (!empty($subnet['default_router'])) {
                    $operations[] = [
                        'action' => 'set',
                        'path' => array_merge($subnetPath, ['option', 'default-router']),
                        'value' => $subnet['default_router'],
                    ];
                }

                if (!empty($subnet['dns_server'])) {
                    $operations[] = [
                        'action' => 'set',
                        'path' => array_merge($subnetPath, ['option', 'name-server']),
                        'value' => $subnet['dns_server'],
                    ];
                }

                if (!empty($subnet['domain_name'])) {
                    $operations[] = [
                        'action' => 'set',
                        'path' => array_merge($subnetPath, ['option', 'domain-name']),
                        'value' => $subnet['domain_name'],
                    ];
                }

                if (!empty($subnet['lease'])) {
                    $operations[] = [
                        'action' => 'set',
                        'path' => array_merge($subnetPath, ['lease']),
                        'value' => (string) $subnet['lease'],
                    ];
                }

                foreach ($subnet['ranges'] ?? [] as $range) {
                    $rangeId = $range['id'] ?? 'range-' . uniqid();
                    $operations[] = [
                        'action' => 'set',
                        'path' => array_merge($subnetPath, ['range', $rangeId, 'start']),
                        'value' => $range['start'],
                    ];
                    $operations[] = [
                        'action' => 'set',
                        'path' => array_merge($subnetPath, ['range', $rangeId, 'stop']),
                        'value' => $range['stop'],
                    ];
                }

                foreach ($subnet['static_mappings'] ?? [] as $mapping) {
                    $mapPath = array_merge($subnetPath, ['static-mapping', $mapping['hostname']]);
                    $operations[] = [
                        'action' => 'set',
                        'path' => array_merge($mapPath, ['ip-address']),
                        'value' => $mapping['ip'],
                    ];
                    $operations[] = [
                        'action' => 'set',
                        'path' => array_merge($mapPath, ['mac']),
                        'value' => $mapping['mac'],
                    ];
                }
            }
        }

        try {
            $this->applyConfig($operations);
            return redirect()->route('services.dhcp')
                ->with('success', 'DHCP configuration updated successfully.');
        } catch (\Exception $e) {
            return back()->with('error', "Failed to update DHCP: {$e->getMessage()}");
        }
    }
}
