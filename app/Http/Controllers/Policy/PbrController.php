<?php

namespace App\Http\Controllers\Policy;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Concerns\InteractsWithVyos;
use Illuminate\Http\Request;
use Inertia\Inertia;

class PbrController extends Controller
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
        $policies = [];
        $policies6 = [];
        $error = null;

        try {
            // IPv4 PBR
            $result = $client->showConfigSafe(['policy', 'route']);
            $data = $this->unwrapConfig($result['data'] ?? [], ['policy', 'route']);

            foreach ($data as $name => $config) {
                $policies[] = $this->parsePbrPolicy($name, $config);
            }
        } catch (\Exception $e) {
            // No IPv4 PBR configured
        }

        try {
            // IPv6 PBR
            $result6 = $client->showConfigSafe(['policy', 'route6']);
            $data6 = $this->unwrapConfig($result6['data'] ?? [], ['policy', 'route6']);

            foreach ($data6 as $name => $config) {
                $policies6[] = $this->parsePbrPolicy($name, $config);
            }
        } catch (\Exception $e) {
            $error = $e->getMessage();
        }

        return Inertia::render('Policy/Pbr', [
            'node' => $node->only('id', 'name', 'host'),
            'policies' => $policies,
            'policies6' => $policies6,
            'error' => $error,
        ]);
    }

    protected function parsePbrPolicy(string $name, array $config): array
    {
        $rules = [];
        if (isset($config['rule']) && is_array($config['rule'])) {
            foreach ($config['rule'] as $num => $ruleConfig) {
                $rules[] = [
                    'number' => (int) $num,
                    'description' => $ruleConfig['description'] ?? '',
                    'source_address' => $ruleConfig['source']['address'] ?? '',
                    'source_port' => $ruleConfig['source']['port'] ?? '',
                    'destination_address' => $ruleConfig['destination']['address'] ?? '',
                    'destination_port' => $ruleConfig['destination']['port'] ?? '',
                    'protocol' => $ruleConfig['protocol'] ?? '',
                    'set_table' => $ruleConfig['set']['table'] ?? '',
                    'set_mark' => $ruleConfig['set']['mark'] ?? '',
                    'disabled' => isset($ruleConfig['disable']),
                ];
            }
            usort($rules, fn($a, $b) => $a['number'] - $b['number']);
        }

        return [
            'name' => $name,
            'rules' => $rules,
        ];
    }

    public function store(Request $request)
    {
        $request->validate([
            'family' => 'required|in:route,route6',
            'name' => 'required|string|max:255',
            'rules' => 'required|array|min:1',
            'rules.*.number' => 'required|integer|min:1|max:65535',
        ]);

        $node = $this->getActiveNode();
        $client = $this->makeClient($node);
        $family = $request->family;
        $name = $request->name;

        try {
            // Delete existing policy if updating
            try {
                $client->delete(['policy', $family, $name]);
            } catch (\Exception) {
            }

            foreach ($request->rules as $rule) {
                $num = (string) $rule['number'];
                $basePath = ['policy', $family, $name, 'rule', $num];

                if (!empty($rule['description'])) {
                    $client->set([...$basePath, 'description'], $rule['description']);
                }
                if (!empty($rule['source_address'])) {
                    $client->set([...$basePath, 'source', 'address'], $rule['source_address']);
                }
                if (!empty($rule['source_port'])) {
                    $client->set([...$basePath, 'source', 'port'], (string) $rule['source_port']);
                }
                if (!empty($rule['destination_address'])) {
                    $client->set([...$basePath, 'destination', 'address'], $rule['destination_address']);
                }
                if (!empty($rule['destination_port'])) {
                    $client->set([...$basePath, 'destination', 'port'], (string) $rule['destination_port']);
                }
                if (!empty($rule['protocol'])) {
                    $client->set([...$basePath, 'protocol'], $rule['protocol']);
                }
                if (!empty($rule['set_table'])) {
                    $client->set([...$basePath, 'set', 'table'], (string) $rule['set_table']);
                }
                if (!empty($rule['set_mark'])) {
                    $client->set([...$basePath, 'set', 'mark'], (string) $rule['set_mark']);
                }
                if (!empty($rule['disabled'])) {
                    $client->set([...$basePath, 'disable']);
                }
            }

            $client->commit();
            $this->audit($node, 'set', ['policy', $family, $name]);

            return back()->with('success', "PBR policy '{$name}' saved.");
        } catch (\Exception $e) {
            return back()->with('error', "Failed to save PBR policy: {$e->getMessage()}");
        }
    }

    public function destroy(string $family, string $name)
    {
        $node = $this->getActiveNode();
        $client = $this->makeClient($node);

        try {
            $client->delete(['policy', $family, $name]);
            $client->commit();
            $this->audit($node, 'delete', ['policy', $family, $name]);

            return back()->with('success', "PBR policy '{$name}' deleted.");
        } catch (\Exception $e) {
            return back()->with('error', "Failed to delete PBR policy: {$e->getMessage()}");
        }
    }
}
