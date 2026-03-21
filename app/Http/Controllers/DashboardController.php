<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\InteractsWithVyos;
use App\Models\DashboardPreference;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;

class DashboardController extends Controller
{
    use InteractsWithVyos;

    public function __invoke()
    {
        $node = $this->getActiveNode();

        if (!$node) {
            return redirect()->route('nodes.create')
                ->with('success', 'Welcome! Add your first VyOS router to get started.');
        }

        $client = $this->makeClient($node);
        $systemInfo = [];
        $interfaces = [];
        $uptime = null;
        $version = null;
        $bgpSummary = null;
        $error = null;

        try {
            $result = $client->showConfigSafe(['system']);
            $systemInfo = ['data' => $this->unwrapConfig($result['data'] ?? [], ['system'])];
            $showResult = $client->show(['interfaces']);
            $interfaces = $this->parseInterfaceList($showResult['data'] ?? '');
        } catch (\Exception $e) {
            $error = $e->getMessage();
        }

        // Fetch uptime (non-critical)
        try {
            $uptimeResult = $client->show(['system', 'uptime']);
            $uptime = $uptimeResult['data'] ?? null;
        } catch (\Exception $e) {
            // Ignore
        }

        // Fetch version (non-critical)
        try {
            $versionResult = $client->show(['version']);
            $version = $versionResult['data'] ?? null;
        } catch (\Exception $e) {
            // Ignore
        }

        // Fetch BGP summary (optional — not all routers run BGP)
        try {
            $bgpResult = $client->show(['ip', 'bgp', 'summary']);
            $bgpSummary = $bgpResult['data'] ?? null;
        } catch (\Exception $e) {
            // BGP not configured — ignore
        }

        $user = auth()->user();

        return Inertia::render('Dashboard', [
            'node' => $node->only('id', 'name', 'host'),
            'systemInfo' => $systemInfo,
            'interfaces' => $interfaces,
            'uptime' => $uptime,
            'version' => $version,
            'bgpSummary' => $bgpSummary,
            'error' => $error,
            'trial' => $user->trial_expires_at ? [
                'active' => $user->isOnTrial(),
                'expired' => $user->trialExpired(),
                'daysRemaining' => $user->trialDaysRemaining(),
                'expiresAt' => $user->trial_expires_at->toDateString(),
            ] : null,
        ]);
    }

    /**
     * Return real-time system resource stats as JSON (polled by frontend).
     */
    public function stats(): JsonResponse
    {
        $node = $this->getActiveNode();

        if (!$node) {
            return response()->json(['error' => 'No active node'], 404);
        }

        $client = $this->makeClient($node);
        $data = [];

        // Uptime + CPU load (from one call — show system uptime includes load averages)
        try {
            $result = $client->show(['system', 'uptime']);
            $raw = $result['data'] ?? '';
            $data['uptime'] = $raw;
            $data['cpu'] = $this->parseCpuFromUptime($raw);
        } catch (\Exception $e) {
            $data['uptime'] = null;
            $data['cpu'] = ['error' => $e->getMessage()];
        }

        // Memory
        try {
            $result = $client->show(['system', 'memory']);
            $data['memory'] = $this->parseMemory($result['data'] ?? '');
        } catch (\Exception $e) {
            $data['memory'] = ['error' => $e->getMessage()];
        }

        // Storage
        try {
            $result = $client->show(['system', 'storage']);
            $data['storage'] = $this->parseStorage($result['data'] ?? '');
        } catch (\Exception $e) {
            $data['storage'] = ['error' => $e->getMessage()];
        }

        // NTP
        try {
            $result = $client->show(['ntp']);
            $data['ntp'] = $this->parseNtp($result['data'] ?? '');
        } catch (\Exception $e) {
            $data['ntp'] = ['error' => $e->getMessage()];
        }

        return response()->json($data);
    }

    /**
     * Parse CPU load from "show system uptime" output.
     * Format: "Load averages:\n1  minute:   12.0%\n5  minutes:  9.8%\n15 minutes:  9.2%"
     */
    private function parseCpuFromUptime(string $output): array
    {
        $load1 = 0;
        $load5 = 0;
        $load15 = 0;

        if (preg_match('/1\s+minute:\s+([\d.]+)%/', $output, $m)) {
            $load1 = (float) $m[1];
        }
        if (preg_match('/5\s+minutes?:\s+([\d.]+)%/', $output, $m)) {
            $load5 = (float) $m[1];
        }
        if (preg_match('/15\s+minutes?:\s+([\d.]+)%/', $output, $m)) {
            $load15 = (float) $m[1];
        }

        return [
            'percent' => $load1,
            'load1' => $load1,
            'load5' => $load5,
            'load15' => $load15,
        ];
    }

    /**
     * Parse "show system memory" output.
     * VyOS format: "Total: 15.55 GB\nFree: 14.73 GB\nUsed: 836.61 MB\n"
     */
    private function parseMemory(string $output): array
    {
        $values = [];
        foreach (['Total', 'Used', 'Free', 'Buffers', 'Cached'] as $key) {
            if (preg_match('/' . $key . ':\s+([\d.]+)\s*(GB|MB|KB|B)?/i', $output, $m)) {
                $val = (float) $m[1];
                $unit = strtoupper($m[2] ?? 'KB');
                // Normalize to MB
                $values[strtolower($key)] = match ($unit) {
                    'GB' => $val * 1024,
                    'MB' => $val,
                    'KB' => $val / 1024,
                    default => $val / (1024 * 1024),
                };
            }
        }

        if (empty($values) || !isset($values['total'])) {
            return ['error' => 'Could not parse memory output', 'raw' => trim($output)];
        }

        $total = $values['total'];
        $used = $values['used'] ?? 0;
        $percent = $total > 0 ? round(($used / $total) * 100, 1) : 0;

        return [
            'total' => round($total),
            'used' => round($used),
            'free' => round($values['free'] ?? 0),
            'buffers' => round($values['buffers'] ?? 0),
            'cached' => round($values['cached'] ?? 0),
            'percent' => $percent,
            'total_human' => $this->humanizeMemory($total),
            'used_human' => $this->humanizeMemory($used),
        ];
    }

