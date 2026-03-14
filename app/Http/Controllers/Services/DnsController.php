<?php

namespace App\Http\Controllers\Services;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Concerns\InteractsWithVyos;
use Illuminate\Http\Request;
use Inertia\Inertia;

class DnsController extends Controller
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
        $dnsConfig = [];
        $error = null;

        try {
            $dnsConfig = $client->showConfig(['service', 'dns', 'forwarding']);
        } catch (\Exception $e) {
            $error = $e->getMessage();
        }

        return Inertia::render('Services/Dns', [
            'node' => $node->only('id', 'name', 'host'),
            'dnsConfig' => $dnsConfig['data'] ?? [],
            'error' => $error,
        ]);
    }

    public function update(Request $request)
    {
        $request->validate([
            'listen_addresses' => 'nullable|array',
            'listen_addresses.*' => 'required|string',
            'allow_from' => 'nullable|array',
            'allow_from.*' => 'required|string',
            'name_servers' => 'nullable|array',
            'name_servers.*' => 'required|string',
            'cache_size' => 'nullable|integer|min:0',
            'domains' => 'nullable|array',
            'domains.*.name' => 'required|string',
            'domains.*.records' => 'nullable|array',
        ]);

        $operations = [];

        // Delete existing config
        $operations[] = ['action' => 'delete', 'path' => ['service', 'dns', 'forwarding']];

        $basePath = ['service', 'dns', 'forwarding'];

        foreach ($request->input('listen_addresses', []) as $addr) {
            $operations[] = [
                'action' => 'set',
                'path' => array_merge($basePath, ['listen-address', $addr]),
            ];
        }

        foreach ($request->input('allow_from', []) as $cidr) {
            $operations[] = [
                'action' => 'set',
                'path' => array_merge($basePath, ['allow-from', $cidr]),
            ];
        }

        foreach ($request->input('name_servers', []) as $ns) {
            $operations[] = [
                'action' => 'set',
                'path' => array_merge($basePath, ['name-server', $ns]),
            ];
        }

        if ($request->filled('cache_size')) {
            $operations[] = [
                'action' => 'set',
                'path' => array_merge($basePath, ['cache-size']),
                'value' => (string) $request->input('cache_size'),
            ];
        }

        foreach ($request->input('domains', []) as $domain) {
            $domainPath = array_merge($basePath, ['authoritative-domain', $domain['name']]);
            $operations[] = [
                'action' => 'set',
                'path' => $domainPath,
            ];
            foreach ($domain['records'] ?? [] as $record) {
                if (!empty($record['name']) && !empty($record['type']) && !empty($record['value'])) {
                    $recPath = array_merge($domainPath, ['records', $record['type'], $record['name']]);
                    $operations[] = [
                        'action' => 'set',
                        'path' => array_merge($recPath, ['value']),
                        'value' => $record['value'],
                    ];
                }
            }
        }

        try {
            $this->applyConfig($operations);
            return redirect()->route('services.dns')
                ->with('success', 'DNS forwarding configuration updated successfully.');
        } catch (\Exception $e) {
            return back()->with('error', "Failed to update DNS: {$e->getMessage()}");
        }
    }
}
