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
            $result = $client->showConfig(['interfaces', $type, $name]);
            $config = $result['data'] ?? [];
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
     * Example line:
     * eth0           192.168.1.1/24         u/u    1500   LAN
     */
    protected function parseInterfaceList(string $output): array
    {
        if (empty($output)) {
            return [];
        }

        $lines = explode("\n", trim($output));
        $interfaces = [];
        $currentIf = null;

        foreach ($lines as $line) {
            $trimmed = trim($line);

            // Skip empty lines and header separators
            if (empty($trimmed) || str_starts_with($trimmed, '---') || str_starts_with($trimmed, 'Codes:')) {
                continue;
            }

            // Skip column headers
            if (preg_match('/^Interface\s+IP\s+Address/i', $trimmed)) {
                continue;
            }

            // Main interface line: starts with non-whitespace
            // Format: InterfaceName  IP/Mask  State  Link  Description
            // or:     InterfaceName  -        u/u    1500  Description
            if (preg_match('/^(\S+)\s+(\S+)\s+(\S+)\s+(\S+)\s*(.*)?$/', $trimmed, $m)) {
                $state = $m[3];
                $link = $m[4];

                // Detect status from admin/link state like "u/u", "A/D", "u/D"
                $statusParts = explode('/', $state);
                $adminState = $statusParts[0] ?? '';
                $linkState = $statusParts[1] ?? '';

                // Determine type from interface name
                $type = $this->detectInterfaceType($m[1]);

                $currentIf = [
                    'name' => $m[1],
                    'type' => $type,
                    'ip' => $m[2] === '-' ? '' : $m[2],
                    'state' => $state,
                    'admin_state' => $adminState,
                    'link_state' => $linkState,
                    'mtu' => is_numeric($link) ? (int) $link : $link,
                    'description' => trim($m[5] ?? ''),
                    'mac' => '',
                ];

                $interfaces[] = $currentIf;
            }
            // Additional IP address line (indented)
            elseif (preg_match('/^\s+(\S+\/\d+)/', $trimmed, $m) && !empty($interfaces)) {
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
