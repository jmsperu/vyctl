<?php

namespace App\Http\Controllers\System;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Concerns\InteractsWithVyos;
use Illuminate\Http\Request;
use Inertia\Inertia;

class SystemController extends Controller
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
        $error = null;

        try {
            $result = $client->showConfig(['system']);
            $data = $result['data'] ?? [];

            $config = [
                'hostname' => $data['host-name'] ?? '',
                'domain' => $data['domain-name'] ?? '',
                'timezone' => $data['time-zone'] ?? 'UTC',
                'name_servers' => $data['name-server'] ?? [],
                'ntp_servers' => [],
                'syslog' => [],
                'conntrack' => $data['conntrack'] ?? [],
            ];

            // Ensure name_servers is always an array
            if (is_string($config['name_servers'])) {
                $config['name_servers'] = [$config['name_servers']];
            }

            // Parse NTP servers
            if (isset($data['ntp']) && isset($data['ntp']['server'])) {
                $ntpData = $data['ntp']['server'];
                if (is_array($ntpData)) {
                    foreach ($ntpData as $server => $opts) {
                        $config['ntp_servers'][] = [
                            'name' => $server,
                            'options' => $opts ?? [],
                        ];
                    }
                }
            }

            // Parse syslog hosts
            if (isset($data['syslog'])) {
                $syslogData = $data['syslog'];
                if (isset($syslogData['host'])) {
                    foreach ($syslogData['host'] as $host => $opts) {
                        $config['syslog'][] = [
                            'name' => $host,
                            'options' => $opts ?? [],
                        ];
                    }
                }
            }
        } catch (\Exception $e) {
            $error = $e->getMessage();
        }

        return Inertia::render('System/Index', [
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
            'section' => 'required|string|in:general,name_servers,ntp,syslog',
            'hostname' => 'nullable|string|max:255',
            'domain' => 'nullable|string|max:255',
            'timezone' => 'nullable|string|max:255',
            'name_servers' => 'nullable|array',
            'name_servers.*' => 'string|ip',
            'ntp_servers' => 'nullable|array',
            'ntp_servers.*' => 'string|max:255',
            'syslog_hosts' => 'nullable|array',
            'syslog_hosts.*' => 'string|max:255',
        ]);

        $operations = [];

        try {
            $client = $this->makeClient($node);
            $section = $validated['section'];

            if ($section === 'general') {
                if (!empty($validated['hostname'])) {
                    $operations[] = ['action' => 'set', 'path' => ['system', 'host-name'], 'value' => $validated['hostname']];
                }
                if (isset($validated['domain'])) {
                    if ($validated['domain']) {
                        $operations[] = ['action' => 'set', 'path' => ['system', 'domain-name'], 'value' => $validated['domain']];
                    } else {
                        $operations[] = ['action' => 'delete', 'path' => ['system', 'domain-name']];
                    }
                }
                if (!empty($validated['timezone'])) {
                    $operations[] = ['action' => 'set', 'path' => ['system', 'time-zone'], 'value' => $validated['timezone']];
                }
            }

            if ($section === 'name_servers') {
                // Delete all existing name servers first
                try {
                    $client->delete(['system', 'name-server']);
                    $this->audit($node, 'delete', ['system', 'name-server']);
                } catch (\Exception $e) {
                    // Ignore if none exist
                }

                foreach (($validated['name_servers'] ?? []) as $ns) {
                    $operations[] = ['action' => 'set', 'path' => ['system', 'name-server'], 'value' => $ns];
                }
            }

            if ($section === 'ntp') {
                // Delete existing NTP config
                try {
                    $client->delete(['system', 'ntp']);
                    $this->audit($node, 'delete', ['system', 'ntp']);
                } catch (\Exception $e) {
                    // Ignore if none exist
                }

                foreach (($validated['ntp_servers'] ?? []) as $server) {
                    $operations[] = ['action' => 'set', 'path' => ['system', 'ntp', 'server', $server]];
                }
            }

            if ($section === 'syslog') {
                // Delete existing syslog host config
                try {
                    $client->delete(['system', 'syslog', 'host']);
                    $this->audit($node, 'delete', ['system', 'syslog', 'host']);
                } catch (\Exception $e) {
                    // Ignore if none exist
                }

                foreach (($validated['syslog_hosts'] ?? []) as $host) {
                    $operations[] = ['action' => 'set', 'path' => ['system', 'syslog', 'host', $host]];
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
