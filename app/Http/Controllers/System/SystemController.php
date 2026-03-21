<?php

namespace App\Http\Controllers\System;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Concerns\InteractsWithVyos;
use App\Models\SystemSetting;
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
            $result = $client->showConfigSafe(['system']);
            $data = $this->unwrapConfig($result['data'] ?? [], ['system']);

            $config = [
                'hostname' => $data['host-name'] ?? '',
                'domain' => $data['domain-name'] ?? '',
                'timezone' => $data['time-zone'] ?? 'UTC',
                'name_servers' => $data['name-server'] ?? [],
                'ntp_servers' => [],
                'syslog' => [],
                'conntrack' => $data['conntrack'] ?? [],
                'console_devices' => [],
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

            // Parse console devices
            if (isset($data['console']) && isset($data['console']['device'])) {
                $consoleData = $data['console']['device'];
                if (is_array($consoleData)) {
                    foreach ($consoleData as $device => $opts) {
                        $config['console_devices'][] = [
                            'name' => $device,
                            'speed' => $opts['speed'] ?? '9600',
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

        $retention = [
            'metrics_retention_days' => (int) (SystemSetting::get('metrics_retention_days', '30')),
            'alert_history_retention_days' => (int) (SystemSetting::get('alert_history_retention_days', '90')),
            'audit_log_retention_days' => (int) (SystemSetting::get('audit_log_retention_days', '365')),
            'notification_retention_days' => (int) (SystemSetting::get('notification_retention_days', '30')),
            'backup_retention_count' => (int) (SystemSetting::get('backup_retention_count', '10')),
        ];

        return Inertia::render('System/Index', [
            'node' => $node->only('id', 'name', 'host'),
            'config' => $config,
            'retention' => $retention,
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
            'section' => 'required|string|in:general,name_servers,ntp,syslog,console',
            'hostname' => 'nullable|string|max:255',
            'domain' => 'nullable|string|max:255',
            'timezone' => 'nullable|string|max:255',
            'name_servers' => 'nullable|array',
            'name_servers.*' => 'string|ip',
            'ntp_servers' => 'nullable|array',
            'ntp_servers.*' => 'string|max:255',
            'syslog_hosts' => 'nullable|array',
            'syslog_hosts.*' => 'string|max:255',
            'console_devices' => 'nullable|array',
            'console_devices.*.name' => 'required|string|max:255',
            'console_devices.*.speed' => 'required|string|in:9600,19200,38400,57600,115200',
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

            if ($section === 'console') {
                // Delete existing console config
                try {
                    $client->delete(['system', 'console']);
                    $this->audit($node, 'delete', ['system', 'console']);
                } catch (\Exception $e) {
                    // Ignore if none exist
                }

                foreach (($validated['console_devices'] ?? []) as $device) {
                    $operations[] = ['action' => 'set', 'path' => ['system', 'console', 'device', $device['name'], 'speed'], 'value' => $device['speed']];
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

    public function updateRetention(Request $request)
    {
        $validated = $request->validate([
            'metrics_retention_days' => 'nullable|integer|min:1',
            'alert_history_retention_days' => 'nullable|integer|min:1',
            'audit_log_retention_days' => 'nullable|integer|min:1',
            'notification_retention_days' => 'nullable|integer|min:1',
            'backup_retention_count' => 'nullable|integer|min:1',
        ]);

        $keys = [
            'metrics_retention_days',
            'alert_history_retention_days',
            'audit_log_retention_days',
            'notification_retention_days',
            'backup_retention_count',
        ];

        foreach ($keys as $key) {
            if (isset($validated[$key])) {
                SystemSetting::set($key, (string) $validated[$key]);
            }
        }

        return back()->with('success', 'Data retention settings updated successfully.');
    }
}
