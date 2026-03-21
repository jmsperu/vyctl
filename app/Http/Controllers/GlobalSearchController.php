<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\InteractsWithVyos;
use App\Models\Node;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;

class GlobalSearchController extends Controller
{
    use InteractsWithVyos;

    public function index()
    {
        return Inertia::render('Search');
    }

    public function search(Request $request): JsonResponse
    {
        $request->validate([
            'q' => 'required|string|min:2',
        ]);

        $query = $request->input('q');
        $nodes = Node::all();
        $results = [];

        foreach ($nodes as $node) {
            try {
                $client = $this->makeClient($node);

                // Use the show endpoint to run "show configuration commands | grep <query>"
                $escaped = escapeshellarg($query);
                $showResult = $client->show(['configuration', 'commands', '|', 'grep', $escaped]);
                $raw = $showResult['data'] ?? '';

                $lines = [];
                if (!empty(trim($raw))) {
                    $allLines = explode("\n", trim($raw));
                    // Limit to first 100 results per node
                    $lines = array_slice(array_filter($allLines, fn($l) => trim($l) !== ''), 0, 100);
                    $lines = array_values($lines);
                }

                $results[] = [
                    'node_id' => $node->id,
                    'node_name' => $node->name,
                    'results' => $lines,
                ];
            } catch (\Exception $e) {
                $results[] = [
                    'node_id' => $node->id,
                    'node_name' => $node->name,
                    'results' => [],
                    'error' => $e->getMessage(),
                ];
            }
        }

        return response()->json($results);
    }
}
