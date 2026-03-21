<?php

namespace App\Http\Controllers\Policy;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Concerns\InteractsWithVyos;
use Illuminate\Http\Request;
use Inertia\Inertia;

class PolicyController extends Controller
{
    use InteractsWithVyos;

    // ── Route Maps ─────────────────────────────────────

    public function routeMaps()
    {
        $node = $this->getActiveNode();

        if (!$node) {
            return redirect()->route('nodes.create')
                ->with('error', 'Please add a VyOS node first.');
        }

        $client = $this->makeClient($node);
        $routeMaps = [];
        $error = null;

        try {
            $result = $client->showConfigSafe(['policy', 'route-map']);
            $data = $this->unwrapConfig($result['data'] ?? [], ['policy', 'route-map']);

            foreach ($data as $name => $config) {
                $rules = [];
                if (isset($config['rule']) && is_array($config['rule'])) {
                    foreach ($config['rule'] as $seq => $ruleConfig) {
                        $rules[] = [
                            'sequence' => (int) $seq,
                            'action' => $ruleConfig['action'] ?? 'permit',
                            'match' => $ruleConfig['match'] ?? [],
                            'set' => $ruleConfig['set'] ?? [],
                            'description' => $ruleConfig['description'] ?? '',
                        ];
                    }
                    usort($rules, fn($a, $b) => $a['sequence'] - $b['sequence']);
                }
                $routeMaps[] = [
                    'name' => $name,
                    'rules' => $rules,
                ];
            }
        } catch (\Exception $e) {
            $error = $e->getMessage();
        }

        // Get prefix-lists and as-path lists for match conditions
        $prefixLists = [];
        $asPathLists = [];
        try {
            $policyConfig = $client->showConfigSafe(['policy']);
            $pData = $this->unwrapConfig($policyConfig['data'] ?? [], ['policy']);
            if (isset($pData['prefix-list'])) {
                $prefixLists = array_keys($pData['prefix-list']);
            }
            if (isset($pData['as-path-list'])) {
                $asPathLists = array_keys($pData['as-path-list']);
            }
        } catch (\Exception) {
        }

        return Inertia::render('Policy/RouteMaps', [
            'node' => $node->only('id', 'name', 'host'),
            'routeMaps' => $routeMaps,
            'prefixLists' => $prefixLists,
            'asPathLists' => $asPathLists,
            'error' => $error,
        ]);
    }

    public function storeRouteMap(Request $request)
    {
        $request->validate([
            'name' => 'required|string|max:255',
            'rules' => 'required|array|min:1',
            'rules.*.sequence' => 'required|integer|min:1|max:65535',
            'rules.*.action' => 'required|in:permit,deny',
        ]);

        $node = $this->getActiveNode();
        $client = $this->makeClient($node);

        try {
            $name = $request->name;

            // Delete existing route-map if updating
            try {
                $client->delete(['policy', 'route-map', $name]);
            } catch (\Exception) {
            }

            foreach ($request->rules as $rule) {
                $seq = (string) $rule['sequence'];
                $basePath = ['policy', 'route-map', $name, 'rule', $seq];

                $client->set([...$basePath, 'action'], $rule['action']);

                if (!empty($rule['description'])) {
                    $client->set([...$basePath, 'description'], $rule['description']);
                }

                // Match conditions
                if (!empty($rule['match_prefix_list'])) {
                    $client->set([...$basePath, 'match', 'ip', 'address', 'prefix-list'], $rule['match_prefix_list']);
                }
                if (!empty($rule['match_as_path'])) {
                    $client->set([...$basePath, 'match', 'as-path'], $rule['match_as_path']);
                }
                if (!empty($rule['match_community'])) {
                    $client->set([...$basePath, 'match', 'community', 'community-list'], $rule['match_community']);
                }

                // Set actions
                if (!empty($rule['set_local_pref'])) {
                    $client->set([...$basePath, 'set', 'local-preference'], (string) $rule['set_local_pref']);
                }
                if (!empty($rule['set_metric'])) {
                    $client->set([...$basePath, 'set', 'metric'], (string) $rule['set_metric']);
                }
                if (!empty($rule['set_as_path_prepend'])) {
                    $client->set([...$basePath, 'set', 'as-path', 'prepend'], $rule['set_as_path_prepend']);
                }
                if (!empty($rule['set_community'])) {
                    $client->set([...$basePath, 'set', 'community'], $rule['set_community']);
                }
            }

            $client->commit();
            $this->audit($node, 'set', ['policy', 'route-map', $name]);

            return back()->with('success', "Route-map '{$name}' saved.");
        } catch (\Exception $e) {
            return back()->with('error', "Failed to save route-map: {$e->getMessage()}");
        }
    }

