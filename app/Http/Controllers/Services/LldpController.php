<?php

namespace App\Http\Controllers\Services;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Concerns\InteractsWithVyos;
use Illuminate\Http\Request;
use Inertia\Inertia;

class LldpController extends Controller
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
        $lldpConfig = [];
        $neighbors = [];
        $error = null;

        try {
            $result = $client->showConfigSafe(['service', 'lldp']);
            $lldpConfig = $this->unwrapConfig($result['data'] ?? [], ['service', 'lldp']);
        } catch (\Exception $e) {
            $error = $e->getMessage();
        }

        try {
            $result = $client->show(['lldp', 'neighbors']);
            $neighbors = $this->parseNeighbors($result['data'] ?? '');
        } catch (\Exception $e) {
            // Neighbors are optional status info; don't fail the page
            if (!$error) {
                $error = 'Could not fetch LLDP neighbors: ' . $e->getMessage();
            }
        }

        return Inertia::render('Services/Lldp', [
            'node' => $node->only('id', 'name', 'host'),
            'lldpConfig' => $lldpConfig,
            'neighbors' => $neighbors,
            'error' => $error,
        ]);
    }

    public function update(Request $request)
    {
        $request->validate([
            'interfaces' => 'nullable|array',
            'interfaces.*' => 'required|string',
            'management_address' => 'nullable|string|max:255',
            'snmp_enable' => 'boolean',
            'legacy_protocols' => 'nullable|array',
            'legacy_protocols.*' => 'required|string|in:cdp,edp,fdp,sonmp',
        ]);

        $operations = [];
        $basePath = ['service', 'lldp'];

        // Delete existing config and rebuild
        $operations[] = ['action' => 'delete', 'path' => $basePath];

        // Interfaces
        foreach ($request->input('interfaces', []) as $iface) {
            if (empty($iface)) continue;
            $operations[] = [
                'action' => 'set',
                'path' => array_merge($basePath, ['interface', $iface]),
            ];
        }

        // Management address
        if ($request->filled('management_address')) {
            $operations[] = [
                'action' => 'set',
                'path' => array_merge($basePath, ['management-address']),
                'value' => $request->input('management_address'),
            ];
        }

        // SNMP enable
        if ($request->boolean('snmp_enable')) {
            $operations[] = [
                'action' => 'set',
                'path' => array_merge($basePath, ['snmp', 'enable']),
            ];
        }

        // Legacy protocols
        foreach ($request->input('legacy_protocols', []) as $proto) {
            if (empty($proto)) continue;
            $operations[] = [
                'action' => 'set',
                'path' => array_merge($basePath, ['legacy-protocols', $proto]),
            ];
        }

        try {
            $this->applyConfig($operations);
            return redirect()->route('services.lldp')
                ->with('success', 'LLDP configuration updated successfully.');
        } catch (\Exception $e) {
            return back()->with('error', "Failed to update LLDP: {$e->getMessage()}");
        }
    }

    /**
     * Parse the text output of `show lldp neighbors` into a structured array.
     *
     * Example output:
     * Capability Codes: R - Router, B - Bridge, ...
     *
     * Device ID          Local     Proto  Cap   Platform             Port ID
     * ---------          -----     -----  ---   --------             -------
     * switch1.local      eth0      LLDP   BR    Cisco IOS            Gi0/1
     */
    protected function parseNeighbors(string $output): array
    {
        if (empty(trim($output))) {
            return [];
        }

        $lines = explode("\n", $output);
        $neighbors = [];
        $dataStarted = false;

        foreach ($lines as $line) {
            $line = rtrim($line);

            // Skip empty lines
            if (empty(trim($line))) {
                continue;
            }

            // Detect the separator line (dashes) to know data rows follow
            if (preg_match('/^[\s-]+$/', $line)) {
                $dataStarted = true;
                continue;
            }

            // Skip header/capability description lines
            if (!$dataStarted) {
                continue;
            }

            // Parse data rows — columns are whitespace-separated
            // Fields: Device ID, Local, Proto, Cap, Platform, Port ID
            // Platform can contain spaces, so we parse carefully
            $parts = preg_split('/\s{2,}/', trim($line));
            if (count($parts) >= 6) {
                $neighbors[] = [
                    'device_id' => $parts[0],
                    'local_interface' => $parts[1],
                    'protocol' => $parts[2],
                    'capabilities' => $parts[3],
                    'platform' => $parts[4],
                    'port_id' => $parts[5],
                ];
            } elseif (count($parts) >= 4) {
                // Fallback: try single-space split for tightly formatted output
                $words = preg_split('/\s+/', trim($line));
                if (count($words) >= 6) {
                    // Last element is port_id, work backwards
                    $portId = array_pop($words);
                    // Capabilities is typically 1-4 chars right before platform
                    // Device ID is first, Local is second, Proto is third
                    $deviceId = array_shift($words);
                    $localIf = array_shift($words);
                    $proto = array_shift($words);
                    $cap = array_shift($words);
                    // Remaining words are platform
                    $platform = implode(' ', $words);

                    $neighbors[] = [
                        'device_id' => $deviceId,
                        'local_interface' => $localIf,
                        'protocol' => $proto,
                        'capabilities' => $cap,
                        'platform' => $platform,
                        'port_id' => $portId,
                    ];
                }
            }
        }

        return $neighbors;
    }
}
