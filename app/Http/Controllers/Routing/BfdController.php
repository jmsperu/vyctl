<?php

namespace App\Http\Controllers\Routing;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Concerns\InteractsWithVyos;
use Illuminate\Http\Request;
use Inertia\Inertia;

class BfdController extends Controller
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
        $bfdConfig = [];
        $peerStatus = [];
        $error = null;

        try {
            $result = $client->showConfigSafe(['protocols', 'bfd']);
            $bfdConfig = $this->unwrapConfig($result['data'] ?? [], ['protocols', 'bfd']);
        } catch (\Exception $e) {
            $bfdConfig = [];
        }

        try {
            $statusResult = $client->show(['bfd', 'peers']);
            $peerStatus = $this->parseBfdPeers($statusResult['data'] ?? null);
        } catch (\Exception) {
        }

        // Parse peers config
        $peers = [];
        if (isset($bfdConfig['peer']) && is_array($bfdConfig['peer'])) {
            foreach ($bfdConfig['peer'] as $address => $peerConfig) {
                $peers[] = [
                    'address' => $address,
                    'source_address' => $peerConfig['source']['address'] ?? '',
                    'source_interface' => $peerConfig['source']['interface'] ?? '',
                    'rx_interval' => $peerConfig['interval']['receive'] ?? '',
                    'tx_interval' => $peerConfig['interval']['transmit'] ?? '',
                    'multiplier' => $peerConfig['multiplier'] ?? '',
                    'multihop' => isset($peerConfig['multihop']),
                    'minimum_ttl' => $peerConfig['minimum-ttl'] ?? '',
                    'echo_mode' => isset($peerConfig['echo-mode']),
                    'passive' => isset($peerConfig['passive']),
                    'shutdown' => isset($peerConfig['shutdown']),
                    'profile' => $peerConfig['profile'] ?? '',
                ];
            }
        }

        // Parse profiles config
        $profiles = [];
        if (isset($bfdConfig['profile']) && is_array($bfdConfig['profile'])) {
            foreach ($bfdConfig['profile'] as $name => $profileConfig) {
                $profiles[] = [
                    'name' => $name,
                    'rx_interval' => $profileConfig['interval']['receive'] ?? '',
                    'tx_interval' => $profileConfig['interval']['transmit'] ?? '',
                    'multiplier' => $profileConfig['multiplier'] ?? '',
                    'echo_mode' => isset($profileConfig['echo-mode']),
                    'passive' => isset($profileConfig['passive']),
                    'minimum_ttl' => $profileConfig['minimum-ttl'] ?? '',
                ];
            }
        }

        return Inertia::render('Routing/Bfd', [
            'node' => $node->only('id', 'name', 'host'),
            'peers' => $peers,
            'profiles' => $profiles,
            'peerStatus' => $peerStatus,
            'error' => $error,
        ]);
    }

    public function store(Request $request)
    {
        $request->validate([
            'peers' => 'nullable|array',
            'peers.*.address' => 'required|string',
            'profiles' => 'nullable|array',
            'profiles.*.name' => 'required|string',
        ]);

        $node = $this->getActiveNode();
        $client = $this->makeClient($node);

        try {
            // Delete existing BFD config and rebuild
            try {
                $client->delete(['protocols', 'bfd']);
            } catch (\Exception) {
                // May not exist yet
            }

            // Set peers
            foreach ($request->input('peers', []) as $peer) {
                $address = $peer['address'];
                $basePath = ['protocols', 'bfd', 'peer', $address];

                $client->set($basePath);

                if (!empty($peer['source_address'])) {
                    $client->set(array_merge($basePath, ['source', 'address']), $peer['source_address']);
                }
                if (!empty($peer['source_interface'])) {
                    $client->set(array_merge($basePath, ['source', 'interface']), $peer['source_interface']);
                }
                if (!empty($peer['rx_interval'])) {
                    $client->set(array_merge($basePath, ['interval', 'receive']), (string) $peer['rx_interval']);
                }
                if (!empty($peer['tx_interval'])) {
                    $client->set(array_merge($basePath, ['interval', 'transmit']), (string) $peer['tx_interval']);
                }
                if (!empty($peer['multiplier'])) {
                    $client->set(array_merge($basePath, ['multiplier']), (string) $peer['multiplier']);
                }
                if (!empty($peer['multihop'])) {
                    $client->set(array_merge($basePath, ['multihop']));
                }
                if (!empty($peer['minimum_ttl'])) {
                    $client->set(array_merge($basePath, ['minimum-ttl']), (string) $peer['minimum_ttl']);
                }
                if (!empty($peer['echo_mode'])) {
                    $client->set(array_merge($basePath, ['echo-mode']));
                }
                if (!empty($peer['passive'])) {
                    $client->set(array_merge($basePath, ['passive']));
                }
                if (!empty($peer['shutdown'])) {
                    $client->set(array_merge($basePath, ['shutdown']));
                }
                if (!empty($peer['profile'])) {
                    $client->set(array_merge($basePath, ['profile']), $peer['profile']);
                }
            }

            // Set profiles
            foreach ($request->input('profiles', []) as $profile) {
                $name = $profile['name'];
                $basePath = ['protocols', 'bfd', 'profile', $name];

                $client->set($basePath);

                if (!empty($profile['rx_interval'])) {
                    $client->set(array_merge($basePath, ['interval', 'receive']), (string) $profile['rx_interval']);
                }
                if (!empty($profile['tx_interval'])) {
                    $client->set(array_merge($basePath, ['interval', 'transmit']), (string) $profile['tx_interval']);
                }
                if (!empty($profile['multiplier'])) {
                    $client->set(array_merge($basePath, ['multiplier']), (string) $profile['multiplier']);
                }
                if (!empty($profile['echo_mode'])) {
                    $client->set(array_merge($basePath, ['echo-mode']));
                }
                if (!empty($profile['passive'])) {
                    $client->set(array_merge($basePath, ['passive']));
                }
                if (!empty($profile['minimum_ttl'])) {
                    $client->set(array_merge($basePath, ['minimum-ttl']), (string) $profile['minimum_ttl']);
                }
            }

            $client->save();
            $this->audit($node, 'set', ['protocols', 'bfd']);

            return back()->with('success', 'BFD configuration updated.');
        } catch (\Exception $e) {
            return back()->with('error', "Failed to update BFD: {$e->getMessage()}");
        }
    }

    public function destroy(string $peer)
    {
        $node = $this->getActiveNode();
        $client = $this->makeClient($node);

        try {
            $client->delete(['protocols', 'bfd', 'peer', $peer]);
            $client->save();
            $this->audit($node, 'delete', ['protocols', 'bfd', 'peer', $peer]);

            return back()->with('success', "BFD peer {$peer} removed.");
        } catch (\Exception $e) {
            return back()->with('error', "Failed to remove BFD peer: {$e->getMessage()}");
        }
    }

    private function parseBfdPeers(?string $output): array
    {
        if (!$output) {
            return [];
        }

        // Try JSON first
        $json = json_decode($output, true);
        if (is_array($json)) {
            $peers = [];
            foreach ($json as $item) {
                $peers[] = [
                    'peer' => $item['peer'] ?? $item['remote'] ?? '',
                    'local' => $item['local'] ?? '',
                    'status' => $item['status'] ?? $item['state'] ?? '',
                    'uptime' => $item['uptime'] ?? '',
                    'rx_interval' => $item['receive-interval'] ?? $item['rx_interval'] ?? '',
                    'tx_interval' => $item['transmit-interval'] ?? $item['tx_interval'] ?? '',
                ];
            }
            return $peers;
        }

        // Parse text output
        $peers = [];
        $lines = explode("\n", $output);
        foreach ($lines as $line) {
            $line = trim($line);
            $parts = preg_split('/\s+/', $line);
            if (count($parts) >= 4 && filter_var($parts[0], FILTER_VALIDATE_IP)) {
                $peers[] = [
                    'peer' => $parts[0],
                    'local' => $parts[1] ?? '',
                    'status' => $parts[2] ?? '',
                    'uptime' => $parts[3] ?? '',
                    'rx_interval' => $parts[4] ?? '',
                    'tx_interval' => $parts[5] ?? '',
                ];
            }
        }

        return $peers;
    }
}
