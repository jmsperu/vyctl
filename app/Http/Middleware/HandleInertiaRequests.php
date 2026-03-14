<?php

namespace App\Http\Middleware;

use App\Models\Node;
use Illuminate\Http\Request;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    protected $rootView = 'app';

    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    public function share(Request $request): array
    {
        return [
            ...parent::share($request),
            'auth' => fn () => $request->user() ? [
                'user' => $request->user()->only('id', 'name', 'email', 'is_admin'),
            ] : null,
            'activeNode' => fn () => $this->getActiveNode($request),
            'nodes' => fn () => Node::select('id', 'name', 'host', 'is_default')->get(),
            'flash' => fn () => [
                'success' => $request->session()->get('success'),
                'error' => $request->session()->get('error'),
            ],
        ];
    }

    private function getActiveNode(Request $request): ?array
    {
        $nodeId = $request->session()->get('active_node_id');
        $node = $nodeId ? Node::find($nodeId) : Node::getDefault();

        if ($node) {
            $request->session()->put('active_node_id', $node->id);
            return $node->only('id', 'name', 'host', 'port');
        }

        return null;
    }
}
