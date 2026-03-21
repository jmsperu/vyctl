<?php

namespace App\Http\Controllers\Vpn;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Concerns\InteractsWithVyos;
use Illuminate\Http\Request;
use Inertia\Inertia;

class OpenVpnController extends Controller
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
        $ovpnConfig = [];
        $ovpnStatus = '';
        $error = null;

        try {
            $result = $client->showConfigSafe(['interfaces', 'openvpn']);
            $ovpnConfig = $this->unwrapConfig($result['data'] ?? [], ['interfaces', 'openvpn']);
        } catch (\Exception $e) {
            $error = $e->getMessage();
        }

        if (!is_array($ovpnConfig)) {
            $ovpnConfig = [];
        }

        try {
            $result = $client->show(['openvpn']);
            $ovpnStatus = $result['data'] ?? '';
        } catch (\Exception $e) {
            // Status may not be available
        }

        return Inertia::render('Vpn/OpenVpn', [
            'node' => $node->only('id', 'name', 'host'),
            'ovpnConfig' => $ovpnConfig,
            'ovpnStatus' => is_string($ovpnStatus) ? $ovpnStatus : json_encode($ovpnStatus, JSON_PRETTY_PRINT),
            'error' => $error,
        ]);
    }

    public function store(Request $request)
    {
        $request->validate([
            'interface' => 'required|string|regex:/^vtun\d+$/',
            'mode' => 'required|in:site-to-site,client,server',
            'protocol' => 'nullable|in:udp,tcp-passive,tcp-active',
            'local_port' => 'nullable|integer|min:1|max:65535',
            'remote_port' => 'nullable|integer|min:1|max:65535',
            'remote_host' => 'nullable|string',
            'local_address' => 'nullable|string',
            'remote_address' => 'nullable|string',
            'shared_secret_key' => 'nullable|string',
            'device_type' => 'nullable|in:tun,tap',
            'description' => 'nullable|string|max:255',
            'disable' => 'nullable|boolean',
            'cipher' => 'nullable|string',
            'hash' => 'nullable|in:md5,sha1,sha256,sha384,sha512',
            'tls' => 'nullable|array',
            'server' => 'nullable|array',
        ]);

        $ifName = $request->input('interface');
        $basePath = ['interfaces', 'openvpn', $ifName];
        $operations = [];

        $operations[] = ['action' => 'set', 'path' => array_merge($basePath, ['mode']), 'value' => $request->input('mode')];

        $this->buildOperations($operations, $basePath, $request);

        try {
            $this->applyConfig($operations);
            return redirect()->route('vpn.openvpn')
                ->with('success', "OpenVPN interface '{$ifName}' created successfully.");
        } catch (\Exception $e) {
            return back()->with('error', "Failed to create OpenVPN interface: {$e->getMessage()}");
        }
    }

    public function update(Request $request, string $interface)
    {
        $request->validate([
            'mode' => 'required|in:site-to-site,client,server',
            'protocol' => 'nullable|in:udp,tcp-passive,tcp-active',
            'local_port' => 'nullable|integer|min:1|max:65535',
            'remote_port' => 'nullable|integer|min:1|max:65535',
            'remote_host' => 'nullable|string',
            'local_address' => 'nullable|string',
            'remote_address' => 'nullable|string',
            'shared_secret_key' => 'nullable|string',
            'device_type' => 'nullable|in:tun,tap',
            'description' => 'nullable|string|max:255',
            'disable' => 'nullable|boolean',
            'cipher' => 'nullable|string',
            'hash' => 'nullable|in:md5,sha1,sha256,sha384,sha512',
            'tls' => 'nullable|array',
            'server' => 'nullable|array',
        ]);

        $basePath = ['interfaces', 'openvpn', $interface];
        $operations = [];

        // Delete and recreate
        $operations[] = ['action' => 'delete', 'path' => $basePath];
        $operations[] = ['action' => 'set', 'path' => array_merge($basePath, ['mode']), 'value' => $request->input('mode')];

        $this->buildOperations($operations, $basePath, $request);

        try {
            $this->applyConfig($operations);
            return redirect()->route('vpn.openvpn')
                ->with('success', "OpenVPN interface '{$interface}' updated successfully.");
        } catch (\Exception $e) {
            return back()->with('error', "Failed to update OpenVPN interface: {$e->getMessage()}");
        }
    }

    public function destroy(string $interface)
    {
        $operations = [
            ['action' => 'delete', 'path' => ['interfaces', 'openvpn', $interface]],
        ];

        try {
            $this->applyConfig($operations);
            return redirect()->route('vpn.openvpn')
                ->with('success', "OpenVPN interface '{$interface}' deleted.");
        } catch (\Exception $e) {
            return back()->with('error', "Failed to delete OpenVPN interface: {$e->getMessage()}");
        }
    }

    private function buildOperations(array &$operations, array $basePath, Request $request): void
    {
        $simpleFields = [
            'protocol' => 'protocol',
            'local_port' => 'local-port',
            'remote_port' => 'remote-port',
            'remote_host' => 'remote-host',
            'local_address' => 'local-address',
            'remote_address' => 'remote-address',
            'shared_secret_key' => 'shared-secret-key',
            'device_type' => 'device-type',
            'description' => 'description',
            'hash' => 'hash',
        ];

        foreach ($simpleFields as $inputKey => $configKey) {
            if ($request->filled($inputKey)) {
                $operations[] = [
                    'action' => 'set',
                    'path' => array_merge($basePath, [$configKey]),
                    'value' => (string) $request->input($inputKey),
                ];
            }
        }

        if ($request->input('disable')) {
            $operations[] = ['action' => 'set', 'path' => array_merge($basePath, ['disable'])];
        }

        // Encryption cipher
        if ($request->filled('cipher')) {
            $operations[] = [
                'action' => 'set',
                'path' => array_merge($basePath, ['encryption', 'cipher']),
                'value' => $request->input('cipher'),
            ];
        }

        // TLS settings
        $tls = $request->input('tls', []);
        if (!empty($tls['ca_certificate'])) {
            $operations[] = [
                'action' => 'set',
                'path' => array_merge($basePath, ['tls', 'ca-certificate']),
                'value' => $tls['ca_certificate'],
            ];
        }
        if (!empty($tls['certificate'])) {
            $operations[] = [
                'action' => 'set',
                'path' => array_merge($basePath, ['tls', 'certificate']),
                'value' => $tls['certificate'],
            ];
        }
        if (!empty($tls['dh_params_length'])) {
            $operations[] = [
                'action' => 'set',
                'path' => array_merge($basePath, ['tls', 'dh-params-length']),
                'value' => (string) $tls['dh_params_length'],
            ];
        }

        // Server settings (only for server mode)
        if ($request->input('mode') === 'server') {
            $server = $request->input('server', []);
            if (!empty($server['subnet'])) {
                $operations[] = [
                    'action' => 'set',
                    'path' => array_merge($basePath, ['server', 'subnet']),
                    'value' => $server['subnet'],
                ];
            }
            foreach ($server['push_routes'] ?? [] as $route) {
                if (!empty($route)) {
                    $operations[] = [
                        'action' => 'set',
                        'path' => array_merge($basePath, ['server', 'push-route', $route]),
                    ];
                }
            }
            if (!empty($server['name_server'])) {
                $operations[] = [
                    'action' => 'set',
                    'path' => array_merge($basePath, ['server', 'name-server']),
                    'value' => $server['name_server'],
                ];
            }
            if (!empty($server['domain_name'])) {
                $operations[] = [
                    'action' => 'set',
                    'path' => array_merge($basePath, ['server', 'domain-name']),
                    'value' => $server['domain_name'],
                ];
            }
            if (!empty($server['max_connections'])) {
                $operations[] = [
                    'action' => 'set',
                    'path' => array_merge($basePath, ['server', 'max-connections']),
                    'value' => (string) $server['max_connections'],
                ];
            }
            foreach ($server['clients'] ?? [] as $client) {
                if (!empty($client['name']) && !empty($client['ip'])) {
                    $operations[] = [
                        'action' => 'set',
                        'path' => array_merge($basePath, ['server', 'client', $client['name'], 'ip']),
                        'value' => $client['ip'],
                    ];
                }
            }
        }
    }
}
