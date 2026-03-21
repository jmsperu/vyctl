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
        $user = $request->user();

        if (!$nodeId && $user) {
            // Check if the user's active team has any nodes
            $team = $user->currentTeam();
            $hasNodes = $team ? $team->nodes()->exists() : false;

            if (!$hasNodes && !$user->isAdmin()) {
                return redirect()->route('nodes.create')
                    ->with('error', 'Please add a VyOS node first.');
            }

            if (!$hasNodes && $user->isAdmin() && !Node::exists()) {
                return redirect()->route('nodes.create')
                    ->with('error', 'Please add a VyOS node first.');
            }
        }

        return $next($request);
    }
}
