<?php

namespace App\Http\Controllers;

use App\Models\Node;
use App\Services\Vyos\VyosClient;
use Inertia\Inertia;

class DashboardController extends Controller
{
    public function __invoke()
    {
        $node = $this->getActiveNode();

        if (!$node) {
            return redirect()->route('nodes.create')
                ->with('error', 'Please add a VyOS node first.');
        }

        $client = $this->makeClient($node);
        $systemInfo = [];
        $interfaces = [];
        $error = null;

        try {
            $systemInfo = $client->showConfig(['system']);
            $interfaces = $client->show(['interfaces']);
        } catch (\Exception $e) {
            $error = $e->getMessage();
        }

        return Inertia::render('Dashboard', [
            'node' => $node->only('id', 'name', 'host'),
            'systemInfo' => $systemInfo,
            'interfaces' => $interfaces,
            'error' => $error,
        ]);
    }

    private function getActiveNode(): ?Node
    {
        $nodeId = session('active_node_id');
        return $nodeId ? Node::find($nodeId) : Node::getDefault();
    }

    private function makeClient(Node $node): VyosClient
    {
        return new VyosClient(
            $node->host,
            $node->port,
            $node->api_key,
            $node->verify_ssl
        );
    }
}
