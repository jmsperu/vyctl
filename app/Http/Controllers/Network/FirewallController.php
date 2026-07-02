<?php

namespace App\Http\Controllers\Network;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Concerns\InteractsWithVyos;
use Illuminate\Http\Request;
use Inertia\Inertia;

class FirewallController extends Controller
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
        $firewallConfig = [];
        $conntrackStats = null;
        $error = null;

        try {
            $result = $client->showConfigSafe(['firewall']);
            $firewallConfig = $this->unwrapConfig($result['data'] ?? [], ['firewall']);
        } catch (\Exception $e) {
            $error = $e->getMessage();
        }

        // Build structured rulesets
        $rulesets = [];
        $families = ['ipv4', 'ipv6'];

        foreach ($families as $family) {
            if (!isset($firewallConfig[$family])) {
                continue;
            }

            // Named chains
            if (isset($firewallConfig[$family]['name']) && is_array($firewallConfig[$family]['name'])) {
                foreach ($firewallConfig[$family]['name'] as $chainName => $chain) {
                    $rules = [];
                    if (isset($chain['rule']) && is_array($chain['rule'])) {
                        foreach ($chain['rule'] as $num => $rule) {
                            $rules[] = [
                                'number' => (int) $num,
                                'action' => $rule['action'] ?? '',
                                'protocol' => $rule['protocol'] ?? 'all',
                                'description' => $rule['description'] ?? '',
                                'log' => isset($rule['log']),
                                'source' => $this->formatRuleEndpoint($rule['source'] ?? []),
                                'destination' => $this->formatRuleEndpoint($rule['destination'] ?? []),
                                'state' => $this->formatRuleState($rule['state'] ?? []),
                            ];
                        }
                        usort($rules, fn($a, $b) => $a['number'] - $b['number']);
                    }
                    $rulesets[] = [
                        'family' => $family,
                        'type' => 'name',
                        'name' => $chainName,
                        'default_action' => $chain['default-action'] ?? 'accept',
                        'description' => $chain['description'] ?? '',
                        'rule_count' => count($rules),
                        'rules' => $rules,
                    ];
                }
            }

            // Hook chains (forward, input, output)
            foreach (['forward', 'input', 'output'] as $hook) {
                if (!isset($firewallConfig[$family][$hook])) {
                    continue;
                }
                $hookConfig = $firewallConfig[$family][$hook];
                $rules = [];
                if (isset($hookConfig['rule']) && is_array($hookConfig['rule'])) {
                    foreach ($hookConfig['rule'] as $num => $rule) {
                        $rules[] = [
                            'number' => (int) $num,
                            'action' => $rule['action'] ?? '',
                            'protocol' => $rule['protocol'] ?? 'all',
                            'description' => $rule['description'] ?? '',
                            'log' => isset($rule['log']),
                            'source' => $this->formatRuleEndpoint($rule['source'] ?? []),
                            'destination' => $this->formatRuleEndpoint($rule['destination'] ?? []),
                            'state' => $this->formatRuleState($rule['state'] ?? []),
                        ];
                    }
                    usort($rules, fn($a, $b) => $a['number'] - $b['number']);
                }
                $rulesets[] = [
                    'family' => $family,
                    'type' => $hook,
                    'name' => $hook,
                    'default_action' => $hookConfig['default-action'] ?? 'accept',
                    'description' => $hookConfig['description'] ?? '',
                    'rule_count' => count($rules),
                    'rules' => $rules,
                ];
            }
        }

        // Groups
        $groups = [];
        if (isset($firewallConfig['group']) && is_array($firewallConfig['group'])) {
            foreach ($firewallConfig['group'] as $type => $typeGroups) {
                if (!is_array($typeGroups)) {
                    continue;
                }
                foreach ($typeGroups as $name => $groupConfig) {
                    $memberKey = match ($type) {
                        'address-group' => 'address',
                        'network-group' => 'network',
                        'port-group' => 'port',
                        'interface-group' => 'interface',
                        default => null,
                    };
                    $members = [];
                    if ($memberKey && isset($groupConfig[$memberKey])) {
                        $members = is_array($groupConfig[$memberKey])
                            ? array_keys($groupConfig[$memberKey])
                            : [$groupConfig[$memberKey]];
                    }
                    $groups[] = [
                        'type' => $type,
                        'name' => $name,
                        'description' => $groupConfig['description'] ?? '',
                        'members' => $members,
                    ];
                }
            }
        }

        // Conntrack stats
        try {
            $statsResult = $client->show(['conntrack', 'statistics']);
            $conntrackStats = $statsResult['data'] ?? null;
            if (!is_string($conntrackStats) && $conntrackStats !== null) {
                $conntrackStats = json_encode($conntrackStats, JSON_PRETTY_PRINT);
            }
        } catch (\Exception $e) {
            // Conntrack stats may not be available
        }

        // Global options
        $globalOptions = $firewallConfig['global-options'] ?? null;

        return Inertia::render('Network/Firewall', [
            'node' => $node->only('id', 'name', 'host'),
            'rulesets' => $rulesets,
            'groups' => $groups,
            'globalOptions' => $globalOptions,
            'conntrackStats' => $conntrackStats,
            'error' => $error,
        ]);
    }

    /**
     * Fetch live firewall statistics.
     */
    public function stats()
    {
        $node = $this->getActiveNode();

        if (!$node) {
            return response()->json(['error' => 'No active node'], 400);
        }

        $client = $this->makeClient($node);

        try {
            $result = $client->show(['firewall', 'statistics']);
            return response()->json([
                'stats' => $result['data'] ?? '',
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'stats' => null,
                'error' => $e->getMessage(),
            ]);
        }
    }

    /**
     * Fetch conntrack table entries.
     */
    public function conntrack()
    {
        $node = $this->getActiveNode();

        if (!$node) {
            return response()->json(['error' => 'No active node'], 400);
        }

        $client = $this->makeClient($node);

        try {
            $statsResult = $client->show(['conntrack', 'statistics']);
            $stats = $statsResult['data'] ?? '';

            $tableResult = $client->show(['conntrack', 'table']);
            $table = $tableResult['data'] ?? '';

            return response()->json([
                'stats' => is_string($stats) ? $stats : json_encode($stats, JSON_PRETTY_PRINT),
                'table' => is_string($table) ? $table : json_encode($table, JSON_PRETTY_PRINT),
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'stats' => null,
                'table' => null,
                'error' => $e->getMessage(),
            ]);
        }
    }

    private function formatRuleEndpoint(array $endpoint): string
    {
        $parts = [];
        if (!empty($endpoint['address'])) {
            $parts[] = $endpoint['address'];
        }
        if (!empty($endpoint['port'])) {
            $parts[] = ':' . $endpoint['port'];
        }
        if (!empty($endpoint['group'])) {
            if (!empty($endpoint['group']['address-group'])) {
                $parts[] = 'group:' . $endpoint['group']['address-group'];
            }
            if (!empty($endpoint['group']['network-group'])) {
                $parts[] = 'net-group:' . $endpoint['group']['network-group'];
            }
            if (!empty($endpoint['group']['port-group'])) {
                $parts[] = 'port-group:' . $endpoint['group']['port-group'];
            }
        }
        return implode('', $parts) ?: 'any';
    }

    private function formatRuleState(array $state): string
    {
        $states = [];
        foreach (['new', 'established', 'related', 'invalid'] as $s) {
            if (array_key_exists($s, $state)) {
                $states[] = $s;
            }
        }
        return implode(', ', $states) ?: '';
    }
}
