<?php

namespace App\Http\Controllers\Interfaces;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Concerns\InteractsWithVyos;
use Illuminate\Http\Request;
use Inertia\Inertia;

class VxlanController extends Controller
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
        $vxlans = [];
        $error = null;

        try {
            $result = $client->showConfigSafe(['interfaces', 'vxlan']);
            $data = $this->unwrapConfig($result['data'] ?? [], ['interfaces', 'vxlan']);

            foreach ($data as $name => $config) {
                // remote can be a single string or array
                $remote = $config['remote'] ?? '';
                if (is_string($remote) && !empty($remote)) {
                    $remote = [$remote];
                } elseif (!is_array($remote)) {
                    $remote = [];
                }

                $vxlans[] = [
                    'name' => $name,
                    'vni' => $config['vni'] ?? '',
                    'address' => $config['address'] ?? '',
                    'remote' => $remote,
                    'source_address' => $config['source-address'] ?? '',
                    'source_interface' => $config['source-interface'] ?? '',
                    'group' => $config['group'] ?? '',
                    'port' => $config['port'] ?? '4789',
                    'mtu' => $config['mtu'] ?? '',
                    'description' => $config['description'] ?? '',
                    'disabled' => isset($config['disable']),
                ];
            }
        } catch (\Exception $e) {
            $error = $e->getMessage();
        }

        return Inertia::render('Interfaces/Vxlan', [
            'node' => $node->only('id', 'name', 'host'),
            'vxlans' => $vxlans,
            'error' => $error,
        ]);
    }

    public function store(Request $request)
    {
        $request->validate([
            'name' => 'required|string|regex:/^vxlan\d+$/',
            'vni' => 'required|integer|min:1|max:16777215',
            'address' => 'nullable|string',
            'remote' => 'nullable|array',
            'remote.*' => 'required|string',
            'source_address' => 'nullable|string',
            'source_interface' => 'nullable|string',
            'group' => 'nullable|string',
            'port' => 'nullable|integer|min:1|max:65535',
            'mtu' => 'nullable|integer|min:68|max:16000',
            'description' => 'nullable|string|max:255',
            'disabled' => 'boolean',
        ]);

        $node = $this->getActiveNode();
        $client = $this->makeClient($node);
        $name = $request->name;
        $basePath = ['interfaces', 'vxlan', $name];

        try {
            $client->set([...$basePath, 'vni'], (string) $request->vni);

            if ($request->filled('address')) {
                $client->set([...$basePath, 'address'], $request->address);
            }
            foreach ($request->input('remote', []) as $peer) {
                $client->set([...$basePath, 'remote'], $peer);
            }
            if ($request->filled('source_address')) {
                $client->set([...$basePath, 'source-address'], $request->source_address);
            }
            if ($request->filled('source_interface')) {
                $client->set([...$basePath, 'source-interface'], $request->source_interface);
            }
            if ($request->filled('group')) {
                $client->set([...$basePath, 'group'], $request->group);
            }
            if ($request->filled('port')) {
                $client->set([...$basePath, 'port'], (string) $request->port);
            }
            if ($request->filled('mtu')) {
                $client->set([...$basePath, 'mtu'], (string) $request->mtu);
            }
            if ($request->filled('description')) {
                $client->set([...$basePath, 'description'], $request->description);
            }
            if ($request->boolean('disabled')) {
                $client->set([...$basePath, 'disable']);
            }

            $client->commit();
            $this->audit($node, 'set', $basePath);

            return back()->with('success', "VXLAN '{$name}' created.");
        } catch (\Exception $e) {
            return back()->with('error', "Failed to create VXLAN: {$e->getMessage()}");
        }
    }

    public function update(Request $request, string $name)
    {
        $request->validate([
            'vni' => 'required|integer|min:1|max:16777215',
            'address' => 'nullable|string',
            'remote' => 'nullable|array',
            'remote.*' => 'required|string',
            'source_address' => 'nullable|string',
            'source_interface' => 'nullable|string',
            'group' => 'nullable|string',
            'port' => 'nullable|integer|min:1|max:65535',
            'mtu' => 'nullable|integer|min:68|max:16000',
            'description' => 'nullable|string|max:255',
            'disabled' => 'boolean',
        ]);

        $node = $this->getActiveNode();
        $client = $this->makeClient($node);
        $basePath = ['interfaces', 'vxlan', $name];

        try {
            try {
                $client->delete($basePath);
            } catch (\Exception) {
            }

            $client->set([...$basePath, 'vni'], (string) $request->vni);

            if ($request->filled('address')) {
                $client->set([...$basePath, 'address'], $request->address);
            }
            foreach ($request->input('remote', []) as $peer) {
                $client->set([...$basePath, 'remote'], $peer);
            }
            if ($request->filled('source_address')) {
                $client->set([...$basePath, 'source-address'], $request->source_address);
            }
            if ($request->filled('source_interface')) {
                $client->set([...$basePath, 'source-interface'], $request->source_interface);
            }
            if ($request->filled('group')) {
                $client->set([...$basePath, 'group'], $request->group);
            }
            if ($request->filled('port')) {
                $client->set([...$basePath, 'port'], (string) $request->port);
            }
            if ($request->filled('mtu')) {
                $client->set([...$basePath, 'mtu'], (string) $request->mtu);
            }
            if ($request->filled('description')) {
                $client->set([...$basePath, 'description'], $request->description);
            }
            if ($request->boolean('disabled')) {
                $client->set([...$basePath, 'disable']);
            }

            $client->commit();
            $this->audit($node, 'set', $basePath);

            return back()->with('success', "VXLAN '{$name}' updated.");
        } catch (\Exception $e) {
            return back()->with('error', "Failed to update VXLAN: {$e->getMessage()}");
        }
    }

    public function destroy(string $name)
    {
        $node = $this->getActiveNode();
        $client = $this->makeClient($node);

        try {
            $client->delete(['interfaces', 'vxlan', $name]);
            $client->commit();
            $this->audit($node, 'delete', ['interfaces', 'vxlan', $name]);

            return back()->with('success', "VXLAN '{$name}' deleted.");
        } catch (\Exception $e) {
            return back()->with('error', "Failed to delete VXLAN: {$e->getMessage()}");
        }
    }
}
