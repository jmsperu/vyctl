<?php

namespace App\Http\Controllers\Interfaces;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Concerns\InteractsWithVyos;
use Illuminate\Http\Request;
use Inertia\Inertia;

class TunnelController extends Controller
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
        $tunnels = [];
        $error = null;

        try {
            $result = $client->showConfigSafe(['interfaces', 'tunnel']);
            $data = $this->unwrapConfig($result['data'] ?? [], ['interfaces', 'tunnel']);

            foreach ($data as $name => $config) {
                $tunnels[] = [
                    'name' => $name,
                    'encapsulation' => $config['encapsulation'] ?? '',
                    'source_address' => $config['source-address'] ?? '',
                    'remote' => $config['remote'] ?? '',
                    'address' => $config['address'] ?? '',
                    'mtu' => $config['mtu'] ?? '',
                    'ttl' => $config['ttl'] ?? '',
                    'key' => $config['key'] ?? '',
                    'multicast' => $config['multicast'] ?? '',
                    'description' => $config['description'] ?? '',
                    'disabled' => isset($config['disable']),
                ];
            }
        } catch (\Exception $e) {
            $error = $e->getMessage();
        }

        return Inertia::render('Interfaces/Tunnels', [
            'node' => $node->only('id', 'name', 'host'),
            'tunnels' => $tunnels,
            'error' => $error,
        ]);
    }

    public function store(Request $request)
    {
        $request->validate([
            'name' => 'required|string|regex:/^tun\d+$/',
            'encapsulation' => 'required|in:gre,gre-bridge,ipip,ipip6,ip6ip6,ip6gre,sit',
            'source_address' => 'nullable|string',
            'remote' => 'nullable|string',
            'address' => 'nullable|string',
            'mtu' => 'nullable|integer|min:68|max:16000',
            'ttl' => 'nullable|integer|min:0|max:255',
            'key' => 'nullable|integer',
            'multicast' => 'nullable|in:enable,disable',
            'description' => 'nullable|string|max:255',
            'disabled' => 'boolean',
        ]);

        $node = $this->getActiveNode();
        $client = $this->makeClient($node);
        $name = $request->name;
        $basePath = ['interfaces', 'tunnel', $name];

        try {
            $client->set([...$basePath, 'encapsulation'], $request->encapsulation);

            if ($request->filled('source_address')) {
                $client->set([...$basePath, 'source-address'], $request->source_address);
            }
            if ($request->filled('remote')) {
                $client->set([...$basePath, 'remote'], $request->remote);
            }
            if ($request->filled('address')) {
                $client->set([...$basePath, 'address'], $request->address);
            }
            if ($request->filled('mtu')) {
                $client->set([...$basePath, 'mtu'], (string) $request->mtu);
            }
            if ($request->filled('ttl')) {
                $client->set([...$basePath, 'ttl'], (string) $request->ttl);
            }
            if ($request->filled('key')) {
                $client->set([...$basePath, 'key'], (string) $request->key);
            }
            if ($request->filled('multicast')) {
                $client->set([...$basePath, 'multicast'], $request->multicast);
            }
            if ($request->filled('description')) {
                $client->set([...$basePath, 'description'], $request->description);
            }
            if ($request->boolean('disabled')) {
                $client->set([...$basePath, 'disable']);
            }

            $client->commit();
            $this->audit($node, 'set', $basePath);

            return back()->with('success', "Tunnel '{$name}' created.");
        } catch (\Exception $e) {
            return back()->with('error', "Failed to create tunnel: {$e->getMessage()}");
        }
    }

    public function update(Request $request, string $name)
    {
        $request->validate([
            'encapsulation' => 'required|in:gre,gre-bridge,ipip,ipip6,ip6ip6,ip6gre,sit',
            'source_address' => 'nullable|string',
            'remote' => 'nullable|string',
            'address' => 'nullable|string',
            'mtu' => 'nullable|integer|min:68|max:16000',
            'ttl' => 'nullable|integer|min:0|max:255',
            'key' => 'nullable|integer',
            'multicast' => 'nullable|in:enable,disable',
            'description' => 'nullable|string|max:255',
            'disabled' => 'boolean',
        ]);

        $node = $this->getActiveNode();
        $client = $this->makeClient($node);
        $basePath = ['interfaces', 'tunnel', $name];

        try {
            // Delete and rebuild
            try {
                $client->delete($basePath);
            } catch (\Exception) {
            }

            $client->set([...$basePath, 'encapsulation'], $request->encapsulation);

            if ($request->filled('source_address')) {
                $client->set([...$basePath, 'source-address'], $request->source_address);
            }
            if ($request->filled('remote')) {
                $client->set([...$basePath, 'remote'], $request->remote);
            }
            if ($request->filled('address')) {
                $client->set([...$basePath, 'address'], $request->address);
            }
            if ($request->filled('mtu')) {
                $client->set([...$basePath, 'mtu'], (string) $request->mtu);
            }
            if ($request->filled('ttl')) {
                $client->set([...$basePath, 'ttl'], (string) $request->ttl);
            }
            if ($request->filled('key')) {
                $client->set([...$basePath, 'key'], (string) $request->key);
            }
            if ($request->filled('multicast')) {
                $client->set([...$basePath, 'multicast'], $request->multicast);
            }
            if ($request->filled('description')) {
                $client->set([...$basePath, 'description'], $request->description);
            }
            if ($request->boolean('disabled')) {
                $client->set([...$basePath, 'disable']);
            }

            $client->commit();
            $this->audit($node, 'set', $basePath);

            return back()->with('success', "Tunnel '{$name}' updated.");
        } catch (\Exception $e) {
            return back()->with('error', "Failed to update tunnel: {$e->getMessage()}");
        }
    }

    public function destroy(string $name)
    {
        $node = $this->getActiveNode();
        $client = $this->makeClient($node);

        try {
            $client->delete(['interfaces', 'tunnel', $name]);
            $client->commit();
            $this->audit($node, 'delete', ['interfaces', 'tunnel', $name]);

            return back()->with('success', "Tunnel '{$name}' deleted.");
        } catch (\Exception $e) {
            return back()->with('error', "Failed to delete tunnel: {$e->getMessage()}");
        }
    }
}
