<?php

namespace App\Http\Controllers\System;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Concerns\InteractsWithVyos;
use App\Models\User;
use Illuminate\Http\Request;
use Inertia\Inertia;

class UserController extends Controller
{
    use InteractsWithVyos;

    public function index()
    {
        $node = $this->getActiveNode();

        if (!$node) {
            return redirect()->route('nodes.create')
                ->with('error', 'Please add a VyOS node first.');
        }

        $config = [];
        $error = null;

        try {
            $loginData = $this->getConfig(['system', 'login']);

            $users = [];
            if (isset($loginData['user']) && is_array($loginData['user'])) {
                foreach ($loginData['user'] as $username => $userData) {
                    $sshKeys = [];
                    if (isset($userData['authentication']['public-keys']) && is_array($userData['authentication']['public-keys'])) {
                        foreach ($userData['authentication']['public-keys'] as $keyName => $keyData) {
                            $sshKeys[] = [
                                'name' => $keyName,
                                'type' => $keyData['type'] ?? 'ssh-rsa',
                                'key' => $keyData['key'] ?? '',
                            ];
                        }
                    }

                    $users[] = [
                        'username' => $username,
                        'full_name' => $userData['full-name'] ?? '',
                        'home_directory' => $userData['home-directory'] ?? '',
                        'ssh_keys' => $sshKeys,
                    ];
                }
            }

            $radius = [
                'servers' => [],
                'source_address' => '',
            ];
            if (isset($loginData['radius'])) {
                if (isset($loginData['radius']['source-address'])) {
                    $radius['source_address'] = $loginData['radius']['source-address'];
                }
                if (isset($loginData['radius']['server']) && is_array($loginData['radius']['server'])) {
                    foreach ($loginData['radius']['server'] as $address => $serverData) {
                        $radius['servers'][] = [
                            'address' => $address,
                            'secret' => $serverData['secret'] ?? '',
                            'port' => $serverData['port'] ?? '1812',
                            'timeout' => $serverData['timeout'] ?? '2',
                        ];
                    }
                }
            }

            $config = [
                'users' => $users,
                'radius' => $radius,
            ];
        } catch (\Exception $e) {
            $error = $e->getMessage();
        }

        // Fetch logged-in users
        $loginUsers = '';
        try {
            $client = $this->makeClient($node);
            $loginResult = $client->show(['system', 'login-users']);
            $loginUsers = $loginResult['data'] ?? '';
        } catch (\Exception $e) {
            // Login users info may not be available
        }

        return Inertia::render('System/Users', [
            'node' => $node->only('id', 'name', 'host'),
            'config' => $config,
            'loginUsers' => $loginUsers,
            'error' => $error,
            'appUsers' => User::select('id', 'name', 'email', 'role')->get(),
        ]);
    }

    public function store(Request $request)
    {
        $node = $this->getActiveNode();

        if (!$node) {
            return back()->with('error', 'No active node selected.');
        }

        $validated = $request->validate([
            'username' => 'required|string|max:255|regex:/^[a-zA-Z][a-zA-Z0-9._-]*$/',
            'full_name' => 'nullable|string|max:255',
            'password' => 'required|string|min:1',
            'role' => 'nullable|in:admin,operator,readonly',
            'ssh_keys' => 'nullable|array',
            'ssh_keys.*.name' => 'required|string|max:255',
            'ssh_keys.*.type' => 'required|string|in:ssh-rsa,ssh-dss,ssh-ed25519,ecdsa-sha2-nistp256,ecdsa-sha2-nistp384,ecdsa-sha2-nistp521',
            'ssh_keys.*.key' => 'required|string',
        ]);

        $operations = [];
        $username = $validated['username'];
        $basePath = ['system', 'login', 'user', $username];

        // Set password
        $operations[] = ['action' => 'set', 'path' => array_merge($basePath, ['authentication', 'plaintext-password']), 'value' => $validated['password']];

        // Set full name
        if (!empty($validated['full_name'])) {
            $operations[] = ['action' => 'set', 'path' => array_merge($basePath, ['full-name']), 'value' => $validated['full_name']];
        }

        // Set SSH keys
        if (!empty($validated['ssh_keys'])) {
            foreach ($validated['ssh_keys'] as $key) {
                $keyPath = array_merge($basePath, ['authentication', 'public-keys', $key['name']]);
                $operations[] = ['action' => 'set', 'path' => array_merge($keyPath, ['type']), 'value' => $key['type']];
                $operations[] = ['action' => 'set', 'path' => array_merge($keyPath, ['key']), 'value' => $key['key']];
            }
        }

        try {
            $this->applyConfig($operations);
            return back()->with('success', "User '{$username}' created successfully.");
        } catch (\Exception $e) {
            return back()->with('error', "Failed to create user: {$e->getMessage()}");
        }
    }

