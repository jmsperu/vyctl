<?php

namespace App\Http\Controllers\Vpn;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Concerns\InteractsWithVyos;
use Illuminate\Http\Request;
use Inertia\Inertia;

class IpsecController extends Controller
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
        $ipsecConfig = [];
        $ipsecStatus = [];
        $error = null;

        try {
            $result = $client->showConfigSafe(['vpn', 'ipsec']);
            $ipsecConfig = $this->unwrapConfig($result['data'] ?? [], ['vpn', 'ipsec']);
        } catch (\Exception $e) {
            $error = $e->getMessage();
        }

        try {
            $ipsecStatus = $client->show(['vpn', 'ipsec', 'sa']);
        } catch (\Exception $e) {
            // Status may not be available
        }

        return Inertia::render('Vpn/Ipsec', [
            'node' => $node->only('id', 'name', 'host'),
            'ipsecConfig' => $ipsecConfig,
            'ipsecStatus' => $ipsecStatus['data'] ?? '',
            'error' => $error,
        ]);
    }

    public function status()
    {
        $node = $this->getActiveNode();

        if (!$node) {
            return response()->json(['error' => 'No active node'], 400);
        }

        $client = $this->makeClient($node);

        try {
            $result = $client->show(['vpn', 'ipsec', 'sa']);
            return response()->json(['status' => $result['data'] ?? '']);
        } catch (\Exception $e) {
            return response()->json(['status' => null, 'error' => $e->getMessage()]);
        }
    }

    public function update(Request $request)
    {
        $request->validate([
            'esp_groups' => 'nullable|array',
            'ike_groups' => 'nullable|array',
            'site_to_site' => 'nullable|array',
        ]);

        $operations = [];
        $basePath = ['vpn', 'ipsec'];

        // Delete existing config
        $operations[] = ['action' => 'delete', 'path' => $basePath];

        // ESP groups
        foreach ($request->input('esp_groups', []) as $name => $group) {
            $espPath = array_merge($basePath, ['esp-group', $name]);
            if (!empty($group['lifetime'])) {
                $operations[] = ['action' => 'set', 'path' => array_merge($espPath, ['lifetime']), 'value' => (string) $group['lifetime']];
            }
            if (!empty($group['pfs'])) {
                $operations[] = ['action' => 'set', 'path' => array_merge($espPath, ['pfs']), 'value' => $group['pfs']];
            }
            foreach ($group['proposals'] ?? [] as $num => $proposal) {
                $propPath = array_merge($espPath, ['proposal', (string) $num]);
                if (!empty($proposal['encryption'])) {
                    $operations[] = ['action' => 'set', 'path' => array_merge($propPath, ['encryption']), 'value' => $proposal['encryption']];
                }
                if (!empty($proposal['hash'])) {
                    $operations[] = ['action' => 'set', 'path' => array_merge($propPath, ['hash']), 'value' => $proposal['hash']];
                }
            }
        }

        // IKE groups
        foreach ($request->input('ike_groups', []) as $name => $group) {
            $ikePath = array_merge($basePath, ['ike-group', $name]);
            if (!empty($group['lifetime'])) {
                $operations[] = ['action' => 'set', 'path' => array_merge($ikePath, ['lifetime']), 'value' => (string) $group['lifetime']];
            }
            if (!empty($group['key_exchange'])) {
                $operations[] = ['action' => 'set', 'path' => array_merge($ikePath, ['key-exchange']), 'value' => $group['key_exchange']];
            }
            foreach ($group['proposals'] ?? [] as $num => $proposal) {
                $propPath = array_merge($ikePath, ['proposal', (string) $num]);
                if (!empty($proposal['encryption'])) {
                    $operations[] = ['action' => 'set', 'path' => array_merge($propPath, ['encryption']), 'value' => $proposal['encryption']];
                }
                if (!empty($proposal['hash'])) {
                    $operations[] = ['action' => 'set', 'path' => array_merge($propPath, ['hash']), 'value' => $proposal['hash']];
                }
                if (!empty($proposal['dh_group'])) {
                    $operations[] = ['action' => 'set', 'path' => array_merge($propPath, ['dh-group']), 'value' => (string) $proposal['dh_group']];
                }
            }
        }

        // Site-to-site peers
        foreach ($request->input('site_to_site', []) as $peerName => $peer) {
            $peerPath = array_merge($basePath, ['site-to-site', 'peer', $peerName]);
            if (!empty($peer['remote_address'])) {
                $operations[] = ['action' => 'set', 'path' => array_merge($peerPath, ['remote-address']), 'value' => $peer['remote_address']];
            }
            if (!empty($peer['ike_group'])) {
                $operations[] = ['action' => 'set', 'path' => array_merge($peerPath, ['ike-group']), 'value' => $peer['ike_group']];
            }
            if (!empty($peer['local_address'])) {
                $operations[] = ['action' => 'set', 'path' => array_merge($peerPath, ['local-address']), 'value' => $peer['local_address']];
            }
            if (!empty($peer['authentication_mode'])) {
                $operations[] = ['action' => 'set', 'path' => array_merge($peerPath, ['authentication', 'mode']), 'value' => $peer['authentication_mode']];
            }
            if (!empty($peer['authentication_pre_shared_secret'])) {
                $operations[] = ['action' => 'set', 'path' => array_merge($peerPath, ['authentication', 'pre-shared-secret']), 'value' => $peer['authentication_pre_shared_secret']];
            }
            foreach ($peer['tunnels'] ?? [] as $tunNum => $tunnel) {
                $tunPath = array_merge($peerPath, ['tunnel', (string) $tunNum]);
                if (!empty($tunnel['esp_group'])) {
                    $operations[] = ['action' => 'set', 'path' => array_merge($tunPath, ['esp-group']), 'value' => $tunnel['esp_group']];
                }
                if (!empty($tunnel['local_prefix'])) {
                    $operations[] = ['action' => 'set', 'path' => array_merge($tunPath, ['local', 'prefix']), 'value' => $tunnel['local_prefix']];
                }
                if (!empty($tunnel['remote_prefix'])) {
                    $operations[] = ['action' => 'set', 'path' => array_merge($tunPath, ['remote', 'prefix']), 'value' => $tunnel['remote_prefix']];
                }
            }
        }

        try {
            $this->applyConfig($operations);
            return redirect()->route('vpn.ipsec')
                ->with('success', 'IPSec configuration updated successfully.');
        } catch (\Exception $e) {
            return back()->with('error', "Failed to update IPSec: {$e->getMessage()}");
        }
    }
}
