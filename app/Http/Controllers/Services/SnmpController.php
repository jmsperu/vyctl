<?php

namespace App\Http\Controllers\Services;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Concerns\InteractsWithVyos;
use Illuminate\Http\Request;
use Inertia\Inertia;

class SnmpController extends Controller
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
        $snmpConfig = [];
        $error = null;

        try {
            $result = $client->showConfigSafe(['service', 'snmp']);
            $snmpConfig = $this->unwrapConfig($result['data'] ?? [], ['service', 'snmp']);
        } catch (\Exception $e) {
            $error = $e->getMessage();
        }

        return Inertia::render('Services/Snmp', [
            'node' => $node->only('id', 'name', 'host'),
            'snmpConfig' => $snmpConfig,
            'error' => $error,
        ]);
    }

    public function update(Request $request)
    {
        $request->validate([
            'contact' => 'nullable|string|max:255',
            'location' => 'nullable|string|max:255',
            'listen_addresses' => 'nullable|array',
            'listen_addresses.*.address' => 'required|string',
            'listen_addresses.*.port' => 'nullable|integer|min:1|max:65535',
            'communities' => 'nullable|array',
            'communities.*.name' => 'required|string',
            'communities.*.authorization' => 'required|in:ro,rw',
            'communities.*.networks' => 'nullable|array',
            'communities.*.networks.*' => 'required|string',
            'trap_targets' => 'nullable|array',
            'trap_targets.*.address' => 'required|string',
            'trap_targets.*.community' => 'nullable|string',
            'trap_targets.*.port' => 'nullable|integer|min:1|max:65535',
            'v3_users' => 'nullable|array',
            'v3_users.*.username' => 'required|string',
            'v3_users.*.auth_type' => 'nullable|in:md5,sha',
            'v3_users.*.auth_password' => 'nullable|string',
            'v3_users.*.privacy_type' => 'nullable|in:des,aes',
            'v3_users.*.privacy_password' => 'nullable|string',
            'v3_users.*.mode' => 'nullable|in:ro,rw',
        ]);

        $operations = [];
        $basePath = ['service', 'snmp'];

        // Delete existing config and rebuild
        $operations[] = ['action' => 'delete', 'path' => $basePath];

        // Contact
        if ($request->filled('contact')) {
            $operations[] = [
                'action' => 'set',
                'path' => array_merge($basePath, ['contact']),
                'value' => $request->input('contact'),
            ];
        }

        // Location
        if ($request->filled('location')) {
            $operations[] = [
                'action' => 'set',
                'path' => array_merge($basePath, ['location']),
                'value' => $request->input('location'),
            ];
        }

        // Listen addresses
        foreach ($request->input('listen_addresses', []) as $listen) {
            if (empty($listen['address'])) continue;
            $listenPath = array_merge($basePath, ['listen-address', $listen['address']]);
            $operations[] = [
                'action' => 'set',
                'path' => $listenPath,
            ];
            if (!empty($listen['port'])) {
                $operations[] = [
                    'action' => 'set',
                    'path' => array_merge($listenPath, ['port']),
                    'value' => (string) $listen['port'],
                ];
            }
        }

        // Communities
        foreach ($request->input('communities', []) as $community) {
            if (empty($community['name'])) continue;
            $commPath = array_merge($basePath, ['community', $community['name']]);
            $operations[] = [
                'action' => 'set',
                'path' => array_merge($commPath, ['authorization']),
                'value' => $community['authorization'],
            ];
            foreach ($community['networks'] ?? [] as $network) {
                if (!empty($network)) {
                    $operations[] = [
                        'action' => 'set',
                        'path' => array_merge($commPath, ['network', $network]),
                    ];
                }
            }
        }

        // Trap targets
        foreach ($request->input('trap_targets', []) as $trap) {
            if (empty($trap['address'])) continue;
            $trapPath = array_merge($basePath, ['trap-target', $trap['address']]);
            $operations[] = [
                'action' => 'set',
                'path' => $trapPath,
            ];
            if (!empty($trap['community'])) {
                $operations[] = [
                    'action' => 'set',
                    'path' => array_merge($trapPath, ['community']),
                    'value' => $trap['community'],
                ];
            }
            if (!empty($trap['port'])) {
                $operations[] = [
                    'action' => 'set',
                    'path' => array_merge($trapPath, ['port']),
                    'value' => (string) $trap['port'],
                ];
            }
        }

        // SNMPv3 Users
        foreach ($request->input('v3_users', []) as $user) {
            if (empty($user['username'])) continue;
            $userPath = array_merge($basePath, ['v3', 'user', $user['username']]);
            $operations[] = [
                'action' => 'set',
                'path' => $userPath,
            ];
            if (!empty($user['auth_type'])) {
                $operations[] = [
                    'action' => 'set',
                    'path' => array_merge($userPath, ['auth', 'type']),
                    'value' => $user['auth_type'],
                ];
            }
            if (!empty($user['auth_password'])) {
                $operations[] = [
                    'action' => 'set',
                    'path' => array_merge($userPath, ['auth', 'plaintext-password']),
                    'value' => $user['auth_password'],
                ];
            }
            if (!empty($user['privacy_type'])) {
                $operations[] = [
                    'action' => 'set',
                    'path' => array_merge($userPath, ['privacy', 'type']),
                    'value' => $user['privacy_type'],
                ];
            }
            if (!empty($user['privacy_password'])) {
                $operations[] = [
                    'action' => 'set',
                    'path' => array_merge($userPath, ['privacy', 'plaintext-password']),
                    'value' => $user['privacy_password'],
                ];
            }
            if (!empty($user['mode'])) {
                $operations[] = [
                    'action' => 'set',
                    'path' => array_merge($userPath, ['mode']),
                    'value' => $user['mode'],
                ];
            }
        }

        try {
            $this->applyConfig($operations);
            return redirect()->route('services.snmp')
                ->with('success', 'SNMP configuration updated successfully.');
        } catch (\Exception $e) {
            return back()->with('error', "Failed to update SNMP: {$e->getMessage()}");
        }
    }
}