    public function destroyRouteMap(string $name)
    {
        $node = $this->getActiveNode();
        $client = $this->makeClient($node);

        try {
            $client->delete(['policy', 'route-map', $name]);
            $client->commit();
            $this->audit($node, 'delete', ['policy', 'route-map', $name]);

            return back()->with('success', "Route-map '{$name}' deleted.");
        } catch (\Exception $e) {
            return back()->with('error', "Failed to delete route-map: {$e->getMessage()}");
        }
    }

    // ── Prefix Lists ───────────────────────────────────

    public function prefixLists()
    {
        $node = $this->getActiveNode();

        if (!$node) {
            return redirect()->route('nodes.create')
                ->with('error', 'Please add a VyOS node first.');
        }

        $client = $this->makeClient($node);
        $prefixLists = [];
        $error = null;

        try {
            $result = $client->showConfigSafe(['policy', 'prefix-list']);
            $data = $this->unwrapConfig($result['data'] ?? [], ['policy', 'prefix-list']);

            foreach ($data as $name => $config) {
                $rules = [];
                if (isset($config['rule']) && is_array($config['rule'])) {
                    foreach ($config['rule'] as $seq => $ruleConfig) {
                        $rules[] = [
                            'sequence' => (int) $seq,
                            'action' => $ruleConfig['action'] ?? 'permit',
                            'prefix' => $ruleConfig['prefix'] ?? '',
                            'le' => $ruleConfig['le'] ?? '',
                            'ge' => $ruleConfig['ge'] ?? '',
                            'description' => $ruleConfig['description'] ?? '',
                        ];
                    }
                    usort($rules, fn($a, $b) => $a['sequence'] - $b['sequence']);
                }
                $prefixLists[] = [
                    'name' => $name,
                    'rules' => $rules,
                ];
            }
        } catch (\Exception $e) {
            $error = $e->getMessage();
        }

        return Inertia::render('Policy/PrefixLists', [
            'node' => $node->only('id', 'name', 'host'),
            'prefixLists' => $prefixLists,
            'error' => $error,
        ]);
    }

    public function storePrefixList(Request $request)
    {
        $request->validate([
            'name' => 'required|string|max:255',
            'rules' => 'required|array|min:1',
            'rules.*.sequence' => 'required|integer|min:1|max:65535',
            'rules.*.action' => 'required|in:permit,deny',
            'rules.*.prefix' => 'required|string',
        ]);

        $node = $this->getActiveNode();
        $client = $this->makeClient($node);

        try {
            $name = $request->name;

            try {
                $client->delete(['policy', 'prefix-list', $name]);
            } catch (\Exception) {
            }

            foreach ($request->rules as $rule) {
                $seq = (string) $rule['sequence'];
                $basePath = ['policy', 'prefix-list', $name, 'rule', $seq];

                $client->set([...$basePath, 'action'], $rule['action']);
                $client->set([...$basePath, 'prefix'], $rule['prefix']);

                if (!empty($rule['le'])) {
                    $client->set([...$basePath, 'le'], (string) $rule['le']);
                }
                if (!empty($rule['ge'])) {
                    $client->set([...$basePath, 'ge'], (string) $rule['ge']);
                }
                if (!empty($rule['description'])) {
                    $client->set([...$basePath, 'description'], $rule['description']);
                }
            }

            $client->commit();
            $this->audit($node, 'set', ['policy', 'prefix-list', $name]);

            return back()->with('success', "Prefix-list '{$name}' saved.");
        } catch (\Exception $e) {
            return back()->with('error', "Failed to save prefix-list: {$e->getMessage()}");
        }
    }

    public function destroyPrefixList(string $name)
    {
        $node = $this->getActiveNode();
        $client = $this->makeClient($node);

        try {
            $client->delete(['policy', 'prefix-list', $name]);
            $client->commit();
            $this->audit($node, 'delete', ['policy', 'prefix-list', $name]);

            return back()->with('success', "Prefix-list '{$name}' deleted.");
        } catch (\Exception $e) {
            return back()->with('error', "Failed to delete prefix-list: {$e->getMessage()}");
        }
    }

