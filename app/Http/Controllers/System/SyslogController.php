<?php

namespace App\Http\Controllers\System;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Concerns\InteractsWithVyos;
use Illuminate\Http\Request;
use Inertia\Inertia;

class SyslogController extends Controller
{
    use InteractsWithVyos;

    public function index()
    {
        $node = $this->getActiveNode();

        if (!$node) {
            return redirect()->route('nodes.create')
                ->with('error', 'Please add a VyOS node first.');
        }

        $config = [
            'hosts' => [],
            'global' => [
                'facilities' => [],
                'archive' => ['file' => '', 'size' => ''],
                'preserve_fqdn' => false,
            ],
            'console' => [
                'facilities' => [],
            ],
        ];
        $error = null;

        try {
            $syslogData = $this->getConfig(['system', 'syslog']);

            if ($syslogData) {
                // Parse remote hosts
                if (isset($syslogData['host']) && is_array($syslogData['host'])) {
                    foreach ($syslogData['host'] as $address => $hostData) {
                        $facilities = [];
                        if (isset($hostData['facility']) && is_array($hostData['facility'])) {
                            foreach ($hostData['facility'] as $facility => $facData) {
                                $facilities[] = [
                                    'facility' => $facility,
                                    'level' => $facData['level'] ?? 'err',
                                ];
                            }
                        }

                        $config['hosts'][] = [
                            'address' => $address,
                            'port' => $hostData['port'] ?? '514',
                            'protocol' => $hostData['protocol'] ?? 'udp',
                            'octet_counted' => isset($hostData['format']['octet-counted']),
                            'facilities' => $facilities,
                        ];
                    }
                }

                // Parse global settings
                if (isset($syslogData['global'])) {
                    $globalData = $syslogData['global'];

                    if (isset($globalData['facility']) && is_array($globalData['facility'])) {
                        foreach ($globalData['facility'] as $facility => $facData) {
                            $config['global']['facilities'][] = [
                                'facility' => $facility,
                                'level' => $facData['level'] ?? 'err',
                            ];
                        }
                    }

                    if (isset($globalData['archive'])) {
                        $config['global']['archive']['file'] = $globalData['archive']['file'] ?? '';
                        $config['global']['archive']['size'] = $globalData['archive']['size'] ?? '';
                    }

                    $config['global']['preserve_fqdn'] = isset($globalData['preserve-fqdn']);
                }

                // Parse console settings
                if (isset($syslogData['console'])) {
                    if (isset($syslogData['console']['facility']) && is_array($syslogData['console']['facility'])) {
                        foreach ($syslogData['console']['facility'] as $facility => $facData) {
                            $config['console']['facilities'][] = [
                                'facility' => $facility,
                                'level' => $facData['level'] ?? 'err',
                            ];
                        }
                    }
                }
            }
        } catch (\Exception $e) {
            $error = $e->getMessage();
        }

        return Inertia::render('System/Syslog', [
            'node' => $node->only('id', 'name', 'host'),
            'config' => $config,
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
            'section' => 'required|string|in:hosts,global,console',
            // Remote hosts
            'hosts' => 'nullable|array',
            'hosts.*.address' => 'required|string|max:255',
            'hosts.*.port' => 'nullable|string|max:5',
            'hosts.*.protocol' => 'nullable|string|in:udp,tcp',
            'hosts.*.octet_counted' => 'nullable|boolean',
            'hosts.*.facilities' => 'nullable|array',
            'hosts.*.facilities.*.facility' => 'required|string',
            'hosts.*.facilities.*.level' => 'required|string',
            // Global
            'global_facilities' => 'nullable|array',
            'global_facilities.*.facility' => 'required|string',
            'global_facilities.*.level' => 'required|string',
            'archive_file' => 'nullable|string|max:10',
            'archive_size' => 'nullable|string|max:10',
            'preserve_fqdn' => 'nullable|boolean',
            // Console
            'console_facilities' => 'nullable|array',
            'console_facilities.*.facility' => 'required|string',
            'console_facilities.*.level' => 'required|string',
        ]);

        $operations = [];
        $client = $this->makeClient($node);
        $section = $validated['section'];

        try {
            if ($section === 'hosts') {
                // Delete existing hosts
                try {
                    $client->delete(['system', 'syslog', 'host']);
                    $this->audit($node, 'delete', ['system', 'syslog', 'host']);
                } catch (\Exception $e) {
                    // Ignore
                }

                foreach (($validated['hosts'] ?? []) as $host) {
                    $hostPath = ['system', 'syslog', 'host', $host['address']];

                    if (!empty($host['port']) && $host['port'] !== '514') {
                        $operations[] = ['action' => 'set', 'path' => array_merge($hostPath, ['port']), 'value' => $host['port']];
                    }

                    if (!empty($host['protocol']) && $host['protocol'] !== 'udp') {
                        $operations[] = ['action' => 'set', 'path' => array_merge($hostPath, ['protocol']), 'value' => $host['protocol']];
                    }

                    if (!empty($host['octet_counted'])) {
                        $operations[] = ['action' => 'set', 'path' => array_merge($hostPath, ['format', 'octet-counted'])];
                    }

                    foreach (($host['facilities'] ?? []) as $fac) {
                        $operations[] = ['action' => 'set', 'path' => array_merge($hostPath, ['facility', $fac['facility'], 'level']), 'value' => $fac['level']];
                    }

                    // If no facilities and no special options, just set the host
                    if (empty($host['facilities']) && empty($host['port']) && empty($host['protocol'])) {
                        $operations[] = ['action' => 'set', 'path' => $hostPath];
                    }
                }
            }

            if ($section === 'global') {
                // Delete existing global config
                try {
                    $client->delete(['system', 'syslog', 'global']);
                    $this->audit($node, 'delete', ['system', 'syslog', 'global']);
                } catch (\Exception $e) {
                    // Ignore
                }

                foreach (($validated['global_facilities'] ?? []) as $fac) {
                    $operations[] = ['action' => 'set', 'path' => ['system', 'syslog', 'global', 'facility', $fac['facility'], 'level'], 'value' => $fac['level']];
                }

                if (!empty($validated['archive_file'])) {
                    $operations[] = ['action' => 'set', 'path' => ['system', 'syslog', 'global', 'archive', 'file'], 'value' => $validated['archive_file']];
                }

                if (!empty($validated['archive_size'])) {
                    $operations[] = ['action' => 'set', 'path' => ['system', 'syslog', 'global', 'archive', 'size'], 'value' => $validated['archive_size']];
                }

                if (!empty($validated['preserve_fqdn'])) {
                    $operations[] = ['action' => 'set', 'path' => ['system', 'syslog', 'global', 'preserve-fqdn']];
                }
            }

            if ($section === 'console') {
                // Delete existing console config
                try {
                    $client->delete(['system', 'syslog', 'console']);
                    $this->audit($node, 'delete', ['system', 'syslog', 'console']);
                } catch (\Exception $e) {
                    // Ignore
                }

                foreach (($validated['console_facilities'] ?? []) as $fac) {
                    $operations[] = ['action' => 'set', 'path' => ['system', 'syslog', 'console', 'facility', $fac['facility'], 'level'], 'value' => $fac['level']];
                }
            }

            if (!empty($operations)) {
                $this->applyConfig($operations);
            }

            return back()->with('success', ucfirst($section) . ' syslog configuration updated successfully.');
        } catch (\Exception $e) {
            return back()->with('error', "Failed to update syslog: {$e->getMessage()}");
        }
    }
}
