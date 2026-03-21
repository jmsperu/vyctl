<?php

namespace App\Http\Controllers\Interfaces;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Concerns\InteractsWithVyos;
use Illuminate\Http\Request;
use Inertia\Inertia;

class InterfaceController extends Controller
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
        $interfaces = [];
        $error = null;

        try {
            $showResult = $client->show(['interfaces']);
            $interfaces = $this->parseInterfaceList($showResult['data'] ?? '');
        } catch (\Exception $e) {
            $error = $e->getMessage();
        }

        return Inertia::render('Interfaces/Index', [
            'node' => $node->only('id', 'name', 'host'),
            'interfaces' => $interfaces,
            'error' => $error,
        ]);
    }

    public function show(string $type, string $name)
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
            $result = $client->showConfigSafe(['interfaces', $type, $name]);
            $config = $this->unwrapConfig($result['data'] ?? [], ['interfaces', $type, $name]);
        } catch (\Exception $e) {
            $error = $e->getMessage();
        }

        return Inertia::render('Interfaces/Edit', [
            'node' => $node->only('id', 'name', 'host'),
            'interfaceType' => $type,
            'interfaceName' => $name,
            'config' => $config,
            'error' => $error,
        ]);
    }

    public function update(Request $request, string $type, string $name)
    {
        $node = $this->getActiveNode();

        if (!$node) {
            return back()->with('error', 'No active node selected.');
        }

        $validated = $request->validate([
            'addresses' => 'nullable|array',
            'addresses.*' => 'string|max:255',
            'description' => 'nullable|string|max:255',
            'mtu' => 'nullable|integer|min:68|max:16000',
            'disabled' => 'nullable|boolean',
            'speed' => 'nullable|string|in:auto,10,100,1000,2500,10000',
            'duplex' => 'nullable|string|in:auto,full,half',
            'offload' => 'nullable|array',
            'listen_port' => 'nullable|integer|min:1|max:65535',
        ]);

        $basePath = ['interfaces', $type, $name];
        $operations = [];
        $client = $this->makeClient($node);

        try {
            // Handle addresses - delete existing, set new
            if (array_key_exists('addresses', $validated)) {
                try {
                    $client->delete(array_merge($basePath, ['address']));
                    $this->audit($node, 'delete', array_merge($basePath, ['address']));
                } catch (\Exception $e) {
                    // Ignore if no addresses exist
                }

                foreach (($validated['addresses'] ?? []) as $addr) {
                    $operations[] = ['action' => 'set', 'path' => array_merge($basePath, ['address']), 'value' => $addr];
                }
            }

            // Description
            if (array_key_exists('description', $validated)) {
                if ($validated['description']) {
                    $operations[] = ['action' => 'set', 'path' => array_merge($basePath, ['description']), 'value' => $validated['description']];
                } else {
                    $operations[] = ['action' => 'delete', 'path' => array_merge($basePath, ['description'])];
                }
            }

            // MTU
            if (array_key_exists('mtu', $validated)) {
                if ($validated['mtu']) {
                    $operations[] = ['action' => 'set', 'path' => array_merge($basePath, ['mtu']), 'value' => (string) $validated['mtu']];
                } else {
                    $operations[] = ['action' => 'delete', 'path' => array_merge($basePath, ['mtu'])];
                }
            }

            // Disable/Enable
            if (array_key_exists('disabled', $validated)) {
                if ($validated['disabled']) {
                    $operations[] = ['action' => 'set', 'path' => array_merge($basePath, ['disable'])];
                } else {
                    $operations[] = ['action' => 'delete', 'path' => array_merge($basePath, ['disable'])];
                }
            }

            // Ethernet-specific: speed, duplex
            if ($type === 'ethernet') {
                if (!empty($validated['speed'])) {
                    $operations[] = ['action' => 'set', 'path' => array_merge($basePath, ['speed']), 'value' => $validated['speed']];
                }
                if (!empty($validated['duplex'])) {
                    $operations[] = ['action' => 'set', 'path' => array_merge($basePath, ['duplex']), 'value' => $validated['duplex']];
                }
                if (!empty($validated['offload'])) {
                    foreach ($validated['offload'] as $offloadType => $enabled) {
                        if ($enabled) {
                            $operations[] = ['action' => 'set', 'path' => array_merge($basePath, ['offload', $offloadType])];
                        } else {
                            $operations[] = ['action' => 'delete', 'path' => array_merge($basePath, ['offload', $offloadType])];
                        }
                    }
                }
            }

            // WireGuard-specific: listen-port
            if ($type === 'wireguard' && !empty($validated['listen_port'])) {
                $operations[] = ['action' => 'set', 'path' => array_merge($basePath, ['port']), 'value' => (string) $validated['listen_port']];
            }

            if (!empty($operations)) {
                $this->applyConfig($operations);
            }

            return back()->with('success', "Interface {$type} {$name} updated successfully.");
        } catch (\Exception $e) {
            return back()->with('error', "Failed to update interface: {$e->getMessage()}");
        }
    }

    /**
     * Parse VyOS "show interfaces" text output into structured data.
     *
     * Format:
     * Interface    IP Address        MAC                VRF        MTU  S/L    Description
     * eth0         -                 7c:5a:1c:57:8a:01  default   1500  u/u
     * eth0.3600    192.0.2.155/31  7c:5a:1c:57:8a:01  default   1500  u/u
     */
    protected function parseInterfaceList(string $output): array
    {
        if (empty($output)) {
            return [];
        }

        $lines = explode("\n", trim($output));
        $interfaces = [];

        foreach ($lines as $line) {
            // Skip empty lines, headers, separators
            if (empty(trim($line)) || str_starts_with(trim($line), '---') || str_starts_with(trim($line), 'Codes:')) {
                continue;
            }
            if (preg_match('/^Interface\s+IP\s+Address/i', trim($line))) {
                continue;
            }

            // Main interface line: Interface  IP  MAC  VRF  MTU  S/L  Description
            if (preg_match('/^(\S+)\s+(\S+)\s+(\S+)\s+(\S+)\s+(\d+)\s+(\S+)\s*(.*)?$/', $line, $m)) {
                $state = $m[6]; // e.g. "u/u", "u/D", "A/D"
                $type = $this->detectInterfaceType($m[1]);

                $interfaces[] = [
                    'name' => $m[1],
                    'type' => $type,
                    'ip' => $m[2] === '-' ? '' : $m[2],
                    'mac' => $m[3] === 'n/a' ? '' : $m[3],
                    'vrf' => $m[4],
                    'mtu' => (int) $m[5],
                    'state' => $state,
                    'description' => trim($m[7] ?? ''),
                ];
            }
            // Additional IP address line (indented, e.g. "             192.0.2.161/28")
            elseif (preg_match('/^\s+(\S+\/\d+)/', $line, $m) && !empty($interfaces)) {
                $lastIdx = count($interfaces) - 1;
                if ($interfaces[$lastIdx]['ip']) {
                    $interfaces[$lastIdx]['ip'] .= ', ' . $m[1];
                } else {
                    $interfaces[$lastIdx]['ip'] = $m[1];
                }
            }
        }

        return $interfaces;
    }

    /**
     * Return interface counters as JSON for polling.
     *
     * Calls "show interfaces counters" and parses the tabular output.
     */
    public function counters()
    {
        $node = $this->getActiveNode();

        if (!$node) {
            return response()->json(['error' => 'No active node'], 404);
        }

        $client = $this->makeClient($node);

        try {
            $result = $client->show(['interfaces', 'counters']);
            $data = $this->parseCounters($result['data'] ?? '');

            return response()->json($data);
        } catch (\Exception $e) {
            return response()->json(['error' => $e->getMessage()], 500);
        }
    }

    /**
     * Parse "show interfaces counters" text output.
     *
     * Expected format:
     * Interface    Rx Packets    Rx Bytes    Tx Packets    Tx Bytes
     * ---------    ----------    --------    ----------    --------
     * eth0         1234567       987654321   876543        123456789
     */
    protected function parseCounters(string $output): array
    {
        if (empty($output)) {
            return [];
        }

        $lines = explode("\n", trim($output));
        $counters = [];

        foreach ($lines as $line) {
            $trimmed = trim($line);

            // Skip empty lines, headers, separators
            if (empty($trimmed) || str_starts_with($trimmed, '---') || str_starts_with($trimmed, '===')) {
                continue;
            }
            if (preg_match('/^Interface\s+/i', $trimmed)) {
                continue;
            }

            // Data row: Interface  RxPkts  RxBytes  TxPkts  TxBytes
            if (preg_match('/^(\S+)\s+(\d+)\s+(\d+)\s+(\d+)\s+(\d+)/', $trimmed, $m)) {
                $counters[] = [
                    'name' => $m[1],
                    'rx_packets' => (int) $m[2],
                    'rx_bytes' => (int) $m[3],
                    'tx_packets' => (int) $m[4],
                    'tx_bytes' => (int) $m[5],
                ];
            }
        }

        return $counters;
    }

    protected function detectInterfaceType(string $name): string
    {
        if (preg_match('/^eth\d/', $name)) return 'ethernet';
        if (preg_match('/^bond\d/', $name)) return 'bonding';
        if (preg_match('/^br\d/', $name)) return 'bridge';
        if (preg_match('/^dum\d/', $name)) return 'dummy';
        if (str_starts_with($name, 'lo')) return 'loopback';
        if (preg_match('/^tun\d/', $name)) return 'tunnel';
        if (preg_match('/^vti\d/', $name)) return 'vti';
        if (preg_match('/^wg\d/', $name)) return 'wireguard';
        if (str_contains($name, '.')) return 'vlan';
        if (preg_match('/^vtun\d/', $name)) return 'openvpn';
        if (preg_match('/^wlan\d/', $name)) return 'wireless';
        if (preg_match('/^peth\d/', $name)) return 'pseudo-ethernet';
        return 'ethernet';
    }
}
