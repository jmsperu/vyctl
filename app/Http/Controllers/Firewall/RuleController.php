<?php

namespace App\Http\Controllers\Firewall;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Concerns\InteractsWithVyos;
use Illuminate\Http\Request;
use Inertia\Inertia;

class RuleController extends Controller
{
    use InteractsWithVyos;

    public function index(string $family, string $chain)
    {
        $node = $this->getActiveNode();

        if (!$node) {
            return redirect()->route('nodes.create')
                ->with('error', 'Please add a VyOS node first.');
        }

        $client = $this->makeClient($node);
        $rules = [];
        $groups = [];
        $error = null;

        try {
            $rules = $client->showConfig(['firewall', $family, 'name', $chain, 'rule']);
        } catch (\Exception $e) {
            // No rules yet is fine
            if (!str_contains($e->getMessage(), 'empty')) {
                $error = $e->getMessage();
            }
        }

        try {
            $groups = $client->showConfig(['firewall', 'group']);
        } catch (\Exception $e) {
            // No groups is fine
        }

        return Inertia::render('Firewall/Rules', [
            'node' => $node->only('id', 'name', 'host'),
            'family' => $family,
            'chain' => $chain,
            'rules' => $rules['data'] ?? [],
            'groups' => $groups['data'] ?? [],
            'error' => $error,
        ]);
    }

    public function store(Request $request, string $family, string $chain)
    {
        $request->validate([
            'rule_number' => 'required|integer|min:1|max:999999',
            'action' => 'required|string|in:accept,drop,reject,jump',
            'protocol' => 'nullable|string',
            'description' => 'nullable|string|max:255',
            'log' => 'nullable|boolean',
            'source_address' => 'nullable|string',
            'source_port' => 'nullable|string',
            'source_group' => 'nullable|string',
            'destination_address' => 'nullable|string',
            'destination_port' => 'nullable|string',
            'destination_group' => 'nullable|string',
            'state_new' => 'nullable|boolean',
            'state_established' => 'nullable|boolean',
            'state_related' => 'nullable|boolean',
            'state_invalid' => 'nullable|boolean',
        ]);

        $ruleNum = $request->input('rule_number');
        $basePath = ['firewall', $family, 'name', $chain, 'rule', (string)$ruleNum];

        $operations = $this->buildRuleOperations($basePath, $request);

        try {
            $this->applyConfig($operations);
            return redirect()->route('firewall.rules', [$family, $chain])
                ->with('success', "Rule {$ruleNum} created successfully.");
        } catch (\Exception $e) {
            return back()->with('error', "Failed to create rule: {$e->getMessage()}");
        }
    }

    public function update(Request $request, string $family, string $chain, int $rule)
    {
        $request->validate([
            'action' => 'required|string|in:accept,drop,reject,jump',
            'protocol' => 'nullable|string',
            'description' => 'nullable|string|max:255',
            'log' => 'nullable|boolean',
            'source_address' => 'nullable|string',
            'source_port' => 'nullable|string',
            'source_group' => 'nullable|string',
            'destination_address' => 'nullable|string',
            'destination_port' => 'nullable|string',
            'destination_group' => 'nullable|string',
            'state_new' => 'nullable|boolean',
            'state_established' => 'nullable|boolean',
            'state_related' => 'nullable|boolean',
            'state_invalid' => 'nullable|boolean',
        ]);

        $basePath = ['firewall', $family, 'name', $chain, 'rule', (string)$rule];

        // Delete old rule first, then recreate
        $operations = [
            ['action' => 'delete', 'path' => $basePath],
        ];

        $operations = array_merge($operations, $this->buildRuleOperations($basePath, $request));

        try {
            $this->applyConfig($operations);
            return redirect()->route('firewall.rules', [$family, $chain])
                ->with('success', "Rule {$rule} updated successfully.");
        } catch (\Exception $e) {
            return back()->with('error', "Failed to update rule: {$e->getMessage()}");
        }
    }

    public function destroy(string $family, string $chain, int $rule)
    {
        $operations = [
            [
                'action' => 'delete',
                'path' => ['firewall', $family, 'name', $chain, 'rule', (string)$rule],
            ],
        ];

        try {
            $this->applyConfig($operations);
            return redirect()->route('firewall.rules', [$family, $chain])
                ->with('success', "Rule {$rule} deleted successfully.");
        } catch (\Exception $e) {
            return back()->with('error', "Failed to delete rule: {$e->getMessage()}");
        }
    }

    private function buildRuleOperations(array $basePath, Request $request): array
    {
        $operations = [];

        // Action (required)
        $operations[] = [
            'action' => 'set',
            'path' => [...$basePath, 'action'],
            'value' => $request->input('action'),
        ];

        // Protocol
        if ($request->filled('protocol')) {
            $operations[] = [
                'action' => 'set',
                'path' => [...$basePath, 'protocol'],
                'value' => $request->input('protocol'),
            ];
        }

        // Description
        if ($request->filled('description')) {
            $operations[] = [
                'action' => 'set',
                'path' => [...$basePath, 'description'],
                'value' => $request->input('description'),
            ];
        }

        // Log
        if ($request->boolean('log')) {
            $operations[] = [
                'action' => 'set',
                'path' => [...$basePath, 'log'],
            ];
        }

        // Source
        if ($request->filled('source_address')) {
            $operations[] = [
                'action' => 'set',
                'path' => [...$basePath, 'source', 'address'],
                'value' => $request->input('source_address'),
            ];
        }
        if ($request->filled('source_port')) {
            $operations[] = [
                'action' => 'set',
                'path' => [...$basePath, 'source', 'port'],
                'value' => $request->input('source_port'),
            ];
        }
        if ($request->filled('source_group')) {
            $operations[] = [
                'action' => 'set',
                'path' => [...$basePath, 'source', 'group', 'address-group'],
                'value' => $request->input('source_group'),
            ];
        }

        // Destination
        if ($request->filled('destination_address')) {
            $operations[] = [
                'action' => 'set',
                'path' => [...$basePath, 'destination', 'address'],
                'value' => $request->input('destination_address'),
            ];
        }
        if ($request->filled('destination_port')) {
            $operations[] = [
                'action' => 'set',
                'path' => [...$basePath, 'destination', 'port'],
                'value' => $request->input('destination_port'),
            ];
        }
        if ($request->filled('destination_group')) {
            $operations[] = [
                'action' => 'set',
                'path' => [...$basePath, 'destination', 'group', 'address-group'],
                'value' => $request->input('destination_group'),
            ];
        }

        // State
        if ($request->boolean('state_new')) {
            $operations[] = [
                'action' => 'set',
                'path' => [...$basePath, 'state', 'new'],
            ];
        }
        if ($request->boolean('state_established')) {
            $operations[] = [
                'action' => 'set',
                'path' => [...$basePath, 'state', 'established'],
            ];
        }
        if ($request->boolean('state_related')) {
            $operations[] = [
                'action' => 'set',
                'path' => [...$basePath, 'state', 'related'],
            ];
        }
        if ($request->boolean('state_invalid')) {
            $operations[] = [
                'action' => 'set',
                'path' => [...$basePath, 'state', 'invalid'],
            ];
        }

        return $operations;
    }
}