    public function update(Request $request, string $username)
    {
        $node = $this->getActiveNode();

        if (!$node) {
            return back()->with('error', 'No active node selected.');
        }

        $validated = $request->validate([
            'full_name' => 'nullable|string|max:255',
            'password' => 'nullable|string|min:1',
            'role' => 'nullable|in:admin,operator,readonly',
            'ssh_keys' => 'nullable|array',
            'ssh_keys.*.name' => 'required|string|max:255',
            'ssh_keys.*.type' => 'required|string|in:ssh-rsa,ssh-dss,ssh-ed25519,ecdsa-sha2-nistp256,ecdsa-sha2-nistp384,ecdsa-sha2-nistp521',
            'ssh_keys.*.key' => 'required|string',
        ]);

        $operations = [];
        $basePath = ['system', 'login', 'user', $username];

        // Update password if provided
        if (!empty($validated['password'])) {
            $operations[] = ['action' => 'set', 'path' => array_merge($basePath, ['authentication', 'plaintext-password']), 'value' => $validated['password']];
        }

        // Update full name
        if (isset($validated['full_name'])) {
            if ($validated['full_name']) {
                $operations[] = ['action' => 'set', 'path' => array_merge($basePath, ['full-name']), 'value' => $validated['full_name']];
            } else {
                $operations[] = ['action' => 'delete', 'path' => array_merge($basePath, ['full-name'])];
            }
        }

        // Update SSH keys - delete existing then re-add
        if (isset($validated['ssh_keys'])) {
            try {
                $client = $this->makeClient($node);
                $client->delete(array_merge($basePath, ['authentication', 'public-keys']));
                $this->audit($node, 'delete', array_merge($basePath, ['authentication', 'public-keys']));
            } catch (\Exception $e) {
                // Ignore if no keys exist
            }

            foreach ($validated['ssh_keys'] as $key) {
                $keyPath = array_merge($basePath, ['authentication', 'public-keys', $key['name']]);
                $operations[] = ['action' => 'set', 'path' => array_merge($keyPath, ['type']), 'value' => $key['type']];
                $operations[] = ['action' => 'set', 'path' => array_merge($keyPath, ['key']), 'value' => $key['key']];
            }
        }

        try {
            if (!empty($operations)) {
                $this->applyConfig($operations);
            }
            return back()->with('success', "User '{$username}' updated successfully.");
        } catch (\Exception $e) {
            return back()->with('error', "Failed to update user: {$e->getMessage()}");
        }
    }

    public function destroy(string $username)
    {
        $node = $this->getActiveNode();

        if (!$node) {
            return back()->with('error', 'No active node selected.');
        }

        // Prevent deleting the last user
        try {
            $loginData = $this->getConfig(['system', 'login']);
            $userCount = isset($loginData['user']) && is_array($loginData['user']) ? count($loginData['user']) : 0;

            if ($userCount <= 1) {
                return back()->with('error', 'Cannot delete the last user. At least one user must remain.');
            }
        } catch (\Exception $e) {
            return back()->with('error', "Failed to check users: {$e->getMessage()}");
        }

        try {
            $this->applyConfig([
                ['action' => 'delete', 'path' => ['system', 'login', 'user', $username]],
            ]);
            return back()->with('success', "User '{$username}' deleted successfully.");
        } catch (\Exception $e) {
            return back()->with('error', "Failed to delete user: {$e->getMessage()}");
        }
    }
}
