<?php

namespace App\Http\Controllers\System;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Concerns\InteractsWithVyos;
use Illuminate\Http\Request;
use Inertia\Inertia;

class ContainerController extends Controller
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
        $config = [];
        $error = null;

        try {
            $result = $client->showConfigSafe(['container']);
            $data = $this->unwrapConfig($result['data'] ?? [], ['container']);

            // Parse containers
            $containers = [];
            if (isset($data['name']) && is_array($data['name'])) {
                foreach ($data['name'] as $name => $cfg) {
                    $container = [
                        'name' => $name,
                        'image' => $cfg['image'] ?? '',
                        'command' => $cfg['command'] ?? '',
                        'arguments' => $cfg['arguments'] ?? '',
                        'allow_host_networks' => array_key_exists('allow-host-networks', $cfg ?? []),
                        'disabled' => array_key_exists('disable', $cfg ?? []),
                        'memory' => $cfg['memory'] ?? '',
                        'restart' => $cfg['restart'] ?? 'no',
                        'uid' => $cfg['uid'] ?? '',
                        'gid' => $cfg['gid'] ?? '',
                        'cap_add' => [],
                        'environment' => [],
                        'networks' => [],
                        'ports' => [],
                        'volumes' => [],
                    ];

                    // Capabilities
                    if (isset($cfg['cap-add'])) {
                        $container['cap_add'] = is_array($cfg['cap-add']) ? array_keys($cfg['cap-add']) : [$cfg['cap-add']];
                    }

                    // Environment variables
                    if (isset($cfg['environment']) && is_array($cfg['environment'])) {
                        foreach ($cfg['environment'] as $varName => $varCfg) {
                            $container['environment'][] = [
                                'name' => $varName,
                                'value' => $varCfg['value'] ?? '',
                            ];
                        }
                    }

                    // Networks
                    if (isset($cfg['network']) && is_array($cfg['network'])) {
                        foreach ($cfg['network'] as $netName => $netCfg) {
                            $container['networks'][] = [
                                'name' => $netName,
                                'address' => $netCfg['address'] ?? '',
                            ];
                        }
                    }

                    // Ports
                    if (isset($cfg['port']) && is_array($cfg['port'])) {
                        foreach ($cfg['port'] as $portName => $portCfg) {
                            $container['ports'][] = [
                                'name' => $portName,
                                'source' => $portCfg['source'] ?? '',
                                'destination' => $portCfg['destination'] ?? '',
                                'protocol' => $portCfg['protocol'] ?? 'tcp',
                            ];
                        }
                    }

                    // Volumes
                    if (isset($cfg['volume']) && is_array($cfg['volume'])) {
                        foreach ($cfg['volume'] as $volName => $volCfg) {
                            $container['volumes'][] = [
                                'name' => $volName,
                                'source' => $volCfg['source'] ?? '',
                                'destination' => $volCfg['destination'] ?? '',
                                'mode' => $volCfg['mode'] ?? 'rw',
                            ];
                        }
                    }

                    $containers[] = $container;
                }
            }

            // Parse networks
            $networks = [];
            if (isset($data['network']) && is_array($data['network'])) {
                foreach ($data['network'] as $netName => $netCfg) {
                    $networks[] = [
                        'name' => $netName,
                        'prefix' => $netCfg['prefix'] ?? '',
                        'description' => $netCfg['description'] ?? '',
                    ];
                }
            }

            // Parse registries
            $registries = [];
            if (isset($data['registry']) && is_array($data['registry'])) {
                foreach ($data['registry'] as $regName => $regCfg) {
                    $registries[] = [
                        'name' => $regName,
                        'username' => $regCfg['authentication']['username'] ?? '',
                        'disabled' => array_key_exists('disable', $regCfg ?? []),
                    ];
                }
            }

            // Get runtime status
            $status = [];
            try {
                $statusResult = $client->show(['container']);
                $status = $statusResult['data'] ?? [];
            } catch (\Exception $e) {
                // Status may not be available
            }

            $config = [
                'containers' => $containers,
                'networks' => $networks,
                'registries' => $registries,
                'status' => $status,
            ];
        } catch (\Exception $e) {
            $error = $e->getMessage();
            $config = [
                'containers' => [],
                'networks' => [],
                'registries' => [],
                'status' => [],
            ];
        }

        return Inertia::render('System/Containers', [
            'node' => $node->only('id', 'name', 'host'),
            'config' => $config,
            'error' => $error,
        ]);
    }

    public function store(Request $request)
    {
        $node = $this->getActiveNode();

        if (!$node) {
            return back()->with('error', 'No active node selected.');
        }

        $validated = $request->validate([
            'name' => 'required|string|max:255|regex:/^[a-zA-Z0-9_-]+$/',
            'image' => 'required|string|max:500',
            'command' => 'nullable|string|max:1000',
            'arguments' => 'nullable|string|max:1000',
            'allow_host_networks' => 'boolean',
            'memory' => 'nullable|integer|min:1',
            'restart' => 'nullable|string|in:on-failure,always,no',
            'uid' => 'nullable|integer|min:0',
            'gid' => 'nullable|integer|min:0',
            'cap_add' => 'nullable|array',
            'cap_add.*' => 'string|in:net-admin,net-bind-service,net-raw,sys-admin,sys-time',
            'environment' => 'nullable|array',
            'environment.*.name' => 'required|string|max:255',
            'environment.*.value' => 'required|string|max:1000',
            'ports' => 'nullable|array',
            'ports.*.name' => 'required|string|max:255',
            'ports.*.source' => 'required|integer|min:1|max:65535',
            'ports.*.destination' => 'required|integer|min:1|max:65535',
            'ports.*.protocol' => 'required|string|in:tcp,udp',
            'volumes' => 'nullable|array',
            'volumes.*.name' => 'required|string|max:255',
            'volumes.*.source' => 'required|string|max:500',
            'volumes.*.destination' => 'required|string|max:500',
            'volumes.*.mode' => 'required|string|in:ro,rw',
            'network_name' => 'nullable|string|max:255',
            'network_address' => 'nullable|string|max:255',
        ]);

        $operations = [];
        $basePath = ['container', 'name', $validated['name']];

        try {
            // Image (required)
            $operations[] = ['action' => 'set', 'path' => [...$basePath, 'image'], 'value' => $validated['image']];

            // Command
            if (!empty($validated['command'])) {
                $operations[] = ['action' => 'set', 'path' => [...$basePath, 'command'], 'value' => $validated['command']];
            }

            // Arguments
            if (!empty($validated['arguments'])) {
                $operations[] = ['action' => 'set', 'path' => [...$basePath, 'arguments'], 'value' => $validated['arguments']];
            }

            // Allow host networks
            if (!empty($validated['allow_host_networks'])) {
                $operations[] = ['action' => 'set', 'path' => [...$basePath, 'allow-host-networks']];
            }

            // Memory
            if (!empty($validated['memory'])) {
                $operations[] = ['action' => 'set', 'path' => [...$basePath, 'memory'], 'value' => (string) $validated['memory']];
            }

            // Restart
            if (!empty($validated['restart'])) {
                $operations[] = ['action' => 'set', 'path' => [...$basePath, 'restart'], 'value' => $validated['restart']];
            }

            // UID/GID
            if (isset($validated['uid']) && $validated['uid'] !== null) {
                $operations[] = ['action' => 'set', 'path' => [...$basePath, 'uid'], 'value' => (string) $validated['uid']];
            }
            if (isset($validated['gid']) && $validated['gid'] !== null) {
                $operations[] = ['action' => 'set', 'path' => [...$basePath, 'gid'], 'value' => (string) $validated['gid']];
            }

            // Capabilities
            foreach (($validated['cap_add'] ?? []) as $cap) {
                $operations[] = ['action' => 'set', 'path' => [...$basePath, 'cap-add', $cap]];
            }

            // Environment variables
            foreach (($validated['environment'] ?? []) as $env) {
                $operations[] = ['action' => 'set', 'path' => [...$basePath, 'environment', $env['name'], 'value'], 'value' => $env['value']];
            }

            // Ports
            foreach (($validated['ports'] ?? []) as $port) {
                $portPath = [...$basePath, 'port', $port['name']];
                $operations[] = ['action' => 'set', 'path' => [...$portPath, 'source'], 'value' => (string) $port['source']];
                $operations[] = ['action' => 'set', 'path' => [...$portPath, 'destination'], 'value' => (string) $port['destination']];
                $operations[] = ['action' => 'set', 'path' => [...$portPath, 'protocol'], 'value' => $port['protocol']];
            }

            // Volumes
            foreach (($validated['volumes'] ?? []) as $vol) {
                $volPath = [...$basePath, 'volume', $vol['name']];
                $operations[] = ['action' => 'set', 'path' => [...$volPath, 'source'], 'value' => $vol['source']];
                $operations[] = ['action' => 'set', 'path' => [...$volPath, 'destination'], 'value' => $vol['destination']];
                $operations[] = ['action' => 'set', 'path' => [...$volPath, 'mode'], 'value' => $vol['mode']];
            }

            // Network
            if (!empty($validated['network_name'])) {
                $netPath = [...$basePath, 'network', $validated['network_name']];
                if (!empty($validated['network_address'])) {
                    $operations[] = ['action' => 'set', 'path' => [...$netPath, 'address'], 'value' => $validated['network_address']];
                } else {
                    $operations[] = ['action' => 'set', 'path' => $netPath];
                }
            }

            if (!empty($operations)) {
                $this->applyConfig($operations);
            }

            return back()->with('success', "Container '{$validated['name']}' created successfully.");
        } catch (\Exception $e) {
            return back()->with('error', "Failed to create container: {$e->getMessage()}");
        }
    }

    public function destroy(string $name)
    {
        $node = $this->getActiveNode();

        if (!$node) {
            return back()->with('error', 'No active node selected.');
        }

        try {
            $operations = [
                ['action' => 'delete', 'path' => ['container', 'name', $name]],
            ];

            $this->applyConfig($operations);

            return back()->with('success', "Container '{$name}' deleted successfully.");
        } catch (\Exception $e) {
            return back()->with('error', "Failed to delete container: {$e->getMessage()}");
        }
    }
}
