<?php

namespace App\Http\Controllers\Network;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Concerns\InteractsWithVyos;
use Illuminate\Http\Request;
use Inertia\Inertia;

class VpnController extends Controller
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
        $error = null;

        // WireGuard
        $wireguardInterfaces = [];
        try {
            $result = $client->showConfigSafe(['interfaces', 'wireguard']);
            $wgConfig = $this->unwrapConfig($result['data'] ?? [], ['interfaces', 'wireguard']);
            if (is_array($wgConfig)) {
                foreach ($wgConfig as $ifName => $config) {
                    $peers = [];
                    if (isset($config['peer']) && is_array($config['peer'])) {
                        foreach ($config['peer'] as $peerName => $peerConfig) {
                            $allowedIps = [];
                            if (isset($peerConfig['allowed-ips'])) {
                                if (is_string($peerConfig['allowed-ips'])) {
                                    $allowedIps = [$peerConfig['allowed-ips']];
                                } elseif (is_array($peerConfig['allowed-ips'])) {
                                    $allowedIps = array_keys($peerConfig['allowed-ips']);
                                }
                            }
                            $peers[] = [
                                'name' => $peerName,
                                'public_key' => $peerConfig['public-key'] ?? '',
                                'allowed_ips' => $allowedIps,
                                'endpoint' => $peerConfig['endpoint'] ?? '',
                                'persistent_keepalive' => $peerConfig['persistent-keepalive'] ?? '',
                            ];
                        }
                    }
                    $wireguardInterfaces[] = [
                        'name' => $ifName,
                        'address' => $config['address'] ?? '',
                        'port' => $config['port'] ?? '',
                        'description' => $config['description'] ?? '',
                        'peers' => $peers,
                    ];
                }
            }
        } catch (\Exception $e) {
            // WireGuard may not be configured
        }

        // OpenVPN
        $openvpnInterfaces = [];
        try {
            $result = $client->showConfigSafe(['interfaces', 'openvpn']);
            $ovpnConfig = $this->unwrapConfig($result['data'] ?? [], ['interfaces', 'openvpn']);
            if (is_array($ovpnConfig)) {
                foreach ($ovpnConfig as $ifName => $config) {
                    $openvpnInterfaces[] = [
                        'name' => $ifName,
                        'mode' => $config['mode'] ?? '',
                        'protocol' => $config['protocol'] ?? 'udp',
                        'local_port' => $config['local-port'] ?? '',
                        'remote_host' => $config['remote-host'] ?? '',
                        'remote_port' => $config['remote-port'] ?? '',
                        'local_address' => $config['local-address'] ?? '',
                        'remote_address' => $config['remote-address'] ?? '',
                        'description' => $config['description'] ?? '',
                        'disabled' => isset($config['disable']),
                        'device_type' => $config['device-type'] ?? 'tun',
                    ];
                }
            }
        } catch (\Exception $e) {
            // OpenVPN may not be configured
        }

        // IPsec
        $ipsecPeers = [];
        $ipsecConfig = [];
        try {
            $result = $client->showConfigSafe(['vpn', 'ipsec']);
            $ipsecConfig = $this->unwrapConfig($result['data'] ?? [], ['vpn', 'ipsec']);
            if (is_array($ipsecConfig) && isset($ipsecConfig['site-to-site']['peer'])) {
                foreach ($ipsecConfig['site-to-site']['peer'] as $peerName => $peer) {
                    $tunnels = [];
                    if (isset($peer['tunnel']) && is_array($peer['tunnel'])) {
                        foreach ($peer['tunnel'] as $tunNum => $tunnel) {
                            $tunnels[] = [
                                'number' => $tunNum,
                                'esp_group' => $tunnel['esp-group'] ?? '',
                                'local_prefix' => $tunnel['local']['prefix'] ?? '',
                                'remote_prefix' => $tunnel['remote']['prefix'] ?? '',
                            ];
                        }
                    }
                    $ipsecPeers[] = [
                        'name' => $peerName,
                        'remote_address' => $peer['remote-address'] ?? '',
                        'local_address' => $peer['local-address'] ?? '',
                        'ike_group' => $peer['ike-group'] ?? '',
                        'authentication_mode' => $peer['authentication']['mode'] ?? '',
                        'tunnels' => $tunnels,
                    ];
                }
            }
        } catch (\Exception $e) {
            // IPsec may not be configured
        }

        // Operational status strings
        $wgStatus = '';
        try {
            $result = $client->show(['interfaces', 'wireguard']);
            $wgStatus = $result['data'] ?? '';
            if (!is_string($wgStatus)) {
                $wgStatus = json_encode($wgStatus, JSON_PRETTY_PRINT);
            }
        } catch (\Exception $e) {
        }

        $ipsecStatus = '';
        try {
            $result = $client->show(['vpn', 'ipsec', 'sa']);
            $ipsecStatus = $result['data'] ?? '';
            if (!is_string($ipsecStatus)) {
                $ipsecStatus = json_encode($ipsecStatus, JSON_PRETTY_PRINT);
            }
        } catch (\Exception $e) {
        }

        $ovpnStatus = '';
        try {
            $result = $client->show(['openvpn']);
            $ovpnStatus = $result['data'] ?? '';
            if (!is_string($ovpnStatus)) {
                $ovpnStatus = json_encode($ovpnStatus, JSON_PRETTY_PRINT);
            }
        } catch (\Exception $e) {
        }

        return Inertia::render('Network/Vpn', [
            'node' => $node->only('id', 'name', 'host'),
            'wireguardInterfaces' => $wireguardInterfaces,
            'openvpnInterfaces' => $openvpnInterfaces,
            'ipsecPeers' => $ipsecPeers,
            'wgStatus' => $wgStatus,
            'ipsecStatus' => $ipsecStatus,
            'ovpnStatus' => $ovpnStatus,
            'error' => $error,
        ]);
    }

    /**
     * Fetch live WireGuard peer status.
     */
    public function wireguardStatus()
    {
        $node = $this->getActiveNode();

        if (!$node) {
            return response()->json(['error' => 'No active node'], 400);
        }

        $client = $this->makeClient($node);

        try {
            $result = $client->show(['interfaces', 'wireguard']);
            $raw = $result['data'] ?? '';
            if (!is_string($raw)) {
                $raw = json_encode($raw, JSON_PRETTY_PRINT);
            }

            $peers = $this->parseWireGuardStatus($raw);

            return response()->json([
                'peers' => $peers,
                'raw' => $raw,
            ]);
        } catch (\Exception $e) {
            return response()->json(['peers' => [], 'raw' => '', 'error' => $e->getMessage()]);
        }
    }

    /**
     * Fetch live IPsec SA status.
     */
    public function ipsecStatus()
    {
        $node = $this->getActiveNode();

        if (!$node) {
            return response()->json(['error' => 'No active node'], 400);
        }

        $client = $this->makeClient($node);

        try {
            $result = $client->show(['vpn', 'ipsec', 'sa']);
            $data = $result['data'] ?? '';
            if (!is_string($data)) {
                $data = json_encode($data, JSON_PRETTY_PRINT);
            }

            return response()->json(['status' => $data]);
        } catch (\Exception $e) {
            return response()->json(['status' => null, 'error' => $e->getMessage()]);
        }
    }

    protected function parseWireGuardStatus(string $output): array
    {
        $peers = [];
        $currentInterface = null;
        $currentPeer = null;

        foreach (explode("\n", $output) as $line) {
            $trimmed = trim($line);

            if (preg_match('/^interface:\s*(.+)$/', $trimmed, $m)) {
                $currentInterface = $m[1];
                $currentPeer = null;
                continue;
            }

            if (preg_match('/^peer:\s*(.+)$/', $trimmed, $m)) {
                if ($currentPeer !== null) {
                    $peers[] = $currentPeer;
                }
                $currentPeer = [
                    'interface' => $currentInterface,
                    'public_key' => $m[1],
                    'endpoint' => null,
                    'allowed_ips' => null,
                    'latest_handshake' => null,
                    'transfer_rx' => null,
                    'transfer_tx' => null,
                ];
                continue;
            }

            if ($currentPeer === null) {
                continue;
            }

            if (preg_match('/^endpoint:\s*(.+)$/', $trimmed, $m)) {
                $currentPeer['endpoint'] = $m[1];
            } elseif (preg_match('/^allowed ips:\s*(.+)$/', $trimmed, $m)) {
                $currentPeer['allowed_ips'] = $m[1];
            } elseif (preg_match('/^latest handshake:\s*(.+)$/', $trimmed, $m)) {
                $currentPeer['latest_handshake'] = $m[1];
            } elseif (preg_match('/^transfer:\s*(.+)\s+received,\s*(.+)\s+sent$/i', $trimmed, $m)) {
                $currentPeer['transfer_rx'] = $m[1];
                $currentPeer['transfer_tx'] = $m[2];
            }
        }

        if ($currentPeer !== null) {
            $peers[] = $currentPeer;
        }

        return $peers;
    }
}
