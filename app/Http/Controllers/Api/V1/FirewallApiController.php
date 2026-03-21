<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Concerns\InteractsWithVyos;
use App\Models\Node;
use Illuminate\Http\JsonResponse;

class FirewallApiController extends Controller
{
    use InteractsWithVyos;

    public function index(Node $node): JsonResponse
    {
        try {
            $client = $node->makeClient(10);

            $data = [];

            // Firewall config
            try {
                $result = $client->showConfig(['firewall']);
                $data['config'] = $result['data'] ?? null;
            } catch (\Exception $e) {
                $data['config'] = null;
            }

            // Firewall statistics
            try {
                $result = $client->show(['firewall', 'statistics']);
                $data['statistics'] = $result['data'] ?? '';
            } catch (\Exception $e) {
                $data['statistics'] = null;
            }

            return response()->json(['data' => $data]);
        } catch (\Exception $e) {
            return response()->json([
                'error' => 'Failed to fetch firewall data: ' . $e->getMessage(),
            ], 502);
        }
    }
}
