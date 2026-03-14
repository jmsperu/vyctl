<?php

namespace App\Http\Middleware;

use App\Models\Node;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureNodeSelected
{
    public function handle(Request $request, Closure $next): Response
    {
        $nodeId = $request->session()->get('active_node_id');

        if (!$nodeId && !Node::exists()) {
            return redirect()->route('nodes.create')
                ->with('error', 'Please add a VyOS node first.');
        }

        return $next($request);
    }
}
