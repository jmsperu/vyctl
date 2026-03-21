<?php

namespace App\Http\Controllers;

use App\Models\Node;
use App\Models\WanEvent;
use Illuminate\Http\Request;
use Inertia\Inertia;

class WanTimelineController extends Controller
{
    public function index()
    {
        $nodes = Node::select('id', 'name')->get();

        return Inertia::render('WanTimeline', [
            'nodes' => $nodes,
        ]);
    }

    public function events(Request $request)
    {
        $query = WanEvent::with('node:id,name')
            ->orderBy('recorded_at', 'desc');

        if ($request->filled('node_id')) {
            $query->where('node_id', $request->node_id);
        }

        if ($request->filled('interface')) {
            $query->where('interface', $request->interface);
        }

        if ($request->filled('from')) {
            $query->where('recorded_at', '>=', $request->from);
        }

        if ($request->filled('to')) {
            $query->where('recorded_at', '<=', $request->to);
        }

        $limit = min((int) ($request->limit ?? 200), 1000);
        $events = $query->limit($limit)->get();

        // Get unique interfaces for filter
        $interfaces = WanEvent::select('interface')
            ->distinct()
            ->orderBy('interface')
            ->pluck('interface');

        return response()->json([
            'events' => $events->map(function ($event) {
                return [
                    'id' => $event->id,
                    'node_id' => $event->node_id,
                    'node_name' => $event->node->name ?? 'Unknown',
                    'interface' => $event->interface,
                    'event_type' => $event->event_type,
                    'details' => $event->details,
                    'recorded_at' => $event->recorded_at->toISOString(),
                ];
            }),
            'interfaces' => $interfaces,
        ]);
    }
}
