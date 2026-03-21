<?php

namespace App\Http\Controllers\Services;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Concerns\InteractsWithVyos;
use Illuminate\Http\Request;
use Inertia\Inertia;

class DdnsController extends Controller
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
        $ddnsConfig = [];
        $ddnsStatus = null;
        $error = null;

        try {
            $result = $client->showConfigSafe(['service', 'dns', 'dynamic']);
            $ddnsConfig = $this->unwrapConfig($result['data'] ?? [], ['service', 'dns', 'dynamic']);
        } catch (\Exception $e) {
            $ddnsConfig = [];
        }

        try {
            $statusResult = $client->show(['dns', 'dynamic', 'status']);
            $ddnsStatus = $statusResult['data'] ?? null;
        } catch (\Exception) {
        }

        // Parse address sources
        $addressSources = [];
        if (isset($ddnsConfig['address']) && is_array($ddnsConfig['address'])) {
            foreach ($ddnsConfig['address'] as $sourceName => $sourceConfig) {
                $services = [];
                if (isset($sourceConfig['service']) && is_array($sourceConfig['service'])) {
                    foreach ($sourceConfig['service'] as $svcName => $svcConfig) {
                        $services[] = [
                            'name' => $svcName,
                            'host_name' => $svcConfig['host-name'] ?? '',
                            'login' => $svcConfig['login'] ?? '',
                            'password' => $svcConfig['password'] ?? '',
                            'protocol' => $svcConfig['protocol'] ?? '',
                            'server' => $svcConfig['server'] ?? '',
                            'zone' => $svcConfig['zone'] ?? '',
                        ];
                    }
                }

                $webUrl = '';
                if (isset($sourceConfig['web-options']['url'])) {
                    $webUrl = $sourceConfig['web-options']['url'];
                }

                $addressSources[] = [
                    'name' => $sourceName,
                    'web_url' => $webUrl,
                    'services' => $services,
                ];
            }
        }

        // Parse status
        $statusEntries = $this->parseDdnsStatus($ddnsStatus);

        return Inertia::render('Services/Ddns', [
            'node' => $node->only('id', 'name', 'host'),
            'addressSources' => $addressSources,
            'statusEntries' => $statusEntries,
            'error' => $error,
        ]);
    }

    public function update(Request $request)
    {
        $request->validate([
            'address_sources' => 'nullable|array',
            'address_sources.*.name' => 'required|string',
            'address_sources.*.services' => 'nullable|array',
            'address_sources.*.services.*.name' => 'required|string',
        ]);

        $operations = [];

        // Delete existing dynamic DNS config
        $operations[] = ['action' => 'delete', 'path' => ['service', 'dns', 'dynamic']];

        foreach ($request->input('address_sources', []) as $source) {
            $sourceName = $source['name'];
            $basePath = ['service', 'dns', 'dynamic', 'address', $sourceName];

            $operations[] = ['action' => 'set', 'path' => $basePath];

            // Web options URL
            if (!empty($source['web_url'])) {
                $operations[] = [
                    'action' => 'set',
                    'path' => array_merge($basePath, ['web-options', 'url']),
                    'value' => $source['web_url'],
                ];
            }

            foreach ($source['services'] ?? [] as $svc) {
                $svcName = $svc['name'];
                $svcPath = array_merge($basePath, ['service', $svcName]);

                $operations[] = ['action' => 'set', 'path' => $svcPath];

                if (!empty($svc['host_name'])) {
                    $operations[] = [
                        'action' => 'set',
                        'path' => array_merge($svcPath, ['host-name']),
                        'value' => $svc['host_name'],
                    ];
                }
                if (!empty($svc['login'])) {
                    $operations[] = [
                        'action' => 'set',
                        'path' => array_merge($svcPath, ['login']),
                        'value' => $svc['login'],
                    ];
                }
                if (!empty($svc['password'])) {
                    $operations[] = [
                        'action' => 'set',
                        'path' => array_merge($svcPath, ['password']),
                        'value' => $svc['password'],
                    ];
                }
                if (!empty($svc['protocol'])) {
                    $operations[] = [
                        'action' => 'set',
                        'path' => array_merge($svcPath, ['protocol']),
                        'value' => $svc['protocol'],
                    ];
                }
                if (!empty($svc['server'])) {
                    $operations[] = [
                        'action' => 'set',
                        'path' => array_merge($svcPath, ['server']),
                        'value' => $svc['server'],
                    ];
                }
                if (!empty($svc['zone'])) {
                    $operations[] = [
                        'action' => 'set',
                        'path' => array_merge($svcPath, ['zone']),
                        'value' => $svc['zone'],
                    ];
                }
            }
        }

        try {
            $this->applyConfig($operations);
            return redirect()->route('services.ddns')
                ->with('success', 'Dynamic DNS configuration updated successfully.');
        } catch (\Exception $e) {
            return back()->with('error', "Failed to update Dynamic DNS: {$e->getMessage()}");
        }
    }

    private function parseDdnsStatus(?string $output): array
    {
        if (!$output) {
            return [];
        }

        // Try JSON
        $json = json_decode($output, true);
        if (is_array($json)) {
            $entries = [];
            foreach ($json as $item) {
                $entries[] = [
                    'interface' => $item['interface'] ?? $item['address-source'] ?? '',
                    'service' => $item['service'] ?? '',
                    'hostname' => $item['hostname'] ?? $item['host-name'] ?? '',
                    'ip' => $item['ip'] ?? $item['address'] ?? '',
                    'status' => $item['status'] ?? '',
                    'last_update' => $item['last-update'] ?? $item['updated'] ?? '',
                ];
            }
            return $entries;
        }

        // Parse text output
        $entries = [];
        $lines = explode("\n", $output);
        foreach ($lines as $line) {
            $line = trim($line);
            if (empty($line) || str_starts_with($line, '-') || str_starts_with($line, 'interface')) {
                continue;
            }
            $parts = preg_split('/\s+/', $line);
            if (count($parts) >= 4) {
                $entries[] = [
                    'interface' => $parts[0] ?? '',
                    'service' => $parts[1] ?? '',
                    'hostname' => $parts[2] ?? '',
                    'ip' => $parts[3] ?? '',
                    'status' => $parts[4] ?? '',
                    'last_update' => $parts[5] ?? '',
                ];
            }
        }

        return $entries;
    }
}
