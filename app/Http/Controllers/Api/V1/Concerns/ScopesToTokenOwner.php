<?php

namespace App\Http\Controllers\Api\V1\Concerns;

use App\Models\Node;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Log;

/**
 * Limits API calls to the nodes the token's owner can see in the web UI:
 * admins see every node, everyone else sees the nodes of their teams.
 */
trait ScopesToTokenOwner
{
    protected function accessibleNodes(): Builder
    {
        return Node::accessibleBy(auth()->user());
    }

    /**
     * 404 rather than 403, so a token cannot probe which node IDs exist.
     */
    protected function authorizeNode(Node $node): void
    {
        abort_unless($this->accessibleNodes()->whereKey($node->getKey())->exists(), 404);
    }

    /**
     * Log the router error server side and return a message that does not
     * echo internal details (hosts, paths, stack text) to the API caller.
     */
    protected function routerError(string $action, Node $node, \Throwable $e): JsonResponse
    {
        Log::warning("API: {$action} failed", ['node_id' => $node->getKey(), 'error' => $e->getMessage()]);

        return response()->json(['error' => "Failed to {$action}: router did not respond"], 502);
    }
}
