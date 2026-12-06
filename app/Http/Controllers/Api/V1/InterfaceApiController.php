<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Api\V1\Concerns\ScopesToTokenOwner;
use App\Http\Controllers\Concerns\InteractsWithVyos;
use App\Http\Controllers\Controller;
use App\Models\Node;
use Illuminate\Http\JsonResponse;

class InterfaceApiController extends Controller
{
    use InteractsWithVyos, ScopesToTokenOwner;

    public function index(Node $node): JsonResponse
    {
        $this->authorizeNode($node);

        try {
            $client = $node->makeClient(10);

            $result = $client->show(['interfaces']);
            $raw = $result['data'] ?? '';
            $interfaces = $this->parseInterfaceList($raw);

            return response()->json(['data' => $interfaces]);
        } catch (\Exception $e) {
            return $this->routerError('fetch interfaces', $node, $e);
        }
    }
}
