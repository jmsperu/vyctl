<?php

namespace App\Http\Controllers\Interfaces;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Concerns\InteractsWithVyos;
use Illuminate\Http\Request;
use Inertia\Inertia;

class BridgeController extends Controller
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
        $bridges = [];
        $fdb = [];
        $error = null;

        try {
            $result = $client->showConfigSafe(['interfaces', 'bridge']);
            $data = $this->unwrapConfig($result['data'] ?? [], ['interfaces', 'bridge']);

            foreach ($data as $name => $config) {
                $members = [];
                $memberData = $config['member']['interface'] ?? [];
                foreach ($memberData as $ifName => $ifConfig) {
                    $members[] = [
                        'name' => $ifName,
                        'cost' => $ifConfig['cost'] ?? '',
                        'priority' => $ifConfig['priority'] ?? '',
                    ];
                }

                // address can be a string or array
                $address = $config['address'] ?? '';
                if (is_array($address)) {
                    $address = implode(', ', $address);
                }

                $bridges[] = [
                    'name' => $name,
                    'address' => $address,
                    'description' => $config['description'] ?? '',
                    'members' => $members,
                    'stp' => isset($config['stp']),
                    'max_age' => $config['max-age'] ?? '',
                    'forward_delay' => $config['forward-delay'] ?? '',
                    'hello_time' => $config['hello-time'] ?? '',
                    'priority' => $config['priority'] ?? '',
                    'aging' => $config['aging'] ?? '',
                    'mac' => $config['mac'] ?? '',
                    'disabled' => isset($config['disable']),
                ];
            }
        } catch (\Exception $e) {
            $error = $e->getMessage();
        }

        // Fetch FDB table
        try {
            $fdbResult = $client->show(['bridge', 'forwarding']);
            $fdbOutput = $fdbResult['data'] ?? '';
            if (is_string($fdbOutput)) {
                $fdb = $this->parseFdb($fdbOutput);
            }
        } catch (\Exception) {
            // FDB may not be available, ignore
        }

        return Inertia::render('Interfaces/Bridges', [
            'node' => $node->only('id', 'name', 'host'),
            'bridges' => $bridges,
            'fdb' => $fdb,
            'error' => $error,
        ]);
    }

    public function store(Request $request)
    {
        $request->validate([
            'name' => 'required|string|regex:/^br\d+$/',
            'address' => 'nullable|string',
            'description' => 'nullable|string|max:255',
            'members' => 'nullable|array',
            'members.*.name' => 'required|string',
            'members.*.cost' => 'nullable|integer|min:1|max:65535',
            'members.*.priority' => 'nullable|integer|min:0|max:63',
            'stp' => 'boolean',
            'max_age' => 'nullable|integer|min:6|max:40',
            'forward_delay' => 'nullable|integer|min:2|max:30',
            'hello_time' => 'nullable|integer|min:1|max:10',
            'priority' => 'nullable|integer|min:0|max:65535',
            'aging' => 'nullable|integer|min:0|max:1000000',
            'mac' => 'nullable|string|regex:/^([0-9a-fA-F]{2}:){5}[0-9a-fA-F]{2}$/',
            'disabled' => 'boolean',
        ]);

        $node = $this->getActiveNode();
        $client = $this->makeClient($node);
        $name = $request->name;
        $basePath = ['interfaces', 'bridge', $name];

        try {
            // Address
            if ($request->filled('address')) {
                $client->set([...$basePath, 'address'], $request->address);
            }

            // Description
            if ($request->filled('description')) {
                $client->set([...$basePath, 'description'], $request->description);
            }

            // Members
            foreach ($request->input('members', []) as $member) {
                $memberPath = [...$basePath, 'member', 'interface', $member['name']];
                if (!empty($member['cost'])) {
                    $client->set([...$memberPath, 'cost'], (string) $member['cost']);
                } else {
                    // Just add the member interface (creates the node)
                    $client->set($memberPath);
                }
                if (!empty($member['priority'])) {
                    $client->set([...$memberPath, 'priority'], (string) $member['priority']);
                }
            }

            // STP
            if ($request->boolean('stp')) {
                $client->set([...$basePath, 'stp']);
            }

            // STP settings
            if ($request->filled('max_age')) {
                $client->set([...$basePath, 'max-age'], (string) $request->max_age);
            }
            if ($request->filled('forward_delay')) {
                $client->set([...$basePath, 'forward-delay'], (string) $request->forward_delay);
            }
            if ($request->filled('hello_time')) {
                $client->set([...$basePath, 'hello-time'], (string) $request->hello_time);
            }
            if ($request->filled('priority')) {
                $client->set([...$basePath, 'priority'], (string) $request->priority);
            }
            if ($request->filled('aging')) {
                $client->set([...$basePath, 'aging'], (string) $request->aging);
            }
            if ($request->filled('mac')) {
                $client->set([...$basePath, 'mac'], $request->mac);
            }
            if ($request->boolean('disabled')) {
                $client->set([...$basePath, 'disable']);
            }

            $client->commit();
            $this->audit($node, 'set', $basePath);

            return back()->with('success', "Bridge '{$name}' created.");
        } catch (\Exception $e) {
            return back()->with('error', "Failed to create bridge: {$e->getMessage()}");
        }
    }

    public function update(Request $request, string $name)
    {
        $request->validate([
            'address' => 'nullable|string',
            'description' => 'nullable|string|max:255',
            'members' => 'nullable|array',
            'members.*.name' => 'required|string',
            'members.*.cost' => 'nullable|integer|min:1|max:65535',
            'members.*.priority' => 'nullable|integer|min:0|max:63',
            'stp' => 'boolean',
            'max_age' => 'nullable|integer|min:6|max:40',
            'forward_delay' => 'nullable|integer|min:2|max:30',
            'hello_time' => 'nullable|integer|min:1|max:10',
            'priority' => 'nullable|integer|min:0|max:65535',
            'aging' => 'nullable|integer|min:0|max:1000000',
            'mac' => 'nullable|string|regex:/^([0-9a-fA-F]{2}:){5}[0-9a-fA-F]{2}$/',
            'disabled' => 'boolean',
        ]);

        $node = $this->getActiveNode();
        $client = $this->makeClient($node);
        $basePath = ['interfaces', 'bridge', $name];

        try {
            // Delete and rebuild
            try {
                $client->delete($basePath);
            } catch (\Exception) {
            }

            // Address
            if ($request->filled('address')) {
                $client->set([...$basePath, 'address'], $request->address);
            }

            // Description
            if ($request->filled('description')) {
                $client->set([...$basePath, 'description'], $request->description);
            }

            // Members
            foreach ($request->input('members', []) as $member) {
                $memberPath = [...$basePath, 'member', 'interface', $member['name']];
                if (!empty($member['cost'])) {
                    $client->set([...$memberPath, 'cost'], (string) $member['cost']);
                } else {
                    $client->set($memberPath);
                }
                if (!empty($member['priority'])) {
                    $client->set([...$memberPath, 'priority'], (string) $member['priority']);
                }
            }

            // STP
            if ($request->boolean('stp')) {
                $client->set([...$basePath, 'stp']);
            }

            // STP settings
            if ($request->filled('max_age')) {
                $client->set([...$basePath, 'max-age'], (string) $request->max_age);
            }
            if ($request->filled('forward_delay')) {
                $client->set([...$basePath, 'forward-delay'], (string) $request->forward_delay);
            }
            if ($request->filled('hello_time')) {
                $client->set([...$basePath, 'hello-time'], (string) $request->hello_time);
            }
            if ($request->filled('priority')) {
                $client->set([...$basePath, 'priority'], (string) $request->priority);
            }
            if ($request->filled('aging')) {
                $client->set([...$basePath, 'aging'], (string) $request->aging);
            }
            if ($request->filled('mac')) {
                $client->set([...$basePath, 'mac'], $request->mac);
            }
            if ($request->boolean('disabled')) {
                $client->set([...$basePath, 'disable']);
            }

            $client->commit();
            $this->audit($node, 'set', $basePath);

            return back()->with('success', "Bridge '{$name}' updated.");
        } catch (\Exception $e) {
            return back()->with('error', "Failed to update bridge: {$e->getMessage()}");
        }
    }

    public function destroy(string $name)
    {
        $node = $this->getActiveNode();
        $client = $this->makeClient($node);

        try {
            $client->delete(['interfaces', 'bridge', $name]);
            $client->commit();
            $this->audit($node, 'delete', ['interfaces', 'bridge', $name]);

            return back()->with('success', "Bridge '{$name}' deleted.");
        } catch (\Exception $e) {
            return back()->with('error', "Failed to delete bridge: {$e->getMessage()}");
        }
    }

    /**
     * Parse FDB text output into structured array.
     *
     * Expected format:
     * port    mac address        vlan    ageing timer
     * ethX    aa:bb:cc:dd:ee:ff  1       123.45
     */
    private function parseFdb(string $output): array
    {
        $lines = explode("\n", trim($output));
        $entries = [];

        foreach ($lines as $line) {
            $line = trim($line);
            // Skip header and empty lines
            if (empty($line) || str_starts_with($line, 'port') || str_starts_with($line, '---')) {
                continue;
            }

            // Split by whitespace
            $parts = preg_split('/\s+/', $line);
            if (count($parts) >= 4) {
                $entries[] = [
                    'port' => $parts[0],
                    'mac' => $parts[1],
                    'vlan' => $parts[2],
                    'aging' => $parts[3],
                ];
            } elseif (count($parts) >= 2) {
                // Minimal format with just port and mac
                $entries[] = [
                    'port' => $parts[0],
                    'mac' => $parts[1],
                    'vlan' => $parts[2] ?? '',
                    'aging' => $parts[3] ?? '',
                ];
            }
        }

        return $entries;
    }
}
