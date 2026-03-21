<?php

namespace App\Http\Controllers\Services;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Concerns\InteractsWithVyos;
use Illuminate\Http\Request;
use Inertia\Inertia;

class LoadBalancingController extends Controller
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
        $wanConfig = [];
        $error = null;

        try {
            $result = $client->showConfigSafe(['load-balancing', 'wan']);
            $wanConfig = $this->unwrapConfig($result['data'] ?? [], ['load-balancing', 'wan']);
        } catch (\Exception $e) {
            $error = $e->getMessage();
        }

        return Inertia::render('Services/LoadBalancing', [
            'node' => $node->only('id', 'name', 'host'),
            'wanConfig' => $wanConfig,
            'error' => $error,
        ]);
    }

    public function update(Request $request)
    {
        $request->validate([
            'interface_health' => 'nullable|array',
            'interface_health.*.name' => 'required|string',
            'interface_health.*.nexthop' => 'required|string',
            'interface_health.*.failure_count' => 'nullable|integer|min:1',
            'interface_health.*.success_count' => 'nullable|integer|min:1',
            'interface_health.*.tests' => 'nullable|array',
            'interface_health.*.tests.*.id' => 'required|string',
            'interface_health.*.tests.*.type' => 'required|string|in:ping,user-defined',
            'interface_health.*.tests.*.target' => 'nullable|string',
            'interface_health.*.tests.*.resp_time' => 'nullable|integer|min:1',
            'interface_health.*.tests.*.ttl_limit' => 'nullable|integer|min:1',
            'interface_health.*.tests.*.test_script' => 'nullable|string',
            'rules' => 'nullable|array',
            'rules.*.number' => 'required|integer|min:1',
            'rules.*.description' => 'nullable|string|max:255',
            'rules.*.protocol' => 'nullable|string',
            'rules.*.inbound_interface' => 'nullable|string',
            'rules.*.failover' => 'nullable|boolean',
            'rules.*.exclude' => 'nullable|boolean',
            'rules.*.source_address' => 'nullable|string',
            'rules.*.source_port' => 'nullable|string',
            'rules.*.destination_address' => 'nullable|string',
            'rules.*.destination_port' => 'nullable|string',
            'rules.*.interfaces' => 'nullable|array',
            'rules.*.interfaces.*.name' => 'required|string',
            'rules.*.interfaces.*.weight' => 'nullable|integer|min:1',
            'rules.*.limit_burst' => 'nullable|integer|min:1',
            'rules.*.limit_period' => 'nullable|string',
            'rules.*.limit_rate' => 'nullable|string',
            'rules.*.limit_threshold' => 'nullable|string|in:above,below',
            'sticky_connections_inbound' => 'nullable|boolean',
            'disable_source_nat' => 'nullable|boolean',
            'enable_local_traffic' => 'nullable|boolean',
            'flush_connections' => 'nullable|boolean',
        ]);

        $operations = [];

        // Delete existing config first
        $operations[] = ['action' => 'delete', 'path' => ['load-balancing', 'wan']];

        $basePath = ['load-balancing', 'wan'];

        // Global options
        if ($request->boolean('sticky_connections_inbound')) {
            $operations[] = ['action' => 'set', 'path' => array_merge($basePath, ['sticky-connections', 'inbound'])];
        }
        if ($request->boolean('disable_source_nat')) {
            $operations[] = ['action' => 'set', 'path' => array_merge($basePath, ['disable-source-nat'])];
        }
        if ($request->boolean('enable_local_traffic')) {
            $operations[] = ['action' => 'set', 'path' => array_merge($basePath, ['enable-local-traffic'])];
        }
        if ($request->boolean('flush_connections')) {
            $operations[] = ['action' => 'set', 'path' => array_merge($basePath, ['flush-connections'])];
        }

        // Interface health checks
        foreach ($request->input('interface_health', []) as $iface) {
            $ifPath = array_merge($basePath, ['interface-health', $iface['name']]);

            $operations[] = [
                'action' => 'set',
                'path' => array_merge($ifPath, ['nexthop']),
                'value' => $iface['nexthop'],
            ];

            if (!empty($iface['failure_count'])) {
                $operations[] = [
                    'action' => 'set',
                    'path' => array_merge($ifPath, ['failure-count']),
                    'value' => (string) $iface['failure_count'],
                ];
            }

            if (!empty($iface['success_count'])) {
                $operations[] = [
                    'action' => 'set',
                    'path' => array_merge($ifPath, ['success-count']),
                    'value' => (string) $iface['success_count'],
                ];
            }

            foreach ($iface['tests'] ?? [] as $test) {
                $testPath = array_merge($ifPath, ['test', $test['id']]);

                $operations[] = [
                    'action' => 'set',
                    'path' => array_merge($testPath, ['type']),
                    'value' => $test['type'],
                ];

                if (!empty($test['target'])) {
                    $operations[] = [
                        'action' => 'set',
                        'path' => array_merge($testPath, ['target']),
                        'value' => $test['target'],
                    ];
                }

                if (!empty($test['resp_time'])) {
                    $operations[] = [
                        'action' => 'set',
                        'path' => array_merge($testPath, ['resp-time']),
                        'value' => (string) $test['resp_time'],
                    ];
                }

                if (!empty($test['ttl_limit'])) {
                    $operations[] = [
                        'action' => 'set',
                        'path' => array_merge($testPath, ['ttl-limit']),
                        'value' => (string) $test['ttl_limit'],
                    ];
                }

                if (!empty($test['test_script'])) {
                    $operations[] = [
                        'action' => 'set',
                        'path' => array_merge($testPath, ['test-script']),
                        'value' => $test['test_script'],
                    ];
                }
            }
        }

        // Rules
        foreach ($request->input('rules', []) as $rule) {
            $ruleNum = (string) $rule['number'];
            $rulePath = array_merge($basePath, ['rule', $ruleNum]);

            if (!empty($rule['description'])) {
                $operations[] = [
                    'action' => 'set',
                    'path' => array_merge($rulePath, ['description']),
                    'value' => $rule['description'],
                ];
            }

            if (!empty($rule['protocol'])) {
                $operations[] = [
                    'action' => 'set',
                    'path' => array_merge($rulePath, ['protocol']),
                    'value' => $rule['protocol'],
                ];
            }

            if (!empty($rule['inbound_interface'])) {
                $operations[] = [
                    'action' => 'set',
                    'path' => array_merge($rulePath, ['inbound-interface']),
                    'value' => $rule['inbound_interface'],
                ];
            }

            if (!empty($rule['failover'])) {
                $operations[] = [
                    'action' => 'set',
                    'path' => array_merge($rulePath, ['failover']),
                ];
            }

            if (!empty($rule['exclude'])) {
                $operations[] = [
                    'action' => 'set',
                    'path' => array_merge($rulePath, ['exclude']),
                ];
            }

            // Source
            if (!empty($rule['source_address'])) {
                $operations[] = [
                    'action' => 'set',
                    'path' => array_merge($rulePath, ['source', 'address']),
                    'value' => $rule['source_address'],
                ];
            }
            if (!empty($rule['source_port'])) {
                $operations[] = [
                    'action' => 'set',
                    'path' => array_merge($rulePath, ['source', 'port']),
                    'value' => $rule['source_port'],
                ];
            }

            // Destination
            if (!empty($rule['destination_address'])) {
                $operations[] = [
                    'action' => 'set',
                    'path' => array_merge($rulePath, ['destination', 'address']),
                    'value' => $rule['destination_address'],
                ];
            }
            if (!empty($rule['destination_port'])) {
                $operations[] = [
                    'action' => 'set',
                    'path' => array_merge($rulePath, ['destination', 'port']),
                    'value' => $rule['destination_port'],
                ];
            }

            // Interfaces with weights
            foreach ($rule['interfaces'] ?? [] as $ruleIface) {
                $ifacePath = array_merge($rulePath, ['interface', $ruleIface['name']]);
                if (!empty($ruleIface['weight'])) {
                    $operations[] = [
                        'action' => 'set',
                        'path' => array_merge($ifacePath, ['weight']),
                        'value' => (string) $ruleIface['weight'],
                    ];
                } else {
                    // Set the interface node even without weight
                    $operations[] = [
                        'action' => 'set',
                        'path' => $ifacePath,
                    ];
                }
            }

            // Limit
            if (!empty($rule['limit_burst'])) {
                $operations[] = [
                    'action' => 'set',
                    'path' => array_merge($rulePath, ['limit', 'burst']),
                    'value' => (string) $rule['limit_burst'],
                ];
            }
            if (!empty($rule['limit_period'])) {
                $operations[] = [
                    'action' => 'set',
                    'path' => array_merge($rulePath, ['limit', 'period']),
                    'value' => $rule['limit_period'],
                ];
            }
            if (!empty($rule['limit_rate'])) {
                $operations[] = [
                    'action' => 'set',
                    'path' => array_merge($rulePath, ['limit', 'rate']),
                    'value' => $rule['limit_rate'],
                ];
            }
            if (!empty($rule['limit_threshold'])) {
                $operations[] = [
                    'action' => 'set',
                    'path' => array_merge($rulePath, ['limit', 'threshold']),
                    'value' => $rule['limit_threshold'],
                ];
            }
        }

        try {
            $this->applyConfig($operations);
            return redirect()->route('services.load-balancing')
                ->with('success', 'WAN Load Balancing configuration updated successfully.');
        } catch (\Exception $e) {
            return back()->with('error', "Failed to update load balancing: {$e->getMessage()}");
        }
    }
}
