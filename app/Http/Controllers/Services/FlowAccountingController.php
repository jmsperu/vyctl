<?php

namespace App\Http\Controllers\Services;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Concerns\InteractsWithVyos;
use Illuminate\Http\Request;
use Inertia\Inertia;

class FlowAccountingController extends Controller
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
        $flowConfig = [];
        $error = null;

        try {
            $result = $client->showConfigSafe(['system', 'flow-accounting']);
            $flowConfig = $this->unwrapConfig($result['data'] ?? [], ['system', 'flow-accounting']);
        } catch (\Exception $e) {
            $error = $e->getMessage();
        }

        return Inertia::render('Services/FlowAccounting', [
            'node' => $node->only('id', 'name', 'host'),
            'flowConfig' => $flowConfig,
            'error' => $error,
        ]);
    }

    public function update(Request $request)
    {
        $request->validate([
            'interfaces' => 'nullable|array',
            'interfaces.*' => 'required|string',
            'disable_imt' => 'boolean',
            // NetFlow
            'netflow_servers' => 'nullable|array',
            'netflow_servers.*.address' => 'required|string',
            'netflow_servers.*.port' => 'nullable|integer|min:1|max:65535',
            'netflow_version' => 'nullable|string|in:5,9,10',
            'netflow_sampling_rate' => 'nullable|integer|min:1',
            'netflow_source_address' => 'nullable|string',
            'netflow_engine_id' => 'nullable|string',
            'netflow_max_flows' => 'nullable|integer|min:1',
            'netflow_timeout_expiry_interval' => 'nullable|integer|min:0',
            'netflow_timeout_flow_generic' => 'nullable|integer|min:0',
            'netflow_timeout_icmp' => 'nullable|integer|min:0',
            'netflow_timeout_max_active_life' => 'nullable|integer|min:0',
            'netflow_timeout_tcp_fin' => 'nullable|integer|min:0',
            'netflow_timeout_tcp_generic' => 'nullable|integer|min:0',
            'netflow_timeout_tcp_rst' => 'nullable|integer|min:0',
            'netflow_timeout_udp' => 'nullable|integer|min:0',
            // sFlow
            'sflow_servers' => 'nullable|array',
            'sflow_servers.*.address' => 'required|string',
            'sflow_servers.*.port' => 'nullable|integer|min:1|max:65535',
            'sflow_agent_address' => 'nullable|string',
            'sflow_agent_id' => 'nullable|string',
            'sflow_sampling_rate' => 'nullable|integer|min:1',
            'sflow_source_address' => 'nullable|string',
        ]);

        $operations = [];
        $basePath = ['system', 'flow-accounting'];

        // Delete and rebuild
        $operations[] = ['action' => 'delete', 'path' => $basePath];

        // Interfaces
        foreach ($request->input('interfaces', []) as $iface) {
            $operations[] = [
                'action' => 'set',
                'path' => array_merge($basePath, ['interface', $iface]),
            ];
        }

        // disable-imt
        if ($request->boolean('disable_imt')) {
            $operations[] = [
                'action' => 'set',
                'path' => array_merge($basePath, ['disable-imt']),
            ];
        }

        // NetFlow
        $netflowPath = array_merge($basePath, ['netflow']);

        foreach ($request->input('netflow_servers', []) as $server) {
            $addr = $server['address'] ?? null;
            if (!$addr) continue;
            $operations[] = [
                'action' => 'set',
                'path' => array_merge($netflowPath, ['server', $addr]),
            ];
            if (!empty($server['port'])) {
                $operations[] = [
                    'action' => 'set',
                    'path' => array_merge($netflowPath, ['server', $addr, 'port']),
                    'value' => (string) $server['port'],
                ];
            }
        }

        if ($request->filled('netflow_version')) {
            $operations[] = [
                'action' => 'set',
                'path' => array_merge($netflowPath, ['version']),
                'value' => $request->input('netflow_version'),
            ];
        }

        if ($request->filled('netflow_sampling_rate')) {
            $operations[] = [
                'action' => 'set',
                'path' => array_merge($netflowPath, ['sampling-rate']),
                'value' => (string) $request->input('netflow_sampling_rate'),
            ];
        }

        if ($request->filled('netflow_source_address')) {
            $operations[] = [
                'action' => 'set',
                'path' => array_merge($netflowPath, ['source-address']),
                'value' => $request->input('netflow_source_address'),
            ];
        }

        if ($request->filled('netflow_engine_id')) {
            $operations[] = [
                'action' => 'set',
                'path' => array_merge($netflowPath, ['engine-id']),
                'value' => (string) $request->input('netflow_engine_id'),
            ];
        }

        if ($request->filled('netflow_max_flows')) {
            $operations[] = [
                'action' => 'set',
                'path' => array_merge($netflowPath, ['max-flows']),
                'value' => (string) $request->input('netflow_max_flows'),
            ];
        }

        // NetFlow Timeouts
        $timeoutFields = [
            'netflow_timeout_expiry_interval' => 'expiry-interval',
            'netflow_timeout_flow_generic' => 'flow-generic',
            'netflow_timeout_icmp' => 'icmp',
            'netflow_timeout_max_active_life' => 'max-active-life',
            'netflow_timeout_tcp_fin' => 'tcp-fin',
            'netflow_timeout_tcp_generic' => 'tcp-generic',
            'netflow_timeout_tcp_rst' => 'tcp-rst',
            'netflow_timeout_udp' => 'udp',
        ];

        foreach ($timeoutFields as $inputKey => $configKey) {
            if ($request->filled($inputKey)) {
                $operations[] = [
                    'action' => 'set',
                    'path' => array_merge($netflowPath, ['timeout', $configKey]),
                    'value' => (string) $request->input($inputKey),
                ];
            }
        }

        // sFlow
        $sflowPath = array_merge($basePath, ['sflow']);

        foreach ($request->input('sflow_servers', []) as $server) {
            $addr = $server['address'] ?? null;
            if (!$addr) continue;
            $operations[] = [
                'action' => 'set',
                'path' => array_merge($sflowPath, ['server', $addr]),
            ];
            if (!empty($server['port'])) {
                $operations[] = [
                    'action' => 'set',
                    'path' => array_merge($sflowPath, ['server', $addr, 'port']),
                    'value' => (string) $server['port'],
                ];
            }
        }

        if ($request->filled('sflow_agent_address')) {
            $operations[] = [
                'action' => 'set',
                'path' => array_merge($sflowPath, ['agent-address']),
                'value' => $request->input('sflow_agent_address'),
            ];
        }

        if ($request->filled('sflow_agent_id')) {
            $operations[] = [
                'action' => 'set',
                'path' => array_merge($sflowPath, ['agent-id']),
                'value' => (string) $request->input('sflow_agent_id'),
            ];
        }

        if ($request->filled('sflow_sampling_rate')) {
            $operations[] = [
                'action' => 'set',
                'path' => array_merge($sflowPath, ['sampling-rate']),
                'value' => (string) $request->input('sflow_sampling_rate'),
            ];
        }

        if ($request->filled('sflow_source_address')) {
            $operations[] = [
                'action' => 'set',
                'path' => array_merge($sflowPath, ['source-address']),
                'value' => $request->input('sflow_source_address'),
            ];
        }

        try {
            $this->applyConfig($operations);
            return redirect()->route('services.flow-accounting')
                ->with('success', 'Flow Accounting configuration updated successfully.');
        } catch (\Exception $e) {
            return back()->with('error', "Failed to update Flow Accounting: {$e->getMessage()}");
        }
    }
}
