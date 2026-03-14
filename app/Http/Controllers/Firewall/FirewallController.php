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
            $firewallConfig = $client->showConfig(['firewall']);
        } catch (\Exception $e) {
            $error = $e->getMessage();
        }

        return Inertia::render('Firewall/Index', [
            'node' => $node->only('id', 'name', 'host'),
            'firewallConfig' => $firewallConfig['data'] ?? [],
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
            $groups = $client->showConfig(['firewall', 'group']);
        } catch (\Exception $e) {
            $error = $e->getMessage();
        }

        return Inertia::render('Firewall/Groups', [
            'node' => $node->only('id', 'name', 'host'),
            'groups' => $groups['data'] ?? [],
            'error' => $error,
        ]);
    }

    public function storeGroup(Request $request)
    {
        $request->validate([
            'type' => 'required|string|in:address-group,network-group,port-group,interface-group',
            'name' => 'required|string|max:255',
            'members' => 'required|array|min:1',
            'members.*' => 'required|string',
            'description' => 'nullable|string|max:255',
        ]);

        $type = $request->input('type');
        $name = $request->input('name');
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
