<?php

namespace App\Http\Controllers\Vpn;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Concerns\InteractsWithVyos;
use Illuminate\Http\Request;
use Inertia\Inertia;

class WireGuardController extends Controller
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
        $wgConfig = [];
        $wgStatus = [];
        $error = null;

        try {
            $wgConfig = $client->showConfig(['interfaces', 'wireguard']);
        } catch (\Exception $e) {
            $error = $e->getMessage();
        }

        try {
            $wgStatus = $client->show(['wireguard']);
        } catch (\Exception $e) {
            // Status may not be available
        }

        return Inertia::render('Vpn/WireGuard', [
            'node' => $node->only('id', 'name', 'host'),
            'wgConfig' => $wgConfig['data'] ?? [],
            'wgStatus' => $wgStatus['data'] ?? '',
            'error' => $error,
        ]);
    }

    public function storePeer(Request $request, string $interface)
    {
        $request->validate([
            'name' => 'required|string|max:255',
            'public_key' => 'required|string',
            'allowed_ips' => 'required|array|min:1',
            'allowed_ips.*' => 'required|string',
            'endpoint' => 'nullable|string',
            'persistent_keepalive' => 'nullable|integer|min:0|max:65535',
            'preshared_key' => 'nullable|string',
        ]);

        $peerName = $request->input('name');
        $basePath = ['interfaces', 'wireguard', $interface, 'peer', $peerName];

        $operations = [
            [
                'action' => 'set',
                'path' => array_merge($basePath, ['public-key']),
                'value' => $request->input('public_key'),
            ],
        ];

        foreach ($request->input('allowed_ips') as $ip) {
            $operations[] = [
                'action' => 'set',
                'path' => array_merge($basePath, ['allowed-ips', $ip]),
            ];
        }

        if ($request->filled('endpoint')) {
            $operations[] = [
                'action' => 'set',
                'path' => array_merge($basePath, ['endpoint']),
                'value' => $request->input('endpoint'),
            ];
        }

        if ($request->filled('persistent_keepalive')) {
            $operations[] = [
                'action' => 'set',
                'path' => array_merge($basePath, ['persistent-keepalive']),
                'value' => (string) $request->input('persistent_keepalive'),
            ];
        }

        if ($request->filled('preshared_key')) {
            $operations[] = [
                'action' => 'set',
                'path' => array_merge($basePath, ['preshared-key']),
                'value' => $request->input('preshared_key'),
            ];
        }

        try {
            $this->applyConfig($operations);
            return redirect()->route('vpn.wireguard')
                ->with('success', "Peer '{$peerName}' added to {$interface}.");
        } catch (\Exception $e) {
            return back()->with('error', "Failed to add peer: {$e->getMessage()}");
        }
    }

    public function updatePeer(Request $request, string $interface, string $peer)
    {
        $request->validate([
            'public_key' => 'required|string',
            'allowed_ips' => 'required|array|min:1',
            'allowed_ips.*' => 'required|string',
            'endpoint' => 'nullable|string',
            'persistent_keepalive' => 'nullable|integer|min:0|max:65535',
            'preshared_key' => 'nullable|string',
        ]);

        $basePath = ['interfaces', 'wireguard', $interface, 'peer', $peer];

        // Delete peer first, then recreate
        $operations = [
            ['action' => 'delete', 'path' => $basePath],
            [
                'action' => 'set',
                'path' => array_merge($basePath, ['public-key']),
                'value' => $request->input('public_key'),
            ],
        ];

        foreach ($request->input('allowed_ips') as $ip) {
            $operations[] = [
                'action' => 'set',
                'path' => array_merge($basePath, ['allowed-ips', $ip]),
            ];
        }

        if ($request->filled('endpoint')) {
            $operations[] = [
                'action' => 'set',
                'path' => array_merge($basePath, ['endpoint']),
                'value' => $request->input('endpoint'),
            ];
        }

        if ($request->filled('persistent_keepalive')) {
            $operations[] = [
                'action' => 'set',
                'path' => array_merge($basePath, ['persistent-keepalive']),
                'value' => (string) $request->input('persistent_keepalive'),
            ];
        }

        if ($request->filled('preshared_key')) {
            $operations[] = [
                'action' => 'set',
                'path' => array_merge($basePath, ['preshared-key']),
                'value' => $request->input('preshared_key'),
            ];
        }

        try {
            $this->applyConfig($operations);
            return redirect()->route('vpn.wireguard')
                ->with('success', "Peer '{$peer}' updated on {$interface}.");
        } catch (\Exception $e) {
            return back()->with('error', "Failed to update peer: {$e->getMessage()}");
        }
    }

    public function destroyPeer(string $interface, string $peer)
    {
        $operations = [
            ['action' => 'delete', 'path' => ['interfaces', 'wireguard', $interface, 'peer', $peer]],
        ];

        try {
            $this->applyConfig($operations);
            return redirect()->route('vpn.wireguard')
                ->with('success', "Peer '{$peer}' deleted from {$interface}.");
        } catch (\Exception $e) {
            return back()->with('error', "Failed to delete peer: {$e->getMessage()}");
        }
    }
}
