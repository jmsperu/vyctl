<?php

namespace App\Http\Controllers\Services;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Concerns\InteractsWithVyos;
use Illuminate\Http\Request;
use Inertia\Inertia;

class QosController extends Controller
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
        $error = null;

        try {
            $result = $client->showConfigSafe(['traffic-policy']);
            $data = $this->unwrapConfig($result['data'] ?? [], ['traffic-policy']);

            foreach (['shaper', 'limiter', 'round-robin'] as $type) {
                if (!isset($data[$type]) || !is_array($data[$type])) {
                    continue;
                }

                foreach ($data[$type] as $name => $config) {
                    $classes = [];
                    if (isset($config['class']) && is_array($config['class'])) {
                        foreach ($config['class'] as $classNum => $classConfig) {
                            $matches = [];
                            if (isset($classConfig['match']) && is_array($classConfig['match'])) {
                                foreach ($classConfig['match'] as $matchName => $matchConfig) {
                                    $matches[] = [
                                        'name' => $matchName,
                                        'description' => $matchConfig['description'] ?? '',
                                        'ip' => $matchConfig['ip'] ?? [],
                                    ];
                                }
                            }
                            $classes[] = [
                                'number' => (int) $classNum,
                                'bandwidth' => $classConfig['bandwidth'] ?? '',
                                'burst' => $classConfig['burst'] ?? '',
                                'ceiling' => $classConfig['ceiling'] ?? '',
                                'priority' => $classConfig['priority'] ?? '',
                                'queue_type' => $classConfig['queue-type'] ?? '',
                                'quantum' => $classConfig['quantum'] ?? '',
                                'matches' => $matches,
                            ];
                        }
                        usort($classes, fn($a, $b) => $a['number'] - $b['number']);
                    }

                    $defaultClass = [];
                    if (isset($config['default']) && is_array($config['default'])) {
                        $defaultClass = [
                            'bandwidth' => $config['default']['bandwidth'] ?? '',
                            'burst' => $config['default']['burst'] ?? '',
                            'ceiling' => $config['default']['ceiling'] ?? '',
                            'priority' => $config['default']['priority'] ?? '',
                            'queue_type' => $config['default']['queue-type'] ?? '',
                        ];
                    }

                    $policies[] = [
                        'type' => $type,
                        'name' => $name,
                        'description' => $config['description'] ?? '',
                        'bandwidth' => $config['bandwidth'] ?? '',
                        'default' => $defaultClass,
                        'classes' => $classes,
                    ];
                }
            }
        } catch (\Exception $e) {
            $error = $e->getMessage();
        }

        return Inertia::render('Services/Qos', [
            'node' => $node->only('id', 'name', 'host'),
            'policies' => $policies,
            'error' => $error,
        ]);
    }

    public function store(Request $request)
    {
        $request->validate([
            'type' => 'required|in:shaper,limiter,round-robin',
            'name' => 'required|string|max:255|regex:/^[a-zA-Z0-9_-]+$/',
            'description' => 'nullable|string|max:255',
            'bandwidth' => 'nullable|string|max:50',
            'default_bandwidth' => 'nullable|string|max:50',
            'default_burst' => 'nullable|string|max:50',
            'default_ceiling' => 'nullable|string|max:50',
            'default_priority' => 'nullable|integer|min:0|max:7',
            'default_queue_type' => 'nullable|in:fq-codel,fair-queue,drop-tail',
            'classes' => 'nullable|array',
            'classes.*.number' => 'required|integer|min:1|max:4095',
            'classes.*.bandwidth' => 'nullable|string|max:50',
            'classes.*.burst' => 'nullable|string|max:50',
            'classes.*.ceiling' => 'nullable|string|max:50',
            'classes.*.priority' => 'nullable|integer|min:0|max:7',
            'classes.*.queue_type' => 'nullable|in:fq-codel,fair-queue,drop-tail',
            'classes.*.quantum' => 'nullable|integer|min:1',
            'classes.*.matches' => 'nullable|array',
        ]);

        $node = $this->getActiveNode();
        $client = $this->makeClient($node);

        try {
            $type = $request->type;
            $name = $request->name;
            $basePath = ['traffic-policy', $type, $name];

            // Delete existing if updating
            try {
                $client->delete($basePath);
            } catch (\Exception) {
            }

            // Set bandwidth (required for shaper)
            if (!empty($request->bandwidth)) {
                $client->set([...$basePath, 'bandwidth'], $request->bandwidth);
            }

            if (!empty($request->description)) {
                $client->set([...$basePath, 'description'], $request->description);
            }

            // Default class
            if (!empty($request->default_bandwidth)) {
                $client->set([...$basePath, 'default', 'bandwidth'], $request->default_bandwidth);
            }
            if (!empty($request->default_burst)) {
                $client->set([...$basePath, 'default', 'burst'], $request->default_burst);
            }
            if (!empty($request->default_ceiling)) {
                $client->set([...$basePath, 'default', 'ceiling'], $request->default_ceiling);
            }
            if (!empty($request->default_priority) || $request->default_priority === 0 || $request->default_priority === '0') {
                $client->set([...$basePath, 'default', 'priority'], (string) $request->default_priority);
            }
            if (!empty($request->default_queue_type)) {
                $client->set([...$basePath, 'default', 'queue-type'], $request->default_queue_type);
            }

            // Classes
            if (!empty($request->classes)) {
                foreach ($request->classes as $cls) {
                    $classNum = (string) $cls['number'];
                    $classPath = [...$basePath, 'class', $classNum];

                    if (!empty($cls['bandwidth'])) {
                        $client->set([...$classPath, 'bandwidth'], $cls['bandwidth']);
                    }
                    if (!empty($cls['burst'])) {
                        $client->set([...$classPath, 'burst'], $cls['burst']);
                    }
                    if (!empty($cls['ceiling'])) {
                        $client->set([...$classPath, 'ceiling'], $cls['ceiling']);
                    }
                    if (isset($cls['priority']) && $cls['priority'] !== '' && $cls['priority'] !== null) {
                        $client->set([...$classPath, 'priority'], (string) $cls['priority']);
                    }
                    if (!empty($cls['queue_type'])) {
                        $client->set([...$classPath, 'queue-type'], $cls['queue_type']);
                    }
                    if (!empty($cls['quantum'])) {
                        $client->set([...$classPath, 'quantum'], (string) $cls['quantum']);
                    }

                    // Match rules
                    if (!empty($cls['matches'])) {
                        foreach ($cls['matches'] as $match) {
                            if (empty($match['name'])) continue;
                            $matchPath = [...$classPath, 'match', $match['name']];

                            if (!empty($match['description'])) {
                                $client->set([...$matchPath, 'description'], $match['description']);
                            }
                            if (!empty($match['ip_src_address'])) {
                                $client->set([...$matchPath, 'ip', 'source', 'address'], $match['ip_src_address']);
                            }
                            if (!empty($match['ip_dst_address'])) {
                                $client->set([...$matchPath, 'ip', 'destination', 'address'], $match['ip_dst_address']);
                            }
                            if (!empty($match['ip_dst_port'])) {
                                $client->set([...$matchPath, 'ip', 'destination', 'port'], (string) $match['ip_dst_port']);
                            }
                            if (!empty($match['ip_protocol'])) {
                                $client->set([...$matchPath, 'ip', 'protocol'], $match['ip_protocol']);
                            }
                        }
                    }
                }
            }

            $client->commit();
            $this->audit($node, 'set', $basePath);

            return back()->with('success', "Traffic policy '{$name}' saved.");
        } catch (\Exception $e) {
            return back()->with('error', "Failed to save traffic policy: {$e->getMessage()}");
        }
    }

    public function destroy(string $type, string $name)
    {
        $node = $this->getActiveNode();
        $client = $this->makeClient($node);

        try {
            $client->delete(['traffic-policy', $type, $name]);
            $client->commit();
            $this->audit($node, 'delete', ['traffic-policy', $type, $name]);

            return back()->with('success', "Traffic policy '{$name}' deleted.");
        } catch (\Exception $e) {
            return back()->with('error', "Failed to delete traffic policy: {$e->getMessage()}");
        }
    }
}
