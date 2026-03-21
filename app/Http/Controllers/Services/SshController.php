<?php

namespace App\Http\Controllers\Services;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Concerns\InteractsWithVyos;
use Illuminate\Http\Request;
use Inertia\Inertia;

class SshController extends Controller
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
        $sshConfig = [];
        $error = null;

        try {
            $result = $client->showConfigSafe(['service', 'ssh']);
            $sshConfig = $this->unwrapConfig($result['data'] ?? [], ['service', 'ssh']);
        } catch (\Exception $e) {
            $error = $e->getMessage();
        }

        return Inertia::render('Services/Ssh', [
            'node' => $node->only('id', 'name', 'host'),
            'sshConfig' => $sshConfig,
            'error' => $error,
        ]);
    }

    public function update(Request $request)
    {
        $request->validate([
            'port' => 'nullable|integer|min:1|max:65535',
            'listen_addresses' => 'nullable|array',
            'listen_addresses.*' => 'required|string',
            'disable_password_auth' => 'boolean',
            'ciphers' => 'nullable|array',
            'ciphers.*' => 'required|string',
            'key_exchange' => 'nullable|array',
            'key_exchange.*' => 'required|string',
            'mac' => 'nullable|array',
            'mac.*' => 'required|string',
        ]);

        $operations = [];
        $basePath = ['service', 'ssh'];

        // Delete and rebuild
        $operations[] = ['action' => 'delete', 'path' => $basePath];

        if ($request->filled('port')) {
            $operations[] = [
                'action' => 'set',
                'path' => array_merge($basePath, ['port']),
                'value' => (string) $request->input('port'),
            ];
        }

        foreach ($request->input('listen_addresses', []) as $addr) {
            $operations[] = [
                'action' => 'set',
                'path' => array_merge($basePath, ['listen-address', $addr]),
            ];
        }

        if ($request->boolean('disable_password_auth')) {
            $operations[] = [
                'action' => 'set',
                'path' => array_merge($basePath, ['disable-password-authentication']),
            ];
        }

        foreach ($request->input('ciphers', []) as $cipher) {
            $operations[] = [
                'action' => 'set',
                'path' => array_merge($basePath, ['ciphers', $cipher]),
            ];
        }

        foreach ($request->input('key_exchange', []) as $kex) {
            $operations[] = [
                'action' => 'set',
                'path' => array_merge($basePath, ['key-exchange', $kex]),
            ];
        }

        foreach ($request->input('mac', []) as $mac) {
            $operations[] = [
                'action' => 'set',
                'path' => array_merge($basePath, ['mac', $mac]),
            ];
        }

        try {
            $this->applyConfig($operations);
            return redirect()->route('services.ssh')
                ->with('success', 'SSH configuration updated successfully.');
        } catch (\Exception $e) {
            return back()->with('error', "Failed to update SSH: {$e->getMessage()}");
        }
    }
}
