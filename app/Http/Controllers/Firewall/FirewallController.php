<?php

namespace App\Http\Controllers\Firewall;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Concerns\InteractsWithVyos;
use Illuminate\Http\Request;
use Inertia\Inertia;

class FirewallController extends Controller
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
        $firewallConfig = [];
        $error = null;

        try {
            $result = $client->showConfigSafe(['firewall']);
            $firewallConfig = $this->unwrapConfig($result['data'] ?? [], ['firewall']);
        } catch (\Exception $e) {
            $error = $e->getMessage();
        }

        return Inertia::render('Firewall/Index', [
            'node' => $node->only('id', 'name', 'host'),
            'firewallConfig' => $firewallConfig,
            'error' => $error,
        ]);
    }

    public function groups()
    {
        $node = $this->getActiveNode();

        if (!$node) {
            return redirect()->route('nodes.create')
                ->with('error', 'Please add a VyOS node first.');
        }

        $client = $this->makeClient($node);
        $groups = [];
        $error = null;

        try {
            $result = $client->showConfigSafe(['firewall', 'group']);
            $groups = $this->unwrapConfig($result['data'] ?? [], ['firewall', 'group']);
        } catch (\Exception $e) {
            $error = $e->getMessage();
        }

        return Inertia::render('Firewall/Groups', [
            'node' => $node->only('id', 'name', 'host'),
            'groups' => $groups,
            'error' => $error,
        ]);
    }

    public function storeGroup(Request $request)
    {
        $request->validate([
            'type' => 'required|string|in:address-group,network-group,port-group,interface-group',
            'name' => 'required|string|max:255|regex:/^[a-zA-Z0-9._-]+$/',
            'members' => 'required|array|min:1',
            'members.*' => 'required|string',
            'description' => 'nullable|string|max:255',
        ], [
            'name.regex' => 'Group name can only contain alphanumeric characters, hyphens, underscores and dots.',
        ]);

        $type = $request->input('type');
        $name = preg_replace('/[^a-zA-Z0-9._-]/', '-', $request->input('name'));
        $members = $request->input('members');
        $description = $request->input('description');

        $operations = [];

        // Determine the member key based on group type
        $memberKey = match ($type) {
            'address-group' => 'address',
            'network-group' => 'network',
            'port-group' => 'port',
            'interface-group' => 'interface',
        };

        foreach ($members as $member) {
            $operations[] = [
                'action' => 'set',
                'path' => ['firewall', 'group', $type, $name, $memberKey, $member],
            ];
        }

        if ($description) {
            $operations[] = [
                'action' => 'set',
                'path' => ['firewall', 'group', $type, $name, 'description'],
                'value' => $description,
            ];
        }

        try {
            $this->applyConfig($operations);
            return redirect()->route('firewall.groups')
                ->with('success', "Group '{$name}' created successfully.");
        } catch (\Exception $e) {
            return back()->with('error', "Failed to create group: {$e->getMessage()}");
        }
    }

    public function stats()
    {
        $node = $this->getActiveNode();

        if (!$node) {
            return response()->json(['error' => 'No active node'], 400);
        }

        $client = $this->makeClient($node);

        try {
            $result = $client->show(['firewall', 'statistics']);
            return response()->json([
                'stats' => $result['data'] ?? '',
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'stats' => null,
                'error' => $e->getMessage(),
            ]);
        }
    }

    public function deleteGroup(string $type, string $name)
    {
        $operations = [
            [
                'action' => 'delete',
                'path' => ['firewall', 'group', $type, $name],
            ],
        ];

        try {
            $this->applyConfig($operations);
            return redirect()->route('firewall.groups')
                ->with('success', "Group '{$name}' deleted successfully.");
        } catch (\Exception $e) {
            return back()->with('error', "Failed to delete group: {$e->getMessage()}");
        }
    }
}