    private function humanizeMemory(float $mb): string
    {
        if ($mb >= 1024) {
            return round($mb / 1024, 1) . ' GB';
        }
        return round($mb) . ' MB';
    }

    /**
     * Parse "show system storage" output (df-like).
     */
    private function parseStorage(string $output): array
    {
        $lines = explode("\n", trim($output));
        $disks = [];

        foreach ($lines as $line) {
            // Match df output: /dev/sda1  20G  4.5G  14G  25%  /
            if (preg_match('/^(\S+)\s+(\S+)\s+(\S+)\s+(\S+)\s+(\d+)%\s+(.+)$/', trim($line), $m)) {
                $disks[] = [
                    'filesystem' => $m[1],
                    'size' => $m[2],
                    'used' => $m[3],
                    'available' => $m[4],
                    'percent' => (int) $m[5],
                    'mounted' => trim($m[6]),
                ];
            }
        }

        // Return root filesystem primarily, or first disk
        $root = collect($disks)->firstWhere('mounted', '/');
        if ($root) {
            return $root;
        }

        return $disks[0] ?? ['error' => 'Could not parse storage output', 'raw' => trim($output)];
    }

    /**
     * Parse "show ntp" output for sync status.
     */
    private function parseNtp(string $output): array
    {
        $synced = false;
        $offset = null;
        $server = null;

        // Look for a line with "*" indicating synced server (ntpq-style)
        if (preg_match('/\*(\S+)/', $output, $m)) {
            $synced = true;
            $server = $m[1];
        }

        // Look for offset value
        if (preg_match('/offset[:\s]+([-\d.]+)/i', $output, $m)) {
            $offset = (float) $m[1];
        }

        // chrony-style: "Leap status : Normal" means synced
        if (preg_match('/Leap status\s*:\s*Normal/i', $output)) {
            $synced = true;
        }
        if (preg_match('/Reference ID\s*:\s*\S+\s*\((\S+)\)/i', $output, $m)) {
            $server = $m[1];
        }
        if (preg_match('/System time\s*:\s*([\d.]+)\s*seconds\s*(slow|fast)/i', $output, $m)) {
            $offset = (float) $m[1];
            if ($m[2] === 'slow') $offset = -$offset;
        }

        // VyOS 2026 chrony sources table: lines with NP > 0 and Offset values mean synced
        // Format: "ec2-34-206-168-146.compu>   7   6   68m  +0.217  0.251  -3376us  138us"
        if (!$synced && preg_match('/\S+>\s+(\d+)\s+\d+\s+\S+\s+\S+\s+\S+\s+([-+]?\S+us|[-+]?\S+ms|[-+]?\S+s)\s/', $output, $m)) {
            if ((int) $m[1] > 0) {
                $synced = true;
                // Extract offset from the first matched source
                $offsetStr = $m[2];
                if (preg_match('/([-+]?[\d.]+)(us|ms|s)/', $offsetStr, $om)) {
                    $val = (float) $om[1];
                    $offset = match($om[2]) {
                        'us' => $val / 1000,
                        'ms' => $val,
                        's' => $val * 1000,
                    };
                }
            }
        }
        // Also match non-truncated chrony source names
        if (!$synced && preg_match('/^\S+\s+(\d+)\s+\d+\s+\d+\w\s+/m', $output, $m)) {
            if ((int) $m[1] > 0) {
                $synced = true;
            }
        }

        return [
            'synced' => $synced,
            'offset' => $offset,
            'server' => $server,
            'raw' => trim($output),
        ];
    }

    /**
     * Parse VyOS "show interfaces" text output into structured data.
     * Reuses the same logic as InterfaceController.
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

    /**
     * Return the current user's dashboard widget preferences as JSON.
     */
    public function preferences(): JsonResponse
    {
        $pref = DashboardPreference::forUser(auth()->id());

        return response()->json([
            'widgets' => $pref->widgets,
            'layout' => $pref->layout,
        ]);
    }

    /**
     * Save the user's dashboard widget preferences.
     */
    public function updatePreferences(Request $request): JsonResponse
    {
        $request->validate([
            'widgets' => 'required|array',
            'widgets.*.id' => 'required|string',
            'widgets.*.label' => 'required|string',
            'widgets.*.visible' => 'required|boolean',
            'widgets.*.size' => 'required|string|in:normal,wide',
            'layout' => 'sometimes|string',
        ]);

        $pref = DashboardPreference::updateOrCreate(
            ['user_id' => auth()->id()],
            [
                'widgets' => $request->input('widgets'),
                'layout' => $request->input('layout', 'default'),
            ]
        );

        return response()->json([
            'success' => true,
            'widgets' => $pref->widgets,
            'layout' => $pref->layout,
        ]);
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
