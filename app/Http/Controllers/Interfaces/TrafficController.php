<?php

namespace App\Http\Controllers\Interfaces;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Concerns\InteractsWithVyos;
use Inertia\Inertia;

class TrafficController extends Controller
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

        return Inertia::render('Interfaces/Traffic', [
            'node' => $node->only('id', 'name', 'host'),
            'interfaces' => $interfaces,
            'error' => $error,
        ]);
    }

    /**
     * Parse VyOS "show interfaces" text output into structured data.
     */
    protected function parseInterfaceList(string $output): array
    {
        if (empty($output)) {
            return [];
        }

        $lines = explode("\n", trim($output));
        $interfaces = [];

        foreach ($lines as $line) {
            if (empty(trim($line)) || str_starts_with(trim($line), '---') || str_starts_with(trim($line), 'Codes:')) {
                continue;
            }
            if (preg_match('/^Interface\s+IP\s+Address/i', trim($line))) {
                continue;
            }

            if (preg_match('/^(\S+)\s+(\S+)\s+(\S+)\s+(\S+)\s+(\d+)\s+(\S+)\s*(.*)?$/', $line, $m)) {
                $state = $m[6];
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
            } elseif (preg_match('/^\s+(\S+\/\d+)/', $line, $m) && !empty($interfaces)) {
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
