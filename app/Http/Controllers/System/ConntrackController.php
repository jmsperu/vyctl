<?php

namespace App\Http\Controllers\System;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Concerns\InteractsWithVyos;
use Illuminate\Http\Request;
use Inertia\Inertia;

class ConntrackController extends Controller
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
        $config = [];
        $stats = [];
        $error = null;

        try {
            $result = $client->showConfigSafe(['system', 'conntrack']);
            $data = $this->unwrapConfig($result['data'] ?? [], ['system', 'conntrack']);

            $config = [
                'table_size' => $data['table-size'] ?? '',
                'hash_size' => $data['hash-size'] ?? '',
                'expect_table_size' => $data['expect-table-size'] ?? '',
                'modules' => [],
                'tcp' => [
                    'half_open_connections' => $data['tcp']['half-open-connections'] ?? '',
                    'loose' => $data['tcp']['loose'] ?? '',
                    'max_retrans' => $data['tcp']['max-retrans'] ?? '',
                ],
                'timeout' => [
                    'icmp' => $data['timeout']['icmp'] ?? '',
                    'other' => $data['timeout']['other'] ?? '',
                    'tcp' => [
                        'close' => $data['timeout']['tcp']['close'] ?? '',
                        'close_wait' => $data['timeout']['tcp']['close-wait'] ?? '',
                        'established' => $data['timeout']['tcp']['established'] ?? '',
                        'fin_wait' => $data['timeout']['tcp']['fin-wait'] ?? '',
                        'last_ack' => $data['timeout']['tcp']['last-ack'] ?? '',
                        'syn_recv' => $data['timeout']['tcp']['syn-recv'] ?? '',
                        'syn_sent' => $data['timeout']['tcp']['syn-sent'] ?? '',
                        'time_wait' => $data['timeout']['tcp']['time-wait'] ?? '',
                    ],
                    'udp' => [
                        'other' => $data['timeout']['udp']['other'] ?? '',
                        'stream' => $data['timeout']['udp']['stream'] ?? '',
                    ],
                ],
            ];

            // Parse modules — they are leaf nodes (keys with no value)
            $allModules = ['ftp', 'h323', 'nfs', 'pptp', 'sip', 'sqlnet', 'tftp'];
            $enabledModules = [];
            if (isset($data['modules'])) {
                foreach ($allModules as $mod) {
                    if (array_key_exists($mod, $data['modules'])) {
                        $enabledModules[] = $mod;
                    }
                }
            }
            $config['modules'] = $enabledModules;

            // Fetch conntrack statistics
            try {
                $statsResult = $client->show(['conntrack', 'statistics']);
                $stats = $statsResult['data'] ?? [];
            } catch (\Exception $e) {
                // Stats may not be available
            }
        } catch (\Exception $e) {
            $error = $e->getMessage();
        }

        return Inertia::render('System/Conntrack', [
            'node' => $node->only('id', 'name', 'host'),
            'config' => $config,
            'stats' => $stats,
            'error' => $error,
        ]);
    }

    public function update(Request $request)
    {
        $node = $this->getActiveNode();

        if (!$node) {
            return back()->with('error', 'No active node selected.');
        }

        $validated = $request->validate([
            'section' => 'required|string|in:table,modules,tcp,timeouts',
            // Table settings
            'table_size' => 'nullable|integer|min:1',
            'hash_size' => 'nullable|integer|min:1',
            'expect_table_size' => 'nullable|integer|min:1',
            // Modules
            'modules' => 'nullable|array',
            'modules.*' => 'string|in:ftp,h323,nfs,pptp,sip,sqlnet,tftp',
            // TCP settings
            'half_open_connections' => 'nullable|integer|min:1',
            'loose' => 'nullable|string|in:enable,disable',
            'max_retrans' => 'nullable|integer|min:1',
            // Timeouts
            'timeout_icmp' => 'nullable|integer|min:1',
            'timeout_other' => 'nullable|integer|min:1',
            'timeout_tcp_close' => 'nullable|integer|min:0',
            'timeout_tcp_close_wait' => 'nullable|integer|min:0',
            'timeout_tcp_established' => 'nullable|integer|min:1',
            'timeout_tcp_fin_wait' => 'nullable|integer|min:0',
            'timeout_tcp_last_ack' => 'nullable|integer|min:0',
            'timeout_tcp_syn_recv' => 'nullable|integer|min:0',
            'timeout_tcp_syn_sent' => 'nullable|integer|min:0',
            'timeout_tcp_time_wait' => 'nullable|integer|min:0',
            'timeout_udp_other' => 'nullable|integer|min:1',
            'timeout_udp_stream' => 'nullable|integer|min:1',
        ]);

        $operations = [];

        try {
            $client = $this->makeClient($node);
            $section = $validated['section'];

            if ($section === 'table') {
                $fields = [
                    'table_size' => 'table-size',
                    'hash_size' => 'hash-size',
                    'expect_table_size' => 'expect-table-size',
                ];
                foreach ($fields as $formKey => $vyosKey) {
                    if (!empty($validated[$formKey])) {
                        $operations[] = ['action' => 'set', 'path' => ['system', 'conntrack', $vyosKey], 'value' => (string) $validated[$formKey]];
                    }
                }
            }

            if ($section === 'modules') {
                $allModules = ['ftp', 'h323', 'nfs', 'pptp', 'sip', 'sqlnet', 'tftp'];
                // Delete all modules first
                try {
                    $client->delete(['system', 'conntrack', 'modules']);
                    $this->audit($node, 'delete', ['system', 'conntrack', 'modules']);
                } catch (\Exception $e) {
                    // Ignore if none exist
                }

                foreach (($validated['modules'] ?? []) as $mod) {
                    $operations[] = ['action' => 'set', 'path' => ['system', 'conntrack', 'modules', $mod]];
                }
            }

            if ($section === 'tcp') {
                if (!empty($validated['half_open_connections'])) {
                    $operations[] = ['action' => 'set', 'path' => ['system', 'conntrack', 'tcp', 'half-open-connections'], 'value' => (string) $validated['half_open_connections']];
                }
                if (!empty($validated['loose'])) {
                    $operations[] = ['action' => 'set', 'path' => ['system', 'conntrack', 'tcp', 'loose'], 'value' => $validated['loose']];
                }
                if (!empty($validated['max_retrans'])) {
                    $operations[] = ['action' => 'set', 'path' => ['system', 'conntrack', 'tcp', 'max-retrans'], 'value' => (string) $validated['max_retrans']];
                }
            }

            if ($section === 'timeouts') {
                $timeoutMap = [
                    'timeout_icmp' => ['system', 'conntrack', 'timeout', 'icmp'],
                    'timeout_other' => ['system', 'conntrack', 'timeout', 'other'],
                    'timeout_tcp_close' => ['system', 'conntrack', 'timeout', 'tcp', 'close'],
                    'timeout_tcp_close_wait' => ['system', 'conntrack', 'timeout', 'tcp', 'close-wait'],
                    'timeout_tcp_established' => ['system', 'conntrack', 'timeout', 'tcp', 'established'],
                    'timeout_tcp_fin_wait' => ['system', 'conntrack', 'timeout', 'tcp', 'fin-wait'],
                    'timeout_tcp_last_ack' => ['system', 'conntrack', 'timeout', 'tcp', 'last-ack'],
                    'timeout_tcp_syn_recv' => ['system', 'conntrack', 'timeout', 'tcp', 'syn-recv'],
                    'timeout_tcp_syn_sent' => ['system', 'conntrack', 'timeout', 'tcp', 'syn-sent'],
                    'timeout_tcp_time_wait' => ['system', 'conntrack', 'timeout', 'tcp', 'time-wait'],
                    'timeout_udp_other' => ['system', 'conntrack', 'timeout', 'udp', 'other'],
                    'timeout_udp_stream' => ['system', 'conntrack', 'timeout', 'udp', 'stream'],
                ];

                foreach ($timeoutMap as $formKey => $path) {
                    if (isset($validated[$formKey]) && $validated[$formKey] !== '' && $validated[$formKey] !== null) {
                        $operations[] = ['action' => 'set', 'path' => $path, 'value' => (string) $validated[$formKey]];
                    }
                }
            }

            if (!empty($operations)) {
                $this->applyConfig($operations);
            }

            return back()->with('success', ucfirst($section) . ' configuration updated successfully.');
        } catch (\Exception $e) {
            return back()->with('error', "Failed to update: {$e->getMessage()}");
        }
    }
}
