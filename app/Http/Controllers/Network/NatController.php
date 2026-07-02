<?php

namespace App\Http\Controllers\Network;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Concerns\InteractsWithVyos;
use Illuminate\Http\Request;
use Inertia\Inertia;

class NatController extends Controller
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
        $sourceRules = [];
        $destinationRules = [];
        $error = null;

        // Source NAT rules
        try {
            $result = $client->showConfigSafe(['nat', 'source', 'rule']);
            $rawRules = $this->unwrapConfig($result['data'] ?? [], ['nat', 'source', 'rule']);
            if (is_array($rawRules)) {
                foreach ($rawRules as $num => $rule) {
                    $sourceRules[] = [
                        'number' => (int) $num,
                        'description' => $rule['description'] ?? '',
                        'outbound_interface' => $rule['outbound-interface']['name'] ?? '',
                        'source_address' => $rule['source']['address'] ?? '',
                        'source_port' => $rule['source']['port'] ?? '',
                        'translation_address' => $rule['translation']['address'] ?? '',
                        'translation_port' => $rule['translation']['port'] ?? '',
                        'masquerade' => ($rule['translation']['address'] ?? '') === 'masquerade',
                        'exclude' => isset($rule['exclude']),
                        'log' => isset($rule['log']),
                        'protocol' => $rule['protocol'] ?? '',
                    ];
                }
                usort($sourceRules, fn($a, $b) => $a['number'] - $b['number']);
            }
        } catch (\Exception $e) {
            $error = $e->getMessage();
        }

        // Destination NAT rules
        try {
            $result = $client->showConfigSafe(['nat', 'destination', 'rule']);
            $rawRules = $this->unwrapConfig($result['data'] ?? [], ['nat', 'destination', 'rule']);
            if (is_array($rawRules)) {
                foreach ($rawRules as $num => $rule) {
                    $destinationRules[] = [
                        'number' => (int) $num,
                        'description' => $rule['description'] ?? '',
                        'inbound_interface' => $rule['inbound-interface']['name'] ?? '',
                        'destination_address' => $rule['destination']['address'] ?? '',
                        'destination_port' => $rule['destination']['port'] ?? '',
                        'translation_address' => $rule['translation']['address'] ?? '',
                        'translation_port' => $rule['translation']['port'] ?? '',
                        'exclude' => isset($rule['exclude']),
                        'log' => isset($rule['log']),
                        'protocol' => $rule['protocol'] ?? '',
                    ];
                }
                usort($destinationRules, fn($a, $b) => $a['number'] - $b['number']);
            }
        } catch (\Exception $e) {
            if (!$error) {
                $error = $e->getMessage();
            }
        }

        return Inertia::render('Network/Nat', [
            'node' => $node->only('id', 'name', 'host'),
            'sourceRules' => $sourceRules,
            'destinationRules' => $destinationRules,
            'error' => $error,
        ]);
    }

    /**
     * Fetch live NAT statistics.
     */
    public function stats(Request $request)
    {
        $node = $this->getActiveNode();

        if (!$node) {
            return response()->json(['error' => 'No active node'], 400);
        }

        $client = $this->makeClient($node);
        $type = $request->query('type', 'source');

        try {
            if ($type === 'destination') {
                $result = $client->show(['nat', 'destination', 'statistics']);
            } else {
                $result = $client->show(['nat', 'source', 'statistics']);
            }

            $data = $result['data'] ?? '';
            if (!is_string($data)) {
                $data = json_encode($data, JSON_PRETTY_PRINT);
            }

            return response()->json(['stats' => $data]);
        } catch (\Exception $e) {
            return response()->json(['stats' => null, 'error' => $e->getMessage()]);
        }
    }
}
