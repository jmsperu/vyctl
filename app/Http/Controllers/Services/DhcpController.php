<?php

namespace App\Http\Controllers\Services;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Concerns\InteractsWithVyos;
use Illuminate\Http\Request;
use Inertia\Inertia;

class DhcpController extends Controller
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
        $dhcpConfig = [];
        $error = null;

        try {
            $dhcpConfig = $client->showConfig(['service', 'dhcp-server']);
        } catch (\Exception $e) {
            $error = $e->getMessage();
        }

        return Inertia::render('Services/Dhcp', [
            'node' => $node->only('id', 'name', 'host'),
            'dhcpConfig' => $dhcpConfig['data'] ?? [],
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
