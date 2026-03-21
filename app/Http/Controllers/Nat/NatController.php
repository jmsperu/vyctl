<?php

namespace App\Http\Controllers\Nat;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Concerns\InteractsWithVyos;
use Illuminate\Http\Request;
use Inertia\Inertia;

class NatController extends Controller
{
    use InteractsWithVyos;

    public function source()
    {
        $node = $this->getActiveNode();

        if (!$node) {
            return redirect()->route('nodes.create')
                ->with('error', 'Please add a VyOS node first.');
        }

        $client = $this->makeClient($node);
        $rules = [];
        $error = null;

        try {
            $result = $client->showConfigSafe(['nat', 'source', 'rule']);
            $rules = $this->unwrapConfig($result['data'] ?? [], ['nat', 'source', 'rule']);
        } catch (\Exception $e) {
            $error = $e->getMessage();
        }

        if (!is_array($rules)) {
            $rules = [];
        }

        return Inertia::render('Nat/Source', [
            'node' => $node->only('id', 'name', 'host'),
            'rules' => $rules,
            'error' => $error,
        ]);
    }

    public function destination()
    {
        $node = $this->getActiveNode();

        if (!$node) {
            return redirect()->route('nodes.create')
                ->with('error', 'Please add a VyOS node first.');
        }

        $client = $this->makeClient($node);
        $rules = [];
        $error = null;

        try {
            $result = $client->showConfigSafe(['nat', 'destination', 'rule']);
            $rules = $this->unwrapConfig($result['data'] ?? [], ['nat', 'destination', 'rule']);
        } catch (\Exception $e) {
            $error = $e->getMessage();
        }

        if (!is_array($rules)) {
            $rules = [];
        }

        return Inertia::render('Nat/Destination', [
            'node' => $node->only('id', 'name', 'host'),
            'rules' => $rules,
            'error' => $error,
        ]);
    }

    public function sourceStats()
    {
        $node = $this->getActiveNode();

        if (!$node) {
            return response()->json(['error' => 'No active node'], 400);
        }

        $client = $this->makeClient($node);

        try {
            $result = $client->show(['nat', 'source', 'statistics']);
            return response()->json(['stats' => $result['data'] ?? '']);
        } catch (\Exception $e) {
            return response()->json(['stats' => null, 'error' => $e->getMessage()]);
        }
    }

    public function destinationStats()
    {
        $node = $this->getActiveNode();

        if (!$node) {
            return response()->json(['error' => 'No active node'], 400);
        }

        $client = $this->makeClient($node);

        try {
            $result = $client->show(['nat', 'destination', 'statistics']);
            return response()->json(['stats' => $result['data'] ?? '']);
        } catch (\Exception $e) {
            return response()->json(['stats' => null, 'error' => $e->getMessage()]);
        }
    }

    public function storeSource(Request $request)
    {
        $request->validate([
            'rule_number' => 'required|integer|min:1|max:999999',
            'description' => 'nullable|string|max:255',
            'outbound_interface' => 'nullable|string',
            'source_address' => 'nullable|string',
            'source_port' => 'nullable|string',
            'translation_address' => 'nullable|string',
            'translation_port' => 'nullable|string',
            'masquerade' => 'nullable|boolean',
            'exclude' => 'nullable|boolean',
            'log' => 'nullable|boolean',
        ]);

        $ruleNum = $request->input('rule_number');
        $basePath = ['nat', 'source', 'rule', (string)$ruleNum];

        $operations = $this->buildSourceOperations($basePath, $request);

        try {
            $this->applyConfig($operations);
            return redirect()->route('nat.source')
                ->with('success', "Source NAT rule {$ruleNum} created successfully.");
        } catch (\Exception $e) {
            return back()->with('error', "Failed to create rule: {$e->getMessage()}");
        }
    }

    public function storeDestination(Request $request)
    {
        $request->validate([
            'rule_number' => 'required|integer|min:1|max:999999',
            'description' => 'nullable|string|max:255',
            'inbound_interface' => 'nullable|string',
            'destination_address' => 'nullable|string',
            'destination_port' => 'nullable|string',
            'translation_address' => 'nullable|string',
            'translation_port' => 'nullable|string',
            'exclude' => 'nullable|boolean',
            'log' => 'nullable|boolean',
        ]);

        $ruleNum = $request->input('rule_number');
        $basePath = ['nat', 'destination', 'rule', (string)$ruleNum];

        $operations = $this->buildDestinationOperations($basePath, $request);

        try {
            $this->applyConfig($operations);
            return redirect()->route('nat.destination')
                ->with('success', "Destination NAT rule {$ruleNum} created successfully.");
        } catch (\Exception $e) {
            return back()->with('error', "Failed to create rule: {$e->getMessage()}");
        }
    }

