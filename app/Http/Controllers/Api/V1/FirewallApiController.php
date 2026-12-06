<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Api\V1\Concerns\ScopesToTokenOwner;
use App\Http\Controllers\Concerns\InteractsWithVyos;
use App\Http\Controllers\Controller;
use App\Models\Node;
use Illuminate\Http\JsonResponse;

class FirewallApiController extends Controller
{
    use InteractsWithVyos, ScopesToTokenOwner;

    public function index(Node $node): JsonResponse
    {
        $this->authorizeNode($node);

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
            return $this->routerError('fetch firewall data', $node, $e);
        }
    }
}
