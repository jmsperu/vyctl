<?php

namespace App\Http\Controllers\Interfaces;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Concerns\InteractsWithVyos;
use Illuminate\Http\Request;
use Inertia\Inertia;

class ArpController extends Controller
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
        $entries = [];
        $error = null;

        try {
            $result = $client->show(['arp']);
            $entries = $this->parseArpTable($result['data'] ?? '');
        } catch (\Exception $e) {
            $error = $e->getMessage();
        }

        return Inertia::render('Interfaces/Arp', [
            'node' => $node->only('id', 'name', 'host'),
            'entries' => $entries,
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
            $result = $client->show(['arp']);
            $entries = $this->parseArpTable($result['data'] ?? '');

            return response()->json($entries);
        } catch (\Exception $e) {
            return response()->json(['error' => $e->getMessage()], 500);
        }
    }

    /**
     * Parse ARP table output into structured data.
     *
     * VyOS format:
     * Address        Interface    Link layer address    State
     * -------------  -----------  --------------------  ---------
     * 192.168.1.1    eth0         aa:bb:cc:dd:ee:ff     REACHABLE
     */
    protected function parseArpTable(string $output): array
    {
        if (empty($output)) {
            return [];
        }

        $lines = explode("\n", trim($output));
        $entries = [];

        foreach ($lines as $line) {
            $trimmed = trim($line);
            if (empty($trimmed)) {
                continue;
            }

            // Skip header and separator lines
            if (preg_match('/^Address\s/i', $trimmed) || preg_match('/^-{3,}/', $trimmed)) {
                continue;
            }

            // VyOS format: Address  Interface  Link-layer-address  State
            if (preg_match('/^(\S+)\s+(\S+)\s+([0-9a-fA-F:]+)\s+(\S+)/', $trimmed, $m)) {
                $entries[] = [
                    'address' => $m[1],
                    'interface' => $m[2],
                    'mac' => $m[3],
                    'state' => $m[4],
                ];
            }
        }

        return $entries;
    }
}
