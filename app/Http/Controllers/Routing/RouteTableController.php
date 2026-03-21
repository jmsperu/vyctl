<?php

namespace App\Http\Controllers\Routing;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Concerns\InteractsWithVyos;
use Illuminate\Http\Request;
use Inertia\Inertia;

class RouteTableController extends Controller
{
    use InteractsWithVyos;

    public function index()
    {
        $node = $this->getActiveNode();

        if (!$node) {
            return redirect()->route('nodes.create')
                ->with('error', 'Please add a VyOS node first.');
        }

        $client = $this->makeClient($node);
        $ipv4 = '';
        $ipv6 = '';
        $error = null;

        try {
            $result4 = $client->show(['ip', 'route']);
            $ipv4 = $result4['data'] ?? '';
        } catch (\Exception $e) {
            $error = $e->getMessage();
        }

        try {
            $result6 = $client->show(['ipv6', 'route']);
            $ipv6 = $result6['data'] ?? '';
        } catch (\Exception $e) {
            if (!$error) {
                $error = $e->getMessage();
            }
        }

        return Inertia::render('Routing/RouteTable', [
            'node' => $node->only('id', 'name', 'host'),
            'ipv4' => $ipv4,
            'ipv6' => $ipv6,
            'error' => $error,
        ]);
    }

    public function refresh()
    {
        $node = $this->getActiveNode();

        if (!$node) {
            return response()->json(['error' => 'No active node'], 404);
        }

        $client = $this->makeClient($node);

        try {
            $result4 = $client->show(['ip', 'route']);
            $result6 = $client->show(['ipv6', 'route']);

            return response()->json([
                'ipv4' => $result4['data'] ?? '',
                'ipv6' => $result6['data'] ?? '',
            ]);
        } catch (\Exception $e) {
            return response()->json(['error' => $e->getMessage()], 500);
        }
    }
}
