<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Api\V1\Concerns\ScopesToTokenOwner;
use App\Http\Controllers\Concerns\InteractsWithVyos;
use App\Http\Controllers\Controller;
use App\Models\Node;
use Illuminate\Http\JsonResponse;

class SystemApiController extends Controller
{
    use InteractsWithVyos, ScopesToTokenOwner;

    public function info(Node $node): JsonResponse
    {
        $this->authorizeNode($node);

        try {
            $client = $node->makeClient(10);

            $data = [];

            // Version
            try {
                $result = $client->show(['version']);
                $data['version'] = $result['data'] ?? '';
            } catch (\Exception $e) {
                $data['version'] = null;
            }

            // Uptime
            try {
                $result = $client->show(['system', 'uptime']);
                $data['uptime'] = $result['data'] ?? '';
            } catch (\Exception $e) {
                $data['uptime'] = null;
            }

            // Memory
            try {
                $result = $client->show(['system', 'memory']);
                $data['memory'] = $result['data'] ?? '';
            } catch (\Exception $e) {
                $data['memory'] = null;
            }

            // CPU
            try {
                $result = $client->show(['system', 'cpu']);
                $data['cpu'] = $result['data'] ?? '';
            } catch (\Exception $e) {
                $data['cpu'] = null;
            }

            return response()->json(['data' => $data]);
        } catch (\Exception $e) {
            return $this->routerError('connect to node', $node, $e);
        }
    }

    public function routes(Node $node): JsonResponse
    {
        $this->authorizeNode($node);

        try {
            $client = $node->makeClient(10);

            $result = $client->show(['ip', 'route']);

            return response()->json(['data' => $result['data'] ?? '']);
        } catch (\Exception $e) {
            return $this->routerError('fetch routes', $node, $e);
        }
    }

    public function connections(Node $node): JsonResponse
    {
        $this->authorizeNode($node);

        try {
            $client = $node->makeClient(10);

            $result = $client->show(['conntrack', 'table', 'ipv4']);

            return response()->json(['data' => $result['data'] ?? '']);
        } catch (\Exception $e) {
            return $this->routerError('fetch connections', $node, $e);
        }
    }
}