    // ── AS-Path Lists ──────────────────────────────────

    public function asPathLists()
    {
        $node = $this->getActiveNode();

        if (!$node) {
            return redirect()->route('nodes.create')
                ->with('error', 'Please add a VyOS node first.');
        }

        $client = $this->makeClient($node);
        $asPathLists = [];
        $error = null;

        try {
            $result = $client->showConfigSafe(['policy', 'as-path-list']);
            $data = $this->unwrapConfig($result['data'] ?? [], ['policy', 'as-path-list']);

            foreach ($data as $name => $config) {
                $rules = [];
                if (isset($config['rule']) && is_array($config['rule'])) {
                    foreach ($config['rule'] as $seq => $ruleConfig) {
                        $rules[] = [
                            'sequence' => (int) $seq,
                            'action' => $ruleConfig['action'] ?? 'permit',
                            'regex' => $ruleConfig['regex'] ?? '',
                            'description' => $ruleConfig['description'] ?? '',
                        ];
                    }
                    usort($rules, fn($a, $b) => $a['sequence'] - $b['sequence']);
                }
                $asPathLists[] = [
                    'name' => $name,
                    'rules' => $rules,
                ];
            }
        } catch (\Exception $e) {
            $error = $e->getMessage();
        }

        return Inertia::render('Policy/AsPathLists', [
            'node' => $node->only('id', 'name', 'host'),
            'asPathLists' => $asPathLists,
            'error' => $error,
        ]);
    }

    public function storeAsPathList(Request $request)
    {
        $request->validate([
            'name' => 'required|string|max:255',
            'rules' => 'required|array|min:1',
            'rules.*.sequence' => 'required|integer|min:1|max:65535',
            'rules.*.action' => 'required|in:permit,deny',
            'rules.*.regex' => 'required|string',
        ]);

        $node = $this->getActiveNode();
        $client = $this->makeClient($node);

        try {
            $name = $request->name;

            try {
                $client->delete(['policy', 'as-path-list', $name]);
            } catch (\Exception) {
            }

            foreach ($request->rules as $rule) {
                $seq = (string) $rule['sequence'];
                $basePath = ['policy', 'as-path-list', $name, 'rule', $seq];

                $client->set([...$basePath, 'action'], $rule['action']);
                $client->set([...$basePath, 'regex'], $rule['regex']);

                if (!empty($rule['description'])) {
                    $client->set([...$basePath, 'description'], $rule['description']);
                }
            }

            $client->commit();
            $this->audit($node, 'set', ['policy', 'as-path-list', $name]);

            return back()->with('success', "AS-path list '{$name}' saved.");
        } catch (\Exception $e) {
            return back()->with('error', "Failed to save AS-path list: {$e->getMessage()}");
        }
    }

    public function destroyAsPathList(string $name)
    {
        $node = $this->getActiveNode();
        $client = $this->makeClient($node);

        try {
            $client->delete(['policy', 'as-path-list', $name]);
            $client->commit();
            $this->audit($node, 'delete', ['policy', 'as-path-list', $name]);

            return back()->with('success', "AS-path list '{$name}' deleted.");
        } catch (\Exception $e) {
            return back()->with('error', "Failed to delete AS-path list: {$e->getMessage()}");
        }
    }

    // ── Community Lists ────────────────────────────────

    public function communityLists()
    {
        $node = $this->getActiveNode();

        if (!$node) {
            return redirect()->route('nodes.create')
                ->with('error', 'Please add a VyOS node first.');
        }

        $client = $this->makeClient($node);
        $communityLists = [];

        try {
            $result = $client->showConfigSafe(['policy', 'community-list']);
            $data = $this->unwrapConfig($result['data'] ?? [], ['policy', 'community-list']);

            foreach ($data as $name => $config) {
                $rules = [];
                if (isset($config['rule']) && is_array($config['rule'])) {
                    foreach ($config['rule'] as $seq => $ruleConfig) {
                        $rules[] = [
                            'sequence' => (int) $seq,
                            'action' => $ruleConfig['action'] ?? 'permit',
                            'regex' => $ruleConfig['regex'] ?? '',
                            'description' => $ruleConfig['description'] ?? '',
                        ];
                    }
                }
                $communityLists[] = [
                    'name' => $name,
                    'rules' => $rules,
                ];
            }
        } catch (\Exception) {
        }

        return response()->json($communityLists);
    }
}
