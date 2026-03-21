<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Concerns\InteractsWithVyos;
use App\Models\Node;
use Illuminate\Http\JsonResponse;

class InterfaceApiController extends Controller
{
    use InteractsWithVyos;

    public function index(Node $node): JsonResponse
    {
        try {
            $client = $node->makeClient(10);

            $result = $client->show(['interfaces']);
            $raw = $result['data'] ?? '';
            $interfaces = $this->parseInterfaceList($raw);

            return response()->json(['data' => $interfaces]);
        } catch (\Exception $e) {
            return response()->json([
                'error' => 'Failed to fetch interfaces: ' . $e->getMessage(),
            ], 502);
        }
    }
}