    public function updateSource(Request $request, int $rule)
    {
        $request->validate([
            'description' => 'nullable|string|max:255',
            'outbound_interface' => 'nullable|string',
            'source_address' => 'nullable|string',
            'source_port' => 'nullable|string',
            'translation_address' => 'nullable|string',
            'translation_port' => 'nullable|string',
            'masquerade' => 'nullable|boolean',
            'exclude' => 'nullable|boolean',
            'log' => 'nullable|boolean',
        ]);

        $basePath = ['nat', 'source', 'rule', (string)$rule];

        $operations = [
            ['action' => 'delete', 'path' => $basePath],
        ];

        $operations = array_merge($operations, $this->buildSourceOperations($basePath, $request));

        try {
            $this->applyConfig($operations);
            return redirect()->route('nat.source')
                ->with('success', "Source NAT rule {$rule} updated successfully.");
        } catch (\Exception $e) {
            return back()->with('error', "Failed to update rule: {$e->getMessage()}");
        }
    }

    public function updateDestination(Request $request, int $rule)
    {
        $request->validate([
            'description' => 'nullable|string|max:255',
            'inbound_interface' => 'nullable|string',
            'destination_address' => 'nullable|string',
            'destination_port' => 'nullable|string',
            'translation_address' => 'nullable|string',
            'translation_port' => 'nullable|string',
            'exclude' => 'nullable|boolean',
            'log' => 'nullable|boolean',
        ]);

        $basePath = ['nat', 'destination', 'rule', (string)$rule];

        $operations = [
            ['action' => 'delete', 'path' => $basePath],
        ];

        $operations = array_merge($operations, $this->buildDestinationOperations($basePath, $request));

        try {
            $this->applyConfig($operations);
            return redirect()->route('nat.destination')
                ->with('success', "Destination NAT rule {$rule} updated successfully.");
        } catch (\Exception $e) {
            return back()->with('error', "Failed to update rule: {$e->getMessage()}");
        }
    }

    public function destroySource(int $rule)
    {
        $operations = [
            ['action' => 'delete', 'path' => ['nat', 'source', 'rule', (string)$rule]],
        ];

        try {
            $this->applyConfig($operations);
            return redirect()->route('nat.source')
                ->with('success', "Source NAT rule {$rule} deleted successfully.");
        } catch (\Exception $e) {
            return back()->with('error', "Failed to delete rule: {$e->getMessage()}");
        }
    }

    public function destroyDestination(int $rule)
    {
        $operations = [
            ['action' => 'delete', 'path' => ['nat', 'destination', 'rule', (string)$rule]],
        ];

        try {
            $this->applyConfig($operations);
            return redirect()->route('nat.destination')
                ->with('success', "Destination NAT rule {$rule} deleted successfully.");
        } catch (\Exception $e) {
            return back()->with('error', "Failed to delete rule: {$e->getMessage()}");
        }
    }

    private function buildSourceOperations(array $basePath, Request $request): array
    {
        $operations = [];

        if ($request->filled('description')) {
            $operations[] = [
                'action' => 'set',
                'path' => [...$basePath, 'description'],
                'value' => $request->input('description'),
            ];
        }

        if ($request->filled('outbound_interface')) {
            $operations[] = [
                'action' => 'set',
                'path' => [...$basePath, 'outbound-interface', 'name'],
                'value' => $request->input('outbound_interface'),
            ];
        }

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

        if ($request->boolean('masquerade')) {
            $operations[] = [
                'action' => 'set',
                'path' => [...$basePath, 'translation', 'address'],
                'value' => 'masquerade',
            ];
        } else {
            if ($request->filled('translation_address')) {
                $operations[] = [
                    'action' => 'set',
                    'path' => [...$basePath, 'translation', 'address'],
                    'value' => $request->input('translation_address'),
                ];
            }
        }

        if ($request->filled('translation_port')) {
            $operations[] = [
                'action' => 'set',
                'path' => [...$basePath, 'translation', 'port'],
                'value' => $request->input('translation_port'),
            ];
        }

        if ($request->boolean('exclude')) {
            $operations[] = [
                'action' => 'set',
                'path' => [...$basePath, 'exclude'],
            ];
        }

        if ($request->boolean('log')) {
            $operations[] = [
                'action' => 'set',
                'path' => [...$basePath, 'log'],
            ];
        }

        return $operations;
    }

    private function buildDestinationOperations(array $basePath, Request $request): array
    {
        $operations = [];

        if ($request->filled('description')) {
            $operations[] = [
                'action' => 'set',
                'path' => [...$basePath, 'description'],
                'value' => $request->input('description'),
            ];
        }

        if ($request->filled('inbound_interface')) {
            $operations[] = [
                'action' => 'set',
                'path' => [...$basePath, 'inbound-interface', 'name'],
                'value' => $request->input('inbound_interface'),
            ];
        }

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

        if ($request->filled('translation_address')) {
            $operations[] = [
                'action' => 'set',
                'path' => [...$basePath, 'translation', 'address'],
                'value' => $request->input('translation_address'),
            ];
        }

        if ($request->filled('translation_port')) {
            $operations[] = [
                'action' => 'set',
                'path' => [...$basePath, 'translation', 'port'],
                'value' => $request->input('translation_port'),
            ];
        }

        if ($request->boolean('exclude')) {
            $operations[] = [
                'action' => 'set',
                'path' => [...$basePath, 'exclude'],
            ];
        }

        if ($request->boolean('log')) {
            $operations[] = [
                'action' => 'set',
                'path' => [...$basePath, 'log'],
            ];
        }

        return $operations;
    }
}
