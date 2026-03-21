<?php

namespace App\Http\Controllers\HighAvailability;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Concerns\InteractsWithVyos;
use Illuminate\Http\Request;
use Inertia\Inertia;

class VrrpController extends Controller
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
        $vrrpConfig = [];
        $vrrpStatus = [];
        $error = null;

        try {
            $result = $client->showConfigSafe(['high-availability', 'vrrp']);
            $vrrpConfig = $this->unwrapConfig($result['data'] ?? [], ['high-availability', 'vrrp']);
        } catch (\Exception $e) {
            $error = $e->getMessage();
        }

        try {
            $vrrpStatus = $client->show(['vrrp']);
        } catch (\Exception $e) {
            // Status may not be available
        }

        return Inertia::render('HighAvailability/Vrrp', [
            'node' => $node->only('id', 'name', 'host'),
            'vrrpConfig' => $vrrpConfig,
            'vrrpStatus' => $vrrpStatus['data'] ?? '',
            'error' => $error,
        ]);
    }

    public function store(Request $request)
    {
        $request->validate([
            'name' => 'required|string|max:255',
            'interface' => 'required|string',
            'vrid' => 'required|integer|min:1|max:255',
            'virtual_addresses' => 'required|array|min:1',
            'virtual_addresses.*' => 'required|string',
            'priority' => 'nullable|integer|min:1|max:255',
            'preempt' => 'boolean',
            'hello_interval' => 'nullable|integer|min:1',
            'preempt_delay' => 'nullable|integer|min:0',
        ]);

        $name = $request->input('name');
        $basePath = ['high-availability', 'vrrp', 'group', $name];

        $operations = [
            [
                'action' => 'set',
                'path' => array_merge($basePath, ['interface']),
                'value' => $request->input('interface'),
            ],
            [
                'action' => 'set',
                'path' => array_merge($basePath, ['vrid']),
                'value' => (string) $request->input('vrid'),
            ],
        ];

        foreach ($request->input('virtual_addresses') as $addr) {
            $operations[] = [
                'action' => 'set',
                'path' => array_merge($basePath, ['virtual-address', $addr]),
            ];
        }

        if ($request->filled('priority')) {
            $operations[] = [
                'action' => 'set',
                'path' => array_merge($basePath, ['priority']),
                'value' => (string) $request->input('priority'),
            ];
        }

        if ($request->has('preempt') && !$request->boolean('preempt')) {
            $operations[] = [
                'action' => 'set',
                'path' => array_merge($basePath, ['no-preempt']),
            ];
        }

        if ($request->filled('hello_interval')) {
            $operations[] = [
                'action' => 'set',
                'path' => array_merge($basePath, ['hello-source-address']),
                'value' => (string) $request->input('hello_interval'),
            ];
        }

        if ($request->filled('preempt_delay')) {
            $operations[] = [
                'action' => 'set',
                'path' => array_merge($basePath, ['preempt-delay']),
                'value' => (string) $request->input('preempt_delay'),
            ];
        }

        try {
            $this->applyConfig($operations);
            return redirect()->route('ha.vrrp')
                ->with('success', "VRRP group '{$name}' created successfully.");
        } catch (\Exception $e) {
            return back()->with('error', "Failed to create VRRP group: {$e->getMessage()}");
        }
    }

    public function update(Request $request, string $group)
    {
        $request->validate([
            'interface' => 'required|string',
            'vrid' => 'required|integer|min:1|max:255',
            'virtual_addresses' => 'required|array|min:1',
            'virtual_addresses.*' => 'required|string',
            'priority' => 'nullable|integer|min:1|max:255',
            'preempt' => 'boolean',
            'preempt_delay' => 'nullable|integer|min:0',
        ]);

        $basePath = ['high-availability', 'vrrp', 'group', $group];

        // Delete and recreate
        $operations = [
            ['action' => 'delete', 'path' => $basePath],
            [
                'action' => 'set',
                'path' => array_merge($basePath, ['interface']),
                'value' => $request->input('interface'),
            ],
            [
                'action' => 'set',
                'path' => array_merge($basePath, ['vrid']),
                'value' => (string) $request->input('vrid'),
            ],
        ];

        foreach ($request->input('virtual_addresses') as $addr) {
            $operations[] = [
                'action' => 'set',
                'path' => array_merge($basePath, ['virtual-address', $addr]),
            ];
        }

        if ($request->filled('priority')) {
            $operations[] = [
                'action' => 'set',
                'path' => array_merge($basePath, ['priority']),
                'value' => (string) $request->input('priority'),
            ];
        }

        if ($request->has('preempt') && !$request->boolean('preempt')) {
            $operations[] = [
                'action' => 'set',
                'path' => array_merge($basePath, ['no-preempt']),
            ];
        }

        if ($request->filled('preempt_delay')) {
            $operations[] = [
                'action' => 'set',
                'path' => array_merge($basePath, ['preempt-delay']),
                'value' => (string) $request->input('preempt_delay'),
            ];
        }

        try {
            $this->applyConfig($operations);
            return redirect()->route('ha.vrrp')
                ->with('success', "VRRP group '{$group}' updated successfully.");
        } catch (\Exception $e) {
            return back()->with('error', "Failed to update VRRP group: {$e->getMessage()}");
        }
    }

    public function destroy(string $group)
    {
        $operations = [
            ['action' => 'delete', 'path' => ['high-availability', 'vrrp', 'group', $group]],
        ];

        try {
            $this->applyConfig($operations);
            return redirect()->route('ha.vrrp')
                ->with('success', "VRRP group '{$group}' deleted successfully.");
        } catch (\Exception $e) {
            return back()->with('error', "Failed to delete VRRP group: {$e->getMessage()}");
        }
    }
}
