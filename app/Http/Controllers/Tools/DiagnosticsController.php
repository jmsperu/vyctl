<?php

namespace App\Http\Controllers\Tools;

use App\Http\Controllers\Concerns\InteractsWithVyos;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use phpseclib3\Net\SSH2;

class DiagnosticsController extends Controller
{
    use InteractsWithVyos;

    public function index()
    {
        $node = $this->getActiveNode();

        return Inertia::render('Tools/Diagnostics', [
            'node' => $node?->only('id', 'name', 'host'),
        ]);
    }

    public function ping(Request $request): JsonResponse
    {
        $request->validate([
            'target' => ['required', 'string', 'max:255', 'regex:/^[a-zA-Z0-9.\-:]+$/'],
            'count' => 'nullable|integer|min:1|max:20',
            'username' => 'required|string',
            'password' => 'required|string',
        ]);

        $node = $this->getActiveNode();

        if (!$node) {
            return response()->json(['error' => 'No active node selected.'], 422);
        }

        $target = $request->input('target');
        $count = $request->input('count', 4);

        try {
            $output = $this->sshExec(
                $node->host,
                $request->input('username'),
                $request->input('password'),
                "ping {$target} count {$count}",
                $count * 2 + 10 // timeout: ~2s per ping + buffer
            );

            return response()->json(['output' => $output]);
        } catch (\Exception $e) {
            return response()->json(['error' => $e->getMessage()], 500);
        }
    }

    public function traceroute(Request $request): JsonResponse
    {
        $request->validate([
            'target' => ['required', 'string', 'max:255', 'regex:/^[a-zA-Z0-9.\-:]+$/'],
            'username' => 'required|string',
            'password' => 'required|string',
        ]);

        $node = $this->getActiveNode();

        if (!$node) {
            return response()->json(['error' => 'No active node selected.'], 422);
        }

        $target = $request->input('target');

        try {
            $output = $this->sshExec(
                $node->host,
                $request->input('username'),
                $request->input('password'),
                "traceroute {$target}",
                30 // traceroute can take a while
            );

            return response()->json(['output' => $output]);
        } catch (\Exception $e) {
            return response()->json(['error' => $e->getMessage()], 500);
        }
    }

    /**
     * Execute a VyOS operational command via SSH.
     */
    private function sshExec(string $host, string $username, string $password, string $command, int $timeout = 15): string
    {
        $ssh = new SSH2($host, 22, 10);

        if (!$ssh->login($username, $password)) {
            throw new \RuntimeException('SSH authentication failed.');
        }

        $ssh->setTimeout($timeout);

        // Use the VyOS op-mode wrapper for proper command execution
        $output = $ssh->exec("/opt/vyatta/bin/vyatta-op-cmd-wrapper {$command}");

        return rtrim($output);
    }
}
